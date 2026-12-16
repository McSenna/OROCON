/**
 * Authentication: registration, sign-in, administrator OTP, password recovery
 * and password change.
 *
 * Standing rules in this module:
 *   - only password and OTP *hashes* are stored;
 *   - OTPs and reset tokens come from the CSPRNG;
 *   - failures are reported without revealing whether an address has an
 *     account, so the endpoints cannot be used to enumerate residents;
 *   - every credential change bumps users.auth_version, which retires every
 *     session issued against the old credential.
 */
import { env } from "../config/env.ts";
import { otpLimitExceeded } from "../config/otpLimits.ts";
import { withTransaction } from "../database/transaction.ts";
import {
  AppError,
  conflict,
  forbidden,
  rateLimited,
  serviceUnavailable,
  unauthenticated,
  validationFailed,
} from "../errors/AppError.ts";
import * as audit from "../repositories/auditRepository.ts";
import * as otps from "../repositories/otpRepository.ts";
import * as users from "../repositories/userRepository.ts";
import type { PublicUser, UserRow } from "../types/models.ts";
import {
  emailKey as deriveEmailKey,
  generateNumericOtp,
  hashPassword,
  normalizeEmail,
  randomPublicId,
  randomToken,
  sha256Hex,
  sign,
  timingSafeEqual,
  verifyPassword,
} from "../utils/crypto.ts";
import { otpEmail, sendEmail } from "./mailService.ts";
import { issueSessionToken } from "./sessionService.ts";

const OTP_TTL_MINUTES = 10;
const RESET_TOKEN_TTL_MINUTES = 15;
const MAX_OTP_ATTEMPTS = 5;

const LOGIN_WINDOW_SECONDS = 15 * 60;
const MAX_LOGIN_ATTEMPTS = 10;
// Both come from the environment so the throttle can be relaxed for development
// without a code change. OTP_MAX_REQUESTS=0 removes it; see config/otpLimits.ts.
const OTP_REQUEST_WINDOW_SECONDS = env.otp.requestWindowSeconds;
const MAX_OTP_REQUESTS = env.otp.maxRequests;

function minutesFromNow(minutes: number): Date {
  return new Date(Date.now() + minutes * 60_000);
}

/**
 * OTPs are hashed before storage, like passwords.
 *
 * Keyed with the server secret (the same HMAC `sign` uses for CSRF tokens),
 * not a bare sha256Hex. A 6-digit code has only one million possible values,
 * so an unkeyed hash is reversed instantly by a precomputed table of all one
 * million digests; anyone who can read otp_hash would recover the live code.
 * Keying the hash to a secret the database does not hold closes that gap.
 */
function hashOtp(code: string): string {
  return sign(["otp", code]);
}

export type SessionIssue = { token: string; maxAge: number; user: PublicUser };

function issueFor(row: UserRow, ttlSeconds: number): SessionIssue {
  return {
    token: issueSessionToken(row.id, Number(row.auth_version), ttlSeconds),
    maxAge: ttlSeconds,
    user: users.toPublicUser(row),
  };
}

// -- Registration ---------------------------------------------------------------

/**
 * Issues an email-ownership code.
 *
 * The response is identical whether or not the address is already registered,
 * so this endpoint cannot be used to test which addresses exist.
 */
export async function generateEmailOtp(email: string, ipKey: string): Promise<{ sent: boolean }> {
  const normalized = normalizeEmail(email);

  const code = generateNumericOtp(6);
  const alreadyRegistered = await withTransaction(async (client) => {
    const attempts = await audit.countAndRecordAttempt(
      client,
      "register_otp_request",
      `${normalized}|${ipKey}`,
      OTP_REQUEST_WINDOW_SECONDS,
    );
    if (otpLimitExceeded(attempts, MAX_OTP_REQUESTS)) {
      throw rateLimited("Too many verification codes requested. Please try again later.", OTP_REQUEST_WINDOW_SECONDS);
    }

    // An address that already has an account gets no code, but the caller is
    // told the same thing either way.
    if (await users.emailExists(normalized, client)) return true;

    await otps.createRegistrationOtp(client, normalized, hashOtp(code), minutesFromNow(OTP_TTL_MINUTES));
    return false;
  });

  if (!alreadyRegistered) {
    await sendEmail({ to: normalized, ...otpEmail(code, "registration", OTP_TTL_MINUTES) });
  }

  return { sent: true };
}

