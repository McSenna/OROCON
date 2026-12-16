/**
 * Application errors. Everything a handler throws deliberately is an AppError,
 * so the central error middleware can map it to a status and a safe message
 * without ever leaking a stack trace, SQL statement or credential.
 */

export type ErrorCode =
  | "VALIDATION_ERROR"
  | "UNAUTHENTICATED"
  | "FORBIDDEN"
  | "NOT_FOUND"
  | "CONFLICT"
  | "RATE_LIMITED"
  | "CSRF_INVALID"
  | "IMMUTABLE_RECORD"
  | "SERVICE_UNAVAILABLE"
  | "INTERNAL_ERROR";

/**
 * Field-level validation detail. A single message per field is what both
 * clients render; an array is accepted for Zod, and flattened on the way out.
 */
export type FieldErrorMap = Record<string, string | string[]>;

export class AppError extends Error {
  readonly status: number;
  readonly code: ErrorCode;
  /** Field-level detail, surfaced for validation failures. */
  readonly errors?: FieldErrorMap;
  /** Extra safe payload merged into `data` (e.g. allowed values). */
  readonly data?: Record<string, unknown>;

  constructor(
    status: number,
    code: ErrorCode,
    message: string,
    options: { errors?: FieldErrorMap; data?: Record<string, unknown>; cause?: unknown } = {},
  ) {
    super(message, { cause: options.cause });
    this.name = "AppError";
    this.status = status;
    this.code = code;
    this.errors = options.errors;
    this.data = options.data;
  }
}

export const badRequest = (message: string, errors?: FieldErrorMap) =>
  new AppError(400, "VALIDATION_ERROR", message, { errors });

export const validationFailed = (message: string, errors?: FieldErrorMap, data?: Record<string, unknown>) =>
  new AppError(422, "VALIDATION_ERROR", message, { errors, data });

export const unauthenticated = (message = "Authentication required.") =>
  new AppError(401, "UNAUTHENTICATED", message);

export const forbidden = (message = "You do not have access to this action.") =>
  new AppError(403, "FORBIDDEN", message);

export const notFound = (message = "Resource not found.") => new AppError(404, "NOT_FOUND", message);

export const conflict = (message: string, data?: Record<string, unknown>) =>
  new AppError(409, "CONFLICT", message, { data });

export const rateLimited = (message = "Too many attempts. Please try again later.", retryAfterSeconds?: number) =>
  new AppError(429, "RATE_LIMITED", message, {
    data: retryAfterSeconds === undefined ? undefined : { retry_after_seconds: retryAfterSeconds },
  });

export const csrfInvalid = (message = "Request security check failed.") =>
  // 403 with code CSRF_INVALID: the web client checks this code specifically so
  // it retries the bootstrap instead of redirecting to the login page.
  new AppError(403, "CSRF_INVALID", message);

export const immutableRecord = (message: string) => new AppError(409, "IMMUTABLE_RECORD", message);

export const serviceUnavailable = (message: string, cause?: unknown) =>
  new AppError(503, "SERVICE_UNAVAILABLE", message, { cause });

export function isAppError(err: unknown): err is AppError {
  return err instanceof AppError;
}
