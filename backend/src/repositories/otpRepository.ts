/**
 * One-time password and password-recovery challenge storage.
 *
 * Only hashes are ever written. A plaintext OTP or reset token exists just long
 * enough to be emailed and is never stored, logged, or returned by an endpoint.
 */
import { type Queryable } from "../database/pool.ts";
import { queryable } from "../database/transaction.ts";
import { normalizeEmail } from "../utils/crypto.ts";

export type OtpChallenge = {
  id: string;
  otp_hash: string;
  expires_at: Date;
  attempts: number;
  verified_at: Date | null;
  consumed_at: Date | null;
};

// -- Registration email ownership ---------------------------------------------

export async function createRegistrationOtp(
  client: Queryable,
  email: string,
  otpHash: string,
  expiresAt: Date,
): Promise<void> {
  await client.query(
    "INSERT INTO registration_email_otps (email, otp_hash, expires_at) VALUES ($1, $2, $3)",
    [normalizeEmail(email), otpHash, expiresAt],
  );
}

/** The newest unconsumed challenge for an address, locked for this transaction. */
export async function findActiveRegistrationOtp(
  client: Queryable,
  email: string,
): Promise<OtpChallenge | null> {
  const { rows } = await client.query<OtpChallenge>(
    `SELECT id::text AS id, otp_hash, expires_at, attempts, verified_at, consumed_at
       FROM registration_email_otps
      WHERE lower(email) = $1 AND consumed_at IS NULL
      ORDER BY id DESC
      LIMIT 1
      FOR UPDATE`,
    [normalizeEmail(email)],
  );
  return rows[0] ?? null;
}

export async function incrementRegistrationOtpAttempts(client: Queryable, id: string): Promise<void> {
  await client.query(
    "UPDATE registration_email_otps SET attempts = attempts + 1 WHERE id = $1::bigint",
    [id],
  );
}

export async function markRegistrationOtpVerified(client: Queryable, id: string): Promise<void> {
  await client.query("UPDATE registration_email_otps SET verified_at = now() WHERE id = $1::bigint", [id]);
}

export async function consumeRegistrationOtp(client: Queryable, id: string): Promise<void> {
  await client.query("UPDATE registration_email_otps SET consumed_at = now() WHERE id = $1::bigint", [id]);
}

/**
 * True when the address completed an email-ownership challenge that has not yet
 * been spent on a registration.
 */
export async function hasVerifiedRegistrationOtp(client: Queryable, email: string): Promise<boolean> {
  const { rows } = await client.query<{ exists: boolean }>(
    `SELECT EXISTS (
       SELECT 1 FROM registration_email_otps
        WHERE lower(email) = $1 AND verified_at IS NOT NULL AND consumed_at IS NULL
          AND verified_at >= now() - interval '1 hour'
     ) AS exists`,
    [normalizeEmail(email)],
  );
  return rows[0].exists;
}

/** Spends every verified challenge for an address once the account is created. */
export async function consumeVerifiedRegistrationOtps(client: Queryable, email: string): Promise<void> {
  await client.query(
    `UPDATE registration_email_otps SET consumed_at = now()
      WHERE lower(email) = $1 AND consumed_at IS NULL`,
    [normalizeEmail(email)],
  );
}

// -- Administrator login ---------------------------------------------------------

export async function createAdminLoginOtp(
  client: Queryable,
  userId: number,
  otpHash: string,
  expiresAt: Date,
): Promise<void> {
  await client.query("INSERT INTO admin_login_otps (user_id, otp_hash, expires_at) VALUES ($1, $2, $3)", [
    userId,
    otpHash,
    expiresAt,
  ]);
}

export async function findActiveAdminLoginOtp(
  client: Queryable,
  userId: number,
): Promise<OtpChallenge | null> {
  const { rows } = await client.query<OtpChallenge>(
    `SELECT id::text AS id, otp_hash, expires_at, attempts,
            NULL::timestamptz AS verified_at, used_at AS consumed_at
       FROM admin_login_otps
      WHERE user_id = $1 AND used_at IS NULL
      ORDER BY id DESC
      LIMIT 1
      FOR UPDATE`,
    [userId],
  );
  return rows[0] ?? null;
}

export async function incrementAdminOtpAttempts(client: Queryable, id: string): Promise<void> {
  await client.query("UPDATE admin_login_otps SET attempts = attempts + 1 WHERE id = $1::bigint", [id]);
}

/**
 * Spends the challenge. The `used_at IS NULL` predicate makes this a
 * compare-and-set, so two concurrent submissions of the same correct code
 * cannot both succeed.
 */