/** Confirms an email-ownership code so registration may proceed. */
export async function verifyEmailOtp(email: string, code: string): Promise<{ verified: true }> {
  return withTransaction(async (client) => {
    const challenge = await otps.findActiveRegistrationOtp(client, email);
    if (!challenge) throw validationFailed("That code is not valid. Request a new one.");

    if (challenge.expires_at.getTime() <= Date.now()) {
      throw validationFailed("That code has expired. Request a new one.");
    }
    if (challenge.attempts >= MAX_OTP_ATTEMPTS) {
      throw rateLimited("Too many incorrect codes. Request a new one.");
    }

    if (!timingSafeEqual(challenge.otp_hash, hashOtp(code))) {
      await otps.incrementRegistrationOtpAttempts(client, challenge.id);
      throw validationFailed("That code is not correct.");
    }

    await otps.markRegistrationOtpVerified(client, challenge.id);
    return { verified: true as const };
  });
}

/**
 * Creates a resident account.
 *
 * The account starts as `pending`, never `verified`: access is granted only by
 * the verification workflow, whether automatically through a unique masterlist
 * match or by an administrator's decision.
 */
export async function registerResident(input: {
  name: string;
  email: string;
  phoneNumber: string;
  password: string;
}): Promise<{ user: PublicUser }> {
  const normalized = normalizeEmail(input.email);
  const passwordHash = await hashPassword(input.password);

  return withTransaction(async (client) => {
    // Email ownership must already be proven.
    if (!(await otps.hasVerifiedRegistrationOtp(client, normalized))) {
      throw validationFailed("Verify your email address before creating an account.");
    }
    if (await users.emailExists(normalized, client)) {
      throw conflict("An account with that email address already exists.");
    }

    const row = await users.createUser(
      {
        name: input.name,
        email: normalized,
        phoneNumber: input.phoneNumber,
        passwordHash,
        role: "resident",
        verificationStatus: "pending",
      },
      client,
    );

    await otps.consumeVerifiedRegistrationOtps(client, normalized);
    await audit.recordAudit(client, "resident_registered", row.id, row.id, { email_verified: true });

    return { user: users.toPublicUser(row) };
  });
}

// -- Sign-in ------------------------------------------------------------------------

export type LoginResult =
  | { outcome: "session"; session: SessionIssue }
  | { outcome: "admin_otp_required"; userId: number; maskedEmail: string };

/**
 * Verifies credentials.
 *
 * A resident receives a session immediately. An administrator receives an
 * emailed code first and gets a session only after verifyAdminOtp.
 */
export async function authenticate(input: {
  email: string;
  password: string;
  ipKey: string;
}): Promise<LoginResult> {
  const normalized = normalizeEmail(input.email);
  const subjectKey = `${normalized}|${input.ipKey}`;

  const row = await withTransaction(async (client) => {
    const attempts = await audit.countAndRecordAttempt(client, "login", subjectKey, LOGIN_WINDOW_SECONDS);
    if (attempts >= MAX_LOGIN_ATTEMPTS) {
      throw rateLimited("Too many sign-in attempts. Please try again later.", LOGIN_WINDOW_SECONDS);
    }
    return users.findByEmail(normalized, client);
  });

  // Hash a dummy password when the account does not exist, so a missing
  // address and a wrong password take the same time to answer.
  const storedHash = row?.password ?? "$2b$12$invalidinvalidinvalidinvalidinvalidinvalidinvalidinvalidin";
  const passwordMatches = await verifyPassword(input.password, storedHash);

  if (!row || !passwordMatches) {
    throw unauthenticated("Those sign-in details are not correct.");
  }

  if (row.verification_status === "suspended") {
    throw forbidden("This account has been suspended. Contact the barangay office.");
  }

  await withTransaction((client) => audit.clearAttempts("login", subjectKey, client));

  if (row.role === "admin") {
    await issueAdminLoginOtp(row);
    return { outcome: "admin_otp_required", userId: row.id, maskedEmail: maskEmail(row.email) };
  }

  return { outcome: "session", session: issueFor(row, env.sessionTtlSeconds) };
}

/** Shows enough of an address to recognise it, without disclosing it. */
export function maskEmail(email: string): string {
  const [local, domain] = email.split("@");
  if (!domain) return "***";
  const head = local.slice(0, 1);
  const tail = local.length > 2 ? local.slice(-1) : "";
  return `${head}${"*".repeat(Math.max(local.length - 2, 1))}${tail}@${domain}`;
}

