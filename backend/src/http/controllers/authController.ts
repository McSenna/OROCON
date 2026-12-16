/**
 * Registration, sign-in, sign-out and password recovery.
 *
 * Responses here are deliberately uninformative about whether an account
 * exists: a request for a code, a password reset and a failed sign-in all read
 * the same whether or not the address is registered.
 */
import type { Context } from "hono";
import { setCookie } from "hono/cookie";
import { env } from "../../config/env.ts";
import { unauthenticated } from "../../errors/AppError.ts";
import { cookieOptions, expiredCookieOptions } from "../../services/sessionService.ts";
import * as auth from "../../services/authService.ts";
import {
  emailSchema,
  newPasswordSchema,
  otpSchema,
  parseBody,
  phoneSchema,
  z,
} from "../../middleware/validate.ts";
import { ok, created, okEmpty } from "../respond.ts";
import type { AppEnv } from "../../middleware/auth.ts";

/**
 * A caller key for rate limiting.
 *
 * The proxy-supplied address is the best available signal; it is used only to
 * spread limits across callers, never as identity or authorization.
 */
function callerKey(c: Context): string {
  return (
    c.req.header("x-forwarded-for")?.split(",")[0]?.trim() ||
    c.req.header("x-real-ip") ||
    "unknown"
  );
}

const registrationOtpSchema = z.object({ email: emailSchema });

export async function requestRegistrationOtp(c: Context<AppEnv>) {
  const body = await parseBody(c, registrationOtpSchema);
  await auth.generateEmailOtp(body.email, callerKey(c));
  // Identical answer whether or not that address can receive a code.
  return ok(
    c,
    { sent: true },
    "If that email address can receive mail, a verification code is on its way.",
  );
}

const verifyOtpSchema = z.object({ email: emailSchema, otp: otpSchema });

export async function verifyRegistrationOtp(c: Context<AppEnv>) {
  const body = await parseBody(c, verifyOtpSchema);
  await auth.verifyEmailOtp(body.email, body.otp);
  return ok(c, { verified: true }, "Email address verified.");
}

const registerSchema = z.object({
  name: z.string().trim().min(1).max(120),
  email: emailSchema,
  phone_number: phoneSchema,
  password: newPasswordSchema,
});

export async function register(c: Context<AppEnv>) {
  const body = await parseBody(c, registerSchema);
  const result = await auth.registerResident({
    name: body.name,
    email: body.email,
    phoneNumber: body.phone_number,
    password: body.password,
  });
  // No session is issued: a new account is pending until it is verified.
  return created(
    c,
    { user: result.user },
    "Your account was created and is awaiting verification.",
  );
}

const loginSchema = z.object({ email: emailSchema, password: z.string().min(1).max(200) });

export async function login(c: Context<AppEnv>) {
  const body = await parseBody(c, loginSchema);
  const result = await auth.authenticate({
    email: body.email,
    password: body.password,
    ipKey: callerKey(c),
  });

  if (result.outcome === "admin_otp_required") {
    return ok(
      c,
      {
        otp_required: true,
        user_id: result.userId,
        masked_email: result.maskedEmail,
      },
      "Enter the code sent to your email address to finish signing in.",
    );
  }

  setCookie(c, env.sessionCookieName, result.session.token, cookieOptions(result.session.maxAge));
  return ok(c, { user: result.session.user }, "Signed in.");
}

const adminOtpSchema = z.object({
  user_id: z.coerce.number().int().positive(),
  otp: otpSchema,
});

export async function verifyAdminOtp(c: Context<AppEnv>) {
  const body = await parseBody(c, adminOtpSchema);
  const { session } = await auth.verifyAdminOtp({ userId: body.user_id, code: body.otp });
  setCookie(c, env.sessionCookieName, session.token, cookieOptions(session.maxAge));
  return ok(c, { user: session.user }, "Signed in.");
}

const resendOtpSchema = z.object({ user_id: z.coerce.number().int().positive() });

export async function resendAdminOtp(c: Context<AppEnv>) {
  const body = await parseBody(c, resendOtpSchema);
  const result = await auth.resendAdminOtp(body.user_id);
  return ok(c, { sent: true, masked_email: result.maskedEmail }, "A new code was sent.");
}

export async function logout(c: Context<AppEnv>) {
  const user = c.get("sessionUser");
  if (user) await auth.recordLogout(user.id);
  setCookie(c, env.sessionCookieName, "", expiredCookieOptions());
  return okEmpty(c, "Signed out.");
}

export async function me(c: Context<AppEnv>) {
  const user = c.get("sessionUser");
  if (!user) throw unauthenticated();
  const account = await auth.getAuthenticatedUser(user.id);
  if (!account) throw unauthenticated();
  return ok(c, { user: account }, "Account loaded.");
}

// -- Password recovery ------------------------------------------------------------

const recoveryRequestSchema = z.object({ email: emailSchema });

export async function requestPasswordRecovery(c: Context<AppEnv>) {
  const body = await parseBody(c, recoveryRequestSchema);
  await auth.requestPasswordReset(body.email, callerKey(c));
  return ok(
    c,
    { sent: true },
    "If that email address has an account, a reset code is on its way.",
  );
}

const recoveryVerifySchema = z.object({ email: emailSchema, otp: otpSchema });

export async function verifyPasswordRecovery(c: Context<AppEnv>) {
  const body = await parseBody(c, recoveryVerifySchema);
  const result = await auth.verifyPasswordResetOtp({ email: body.email, code: body.otp });
  return ok(c, result, "Code accepted. Choose a new password.");
}

const recoveryCompleteSchema = z.object({
  email: emailSchema,
  reset_token: z.string().trim().regex(/^[a-f0-9]{64}$/, "Restart the password reset."),
  password: newPasswordSchema,
});

export async function completePasswordRecovery(c: Context<AppEnv>) {
  const body = await parseBody(c, recoveryCompleteSchema);
  await auth.resetPassword({
    resetToken: body.reset_token,
    newPassword: body.password,
  });
  // Every existing session is retired by the password change; the caller must
  // sign in again with the new password.
  setCookie(c, env.sessionCookieName, "", expiredCookieOptions());
  return okEmpty(c, "Your password was changed. Please sign in again.");
}

const changePasswordSchema = z.object({
  current_password: z.string().min(1).max(200),
  new_password: newPasswordSchema,
});

export async function changePassword(c: Context<AppEnv>) {
  const user = c.get("user");
  const body = await parseBody(c, changePasswordSchema);
  const { session } = await auth.changePassword({
    userId: user.id,
    currentPassword: body.current_password,
    newPassword: body.new_password,
  });
  // The change retires the old cookie; issue the replacement in the same
  // response so the signed-in person is not bounced to the sign-in screen.
  setCookie(c, env.sessionCookieName, session.token, cookieOptions(session.maxAge));
  return ok(c, { user: session.user }, "Your password was changed.");
}