export async function consumeAdminLoginOtp(client: Queryable, id: string): Promise<boolean> {
  const { rowCount } = await client.query(
    "UPDATE admin_login_otps SET used_at = now() WHERE id = $1::bigint AND used_at IS NULL",
    [id],
  );
  return rowCount === 1;
}

/** Invalidates outstanding codes when a fresh one is issued. */
export async function expireAdminLoginOtps(client: Queryable, userId: number): Promise<void> {
  await client.query(
    "UPDATE admin_login_otps SET used_at = now() WHERE user_id = $1 AND used_at IS NULL",
    [userId],
  );
}

// -- Password recovery ------------------------------------------------------------

export type PasswordResetChallenge = {
  id: string;
  user_id: number | null;
  otp_hash: string;
  reset_token_hash: string | null;
  expires_at: Date;
  reset_expires_at: Date | null;
  attempts: number;
  verified_at: Date | null;
  consumed_at: Date | null;
};

export async function createPasswordResetOtp(
  client: Queryable,
  input: { id: string; userId: number | null; emailKey: string; otpHash: string; expiresAt: Date },
): Promise<void> {
  await client.query(
    `INSERT INTO password_reset_otps (id, user_id, email_key, otp_hash, expires_at)
     VALUES ($1, $2, $3, $4, $5)`,
    [input.id, input.userId, input.emailKey, input.otpHash, input.expiresAt],
  );
}

/** Lookup by the privacy-preserving email key; the address itself is not stored. */
export async function findActivePasswordResetOtp(
  client: Queryable,
  emailKey: string,
): Promise<PasswordResetChallenge | null> {
  const { rows } = await client.query<PasswordResetChallenge>(
    `SELECT id, user_id, otp_hash, reset_token_hash, expires_at, reset_expires_at,
            attempts, verified_at, consumed_at
       FROM password_reset_otps
      WHERE email_key = $1 AND consumed_at IS NULL
      ORDER BY created_at DESC
      LIMIT 1
      FOR UPDATE`,
    [emailKey],
  );
  return rows[0] ?? null;
}

export async function findPasswordResetByToken(
  client: Queryable,
  resetTokenHash: string,
): Promise<PasswordResetChallenge | null> {
  const { rows } = await client.query<PasswordResetChallenge>(
    `SELECT id, user_id, otp_hash, reset_token_hash, expires_at, reset_expires_at,
            attempts, verified_at, consumed_at
       FROM password_reset_otps
      WHERE reset_token_hash = $1 AND consumed_at IS NULL
      LIMIT 1
      FOR UPDATE`,
    [resetTokenHash],
  );
  return rows[0] ?? null;
}

export async function incrementPasswordResetAttempts(client: Queryable, id: string): Promise<void> {
  await client.query("UPDATE password_reset_otps SET attempts = attempts + 1 WHERE id = $1", [id]);
}

/** Exchanges a verified OTP for a short-lived reset token. */
export async function attachResetToken(
  client: Queryable,
  id: string,
  resetTokenHash: string,
  resetExpiresAt: Date,
): Promise<void> {
  await client.query(
    `UPDATE password_reset_otps
        SET verified_at = now(), reset_token_hash = $2, reset_expires_at = $3
      WHERE id = $1`,
    [id, resetTokenHash, resetExpiresAt],
  );
}

/** Compare-and-set, so a reset token cannot be redeemed twice. */
export async function consumePasswordResetOtp(client: Queryable, id: string): Promise<boolean> {
  const { rowCount } = await client.query(
    "UPDATE password_reset_otps SET consumed_at = now() WHERE id = $1 AND consumed_at IS NULL",
    [id],
  );
  return rowCount === 1;
}

export async function recordRecoveryAudit(
  client: Queryable,
  userId: number | null,
  emailKey: string,
  eventType: "requested" | "completed",
): Promise<void> {
  await client.query(
    "INSERT INTO password_recovery_audit (user_id, email_key, event_type) VALUES ($1, $2, $3)",
    [userId, emailKey, eventType],
  );
}

/** Recovery requests for an address inside a window, for rate limiting. */
export async function countRecentRecoveryRequests(
  emailKey: string,
  windowSeconds: number,
  client?: Queryable,
): Promise<number> {
  const { rows } = await queryable(client).query<{ n: string }>(
    `SELECT count(*)::text AS n FROM password_recovery_audit
      WHERE email_key = $1 AND event_type = 'requested'
        AND created_at >= now() - make_interval(secs => $2)`,
    [emailKey, windowSeconds],
  );
  return Number(rows[0].n);
}