/** Issues (and emails) a fresh administrator login code. */
async function issueAdminLoginOtp(row: UserRow): Promise<void> {
  const code = generateNumericOtp(6);

  await withTransaction(async (client) => {
    const attempts = await audit.countAndRecordAttempt(
      client,
      "admin_otp_request",
      String(row.id),
      OTP_REQUEST_WINDOW_SECONDS,
    );
    if (otpLimitExceeded(attempts, MAX_OTP_REQUESTS)) {
      throw rateLimited("Too many verification codes requested. Please try again later.");
    }
    // Only the newest code is usable.
    await otps.expireAdminLoginOtps(client, row.id);
    await otps.createAdminLoginOtp(client, row.id, hashOtp(code), minutesFromNow(OTP_TTL_MINUTES));
  });

  const outcome = await sendEmail({ to: row.email, ...otpEmail(code, "administrator sign-in", OTP_TTL_MINUTES) });
  // Only a provider acceptance means the code is actually on its way (the
  // same rule notificationService applies to this three-way outcome). Without
  // this check, a rejection or an unresolved transport error was silently
  // discarded and the caller still got back "otp_required" — the login screen
  // told the administrator to check their email for a code that was never
  // sent, with no way to tell the two situations apart.
  if (outcome.state !== "accepted") {
    throw serviceUnavailable("Could not send the sign-in code. Please try again shortly.");
  }
}

/** Re-sends an administrator login code for a pending sign-in. */
export async function resendAdminOtp(userId: number): Promise<{ sent: true; maskedEmail: string }> {
  const row = await users.findById(userId);
  // Say nothing about whether the id belongs to an administrator.
  if (!row || row.role !== "admin") throw unauthenticated("Start the sign-in again.");
  await issueAdminLoginOtp(row);
  return { sent: true as const, maskedEmail: maskEmail(row.email) };
}

/** Completes administrator sign-in and issues the session. */
export async function verifyAdminOtp(input: {
  userId: number;
  code: string;
}): Promise<{ session: SessionIssue }> {
  const row = await withTransaction(async (client) => {
    const user = await users.findByIdForUpdate(input.userId, client);
    if (!user || user.role !== "admin") throw unauthenticated("Start the sign-in again.");
    if (user.verification_status === "suspended") throw forbidden("This account has been suspended.");

    const challenge = await otps.findActiveAdminLoginOtp(client, user.id);
    if (!challenge) throw validationFailed("That code is not valid. Request a new one.");
    if (challenge.expires_at.getTime() <= Date.now()) {
      throw validationFailed("That code has expired. Request a new one.");
    }
    if (challenge.attempts >= MAX_OTP_ATTEMPTS) {
      throw rateLimited("Too many incorrect codes. Request a new one.");
    }

    if (!timingSafeEqual(challenge.otp_hash, hashOtp(input.code))) {
      await otps.incrementAdminOtpAttempts(client, challenge.id);
      throw validationFailed("That code is not correct.");
    }

    // Compare-and-set: a replayed submission of the same code cannot win twice.
    if (!(await otps.consumeAdminLoginOtp(client, challenge.id))) {
      throw conflict("That code has already been used.");
    }

    await audit.recordAudit(client, "admin_login", user.id, user.id, { method: "password_and_email_otp" });
    return user;
  });

  return { session: issueFor(row, env.sessionTtlSeconds) };
}

// -- Password recovery -----------------------------------------------------------------

/**
 * Starts recovery.
 *
 * Always reports success. Whether an account exists for the address is not
 * disclosed, and the audit row records only the hashed email key.
 */
export async function requestPasswordReset(email: string, ipKey: string): Promise<{ sent: true }> {
  const normalized = normalizeEmail(email);
  const key = deriveEmailKey(normalized);
  const code = generateNumericOtp(6);

  const shouldSend = await withTransaction(async (client) => {
    const attempts = await audit.countAndRecordAttempt(
      client,
      "password_recovery_request",
      `${key}|${ipKey}`,
      OTP_REQUEST_WINDOW_SECONDS,
    );
    if (otpLimitExceeded(attempts, MAX_OTP_REQUESTS)) {
      throw rateLimited("Too many recovery requests. Please try again later.", OTP_REQUEST_WINDOW_SECONDS);
    }

    const user = await users.findByEmail(normalized, client);
    await otps.recordRecoveryAudit(client, user?.id ?? null, key, "requested");

    if (!user || user.verification_status === "suspended") return false;

    await otps.createPasswordResetOtp(client, {
      id: randomPublicId(),
      userId: user.id,
      emailKey: key,
      otpHash: hashOtp(code),
      expiresAt: minutesFromNow(OTP_TTL_MINUTES),
    });
    return true;
  });

  if (shouldSend) {
    await sendEmail({ to: normalized, ...otpEmail(code, "password reset", OTP_TTL_MINUTES) });
  }

  return { sent: true as const };
}

