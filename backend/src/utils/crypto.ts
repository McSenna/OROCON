/**
 * Cryptographic primitives. All randomness here is from the CSPRNG; nothing in
 * this file uses Math.random.
 */
import {
  createHmac,
  randomBytes,
  randomInt,
  createHash,
  timingSafeEqual as nodeTimingSafeEqual,
} from "node:crypto";
import bcrypt from "bcryptjs";
import { env } from "../config/env.ts";

const BCRYPT_ROUNDS = 12;

/** Hashes a password with bcrypt. Plaintext is never stored or logged. */
export function hashPassword(plain: string): Promise<string> {
  return bcrypt.hash(plain, BCRYPT_ROUNDS);
}

/**
 * Verifies a password against a stored hash.
 *
 * PHP's password_hash() emits the $2y$ prefix; bcryptjs understands $2a/$2b/$2y
 * alike, so hashes written by the legacy backend keep working unchanged.
 */
export async function verifyPassword(plain: string, hash: string): Promise<boolean> {
  if (!hash) return false;
  try {
    return await bcrypt.compare(plain, hash);
  } catch {
    return false;
  }
}

/**
 * Constant-time compare for secrets of any length. Hashing both sides first
 * keeps the comparison constant-time even when the lengths differ, which a bare
 * timingSafeEqual cannot do (it throws).
 */
export function timingSafeEqual(a: string, b: string): boolean {
  const ha = createHash("sha256").update(a, "utf8").digest();
  const hb = createHash("sha256").update(b, "utf8").digest();
  return nodeTimingSafeEqual(ha, hb);
}

/** Hex-encoded random token. 32 bytes -> 64 hex characters. */
export function randomToken(bytes = 32): string {
  return randomBytes(bytes).toString("hex");
}

/** Lowercase 32-character hex id, matching the schema's CHAR(32) public ids. */
export function randomPublicId(): string {
  return randomBytes(16).toString("hex");
}

/**
 * Numeric one-time password, uniformly distributed. randomInt avoids the modulo
 * bias a `randomBytes % 10` loop would introduce.
 */
export function generateNumericOtp(digits = 6): string {
  let out = "";
  for (let i = 0; i < digits; i += 1) out += randomInt(0, 10).toString();
  return out;
}

export function sha256Hex(value: string | Uint8Array): string {
  return createHash("sha256").update(value).digest("hex");
}

export function sha256Bytes(value: string | Uint8Array): Buffer {
  return createHash("sha256").update(value).digest();
}

/**
 * Privacy-preserving lookup key for an email address, as used by
 * password_reset_otps.email_key and password_recovery_audit.email_key: the
 * address itself is never stored on those rows.
 */
export function emailKey(email: string): string {
  return createHmac("sha256", env.appSecret).update(normalizeEmail(email)).digest("hex");
}

/** Emails compare case-insensitively, matching the schema's lower(email) index. */
export function normalizeEmail(email: string): string {
  return email.trim().toLowerCase();
}

/** Keyed signature over arbitrary payload parts. */
export function sign(parts: readonly string[]): string {
  const hmac = createHmac("sha256", env.appSecret);
  // Length-prefixing stops ["a","bc"] and ["ab","c"] signing identically.
  for (const part of parts) hmac.update(`${part.length}:${part}`);
  return hmac.digest("hex");
}

export function base64UrlEncode(value: string): string {
  return Buffer.from(value, "utf8").toString("base64url");
}

export function base64UrlDecode(value: string): string {
  return Buffer.from(value, "base64url").toString("utf8");
}
