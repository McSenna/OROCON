/**
 * Request validation with Zod. Server-side validation is authoritative: the
 * clients validate for a better experience only, never for correctness.
 */
import type { Context } from "hono";
import { z, type ZodType } from "zod";
import { DEFAULT_PAGE_SIZE, MAX_PAGE_SIZE } from "../config/constants.ts";
import { badRequest, validationFailed } from "../errors/AppError.ts";

/** Flattens Zod issues into `{ field: [messages] }`. */
function fieldErrors(error: z.ZodError): Record<string, string[]> {
  const out: Record<string, string[]> = {};
  for (const issue of error.issues) {
    const key = issue.path.length ? issue.path.join(".") : "_";
    (out[key] ??= []).push(issue.message);
  }
  return out;
}

/** Parses and validates a JSON body, or throws 422 with field detail. */
export async function parseBody<T>(c: Context, schema: ZodType<T>): Promise<T> {
  let raw: unknown;
  try {
    raw = await c.req.json();
  } catch {
    throw badRequest("A JSON request body is required.");
  }
  const result = schema.safeParse(raw);
  if (!result.success) {
    throw validationFailed("Please correct the highlighted fields.", fieldErrors(result.error));
  }
  return result.data;
}

/** Parses query parameters. */
export function parseQuery<T>(c: Context, schema: ZodType<T>): T {
  const result = schema.safeParse(Object.fromEntries(new URL(c.req.url).searchParams));
  if (!result.success) {
    throw validationFailed("Invalid query parameters.", fieldErrors(result.error));
  }
  return result.data;
}

/** A positive integer path parameter, e.g. an id. */
export function parseIdParam(c: Context, name = "id"): number {
  const raw = c.req.param(name);
  const value = Number(raw);
  if (!Number.isInteger(value) || value < 1) {
    throw validationFailed(`A valid ${name} is required.`);
  }
  return value;
}

// -- Reusable field schemas ---------------------------------------------------

export const emailSchema = z
  .string()
  .trim()
  .min(3)
  .max(150)
  .email("Enter a valid email address.")
  .transform((v) => v.toLowerCase());

/**
 * Password policy for new credentials. Length is the dominant factor, so the
 * floor is 10 characters rather than a short password with composition rules.
 */
export const newPasswordSchema = z
  .string()
  .min(10, "Use at least 10 characters.")
  .max(200, "Use at most 200 characters.");

/** Philippine mobile or landline, stored as entered by the resident. */
export const phoneSchema = z
  .string()
  .trim()
  .min(7, "Enter a valid contact number.")
  .max(20)
  .regex(/^[0-9+()\-\s]+$/, "Enter a valid contact number.");

export const otpSchema = z.string().trim().regex(/^[0-9]{6}$/, "Enter the 6-digit code.");

/** ISO calendar date, as the clients send it. */
export const isoDateSchema = z
  .string()
  .trim()
  .regex(/^\d{4}-\d{2}-\d{2}$/, "Use the YYYY-MM-DD date format.")
  .refine((v) => {
    const [y, m, d] = v.split("-").map(Number);
    const parsed = new Date(Date.UTC(y, m - 1, d));
    // Rejects 2026-02-31 and friends, which Date would otherwise roll forward.
    return parsed.getUTCFullYear() === y && parsed.getUTCMonth() === m - 1 && parsed.getUTCDate() === d;
  }, "That date does not exist.");

/**
 * Idempotency key for operations that must not run twice. The format matches
 * the legacy appointment workflow's retry identifier.
 */
export const requestKeySchema = z
  .string()
  .regex(/^[A-Za-z0-9_-]{16,128}$/, "Invalid request retry identifier.");

export const paginationSchema = z.object({
  page: z.coerce.number().int().min(1).default(1),
  page_size: z.coerce.number().int().min(1).max(MAX_PAGE_SIZE).default(DEFAULT_PAGE_SIZE),
});

/** Turns page/page_size into LIMIT/OFFSET. */
export function toLimitOffset(input: { page: number; page_size: number }): {
  limit: number;
  offset: number;
  page: number;
  pageSize: number;
} {
  return {
    limit: input.page_size,
    offset: (input.page - 1) * input.page_size,
    page: input.page,
    pageSize: input.page_size,
  };
}

/** Free-text search term, trimmed and length-capped. */
export const searchSchema = z.string().trim().max(120).optional();

export { z };