/** Exchanges a correct recovery code for a short-lived reset token. */
export async function verifyPasswordResetOtp(input: {
  email: string;
  code: string;
}): Promise<{ resetToken: string; expiresInSeconds: number }> {
  const key = deriveEmailKey(input.email);
  const resetToken = randomToken(32);

  await withTransaction(async (client) => {
    const challenge = await otps.findActivePasswordResetOtp(client, key);
    if (!challenge) throw validationFailed("That code is not valid. Request a new one.");
    if (challenge.expires_at.getTime() <= Date.now()) {
      throw validationFailed("That code has expired. Request a new one.");
    }
    if (challenge.attempts >= MAX_OTP_ATTEMPTS) {
      throw rateLimited("Too many incorrect codes. Request a new one.");
    }

    if (!timingSafeEqual(challenge.otp_hash, hashOtp(input.code))) {
      await otps.incrementPasswordResetAttempts(client, challenge.id);
      throw validationFailed("That code is not correct.");
    }

    await otps.attachResetToken(
      client,
      challenge.id,
      sha256Hex(resetToken),
      minutesFromNow(RESET_TOKEN_TTL_MINUTES),
    );
  });

  return { resetToken, expiresInSeconds: RESET_TOKEN_TTL_MINUTES * 60 };
}

/**
 * Sets the new password.
 *
 * Consuming the challenge and writing the password happen in one transaction,
 * and the write bumps auth_version, so every session that existed before the
 * reset stops working the moment it commits.
 */
export async function resetPassword(input: {
  resetToken: string;
  newPassword: string;
}): Promise<{ reset: true }> {
  const tokenHash = sha256Hex(input.resetToken);
  const passwordHash = await hashPassword(input.newPassword);

  return withTransaction(async (client) => {
    const challenge = await otps.findPasswordResetByToken(client, tokenHash);
    if (!challenge || !challenge.verified_at || challenge.user_id === null) {
      throw validationFailed("That reset link is no longer valid. Start again.");
    }
    if (!challenge.reset_expires_at || challenge.reset_expires_at.getTime() <= Date.now()) {
      throw validationFailed("That reset link has expired. Start again.");
    }

    const user = await users.findByIdForUpdate(challenge.user_id, client);
    if (!user) throw validationFailed("That reset link is no longer valid. Start again.");
    if (user.verification_status === "suspended") throw forbidden("This account has been suspended.");

    if (!(await otps.consumePasswordResetOtp(client, challenge.id))) {
      throw conflict("That reset link has already been used.");
    }

    await users.updatePassword(user.id, passwordHash, client);
    await otps.recordRecoveryAudit(client, user.id, deriveEmailKey(user.email), "completed");
    await audit.recordAudit(client, "password_reset_completed", user.id, user.id, {});

    return { reset: true as const };
  });
}

/**
 * Changes the password of the signed-in account.
 *
 * Requires the current password, so a borrowed session alone cannot take over
 * an account. The message for a wrong current password is exactly the string
 * the web client matches on to avoid bouncing the user to the login page.
 */
export async function changePassword(input: {
  userId: number;
  currentPassword: string;
  newPassword: string;
}): Promise<{ changed: true; session: SessionIssue }> {
  if (input.currentPassword === input.newPassword) {
    throw validationFailed("Choose a new password that is different from your current one.");
  }
  const passwordHash = await hashPassword(input.newPassword);

  return withTransaction(async (client) => {
    const user = await users.findByIdForUpdate(input.userId, client);
    if (!user) throw unauthenticated();

    if (!(await verifyPassword(input.currentPassword, user.password))) {
      // This exact wording is what the web client matches on, to keep the user
      // on the page instead of redirecting them to login.
      throw new AppError(401, "UNAUTHENTICATED", "Current password is incorrect.");
    }

    await users.updatePassword(user.id, passwordHash, client);
    await audit.recordAudit(client, "password_changed", user.id, user.id, {});

    // The password write bumps auth_version, which retires every cookie issued
    // before it, including the one this request arrived with. Re-read the row
    // and issue a replacement so the person who just changed their own
    // password stays signed in on this device, and only on this device.
    const refreshed = await users.findById(user.id, client);
    if (!refreshed) throw unauthenticated();
    return { changed: true as const, session: issueFor(refreshed, env.sessionTtlSeconds) };
  });
}

/**
 * Signs the caller out.
 *
 * The cookie is cleared by the controller. auth_version is deliberately *not*
 * bumped: that would also sign the account out of its other devices, which a
 * single logout should not do.
 */
export async function recordLogout(userId: number): Promise<void> {
  await withTransaction((client) => audit.recordAudit(client, "logout", userId, userId, {}));
}

/** Revokes every session for an account, used by administrative suspension. */
export async function revokeAllSessions(userId: number): Promise<void> {
  await withTransaction((client) => users.bumpAuthVersion(userId, client));
}

/** The caller's own account, for GET /me. */
export async function getAuthenticatedUser(userId: number): Promise<PublicUser | null> {
  const row = await users.findById(userId);
  return row ? users.toPublicUser(row) : null;
}
