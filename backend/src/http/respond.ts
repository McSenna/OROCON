/**
 * The API response envelope.
 *
 * Shape is fixed by the existing web and mobile clients, which read
 * `{ success, message, data }` on every route, so it is preserved exactly
 * rather than replaced with a new convention.
 */
import type { Context } from "hono";
import type { ContentfulStatusCode } from "hono/utils/http-status";
import type { FieldErrorMap } from "../errors/AppError.ts";

export type ApiSuccess<T> = { success: true; message: string; data: T };
/**
 * A failure carries no extra top-level key: the envelope is exactly
 * `{ success, message, data }`, as the legacy response helper emitted it. The
 * error code and any field errors live inside `data`, which is where both
 * clients look (`response.data.data.code`, `response.data.data.errors`).
 */
export type ApiFailure = {
  success: false;
  message: string;
  data: Record<string, unknown>;
};

/** 200 with a payload. */
export function ok<T extends Record<string, unknown>>(c: Context, data: T, message = "OK") {
  return c.json<ApiSuccess<T>>({ success: true, message, data }, 200);
}

/** 201 for a created resource. */
export function created<T extends Record<string, unknown>>(c: Context, data: T, message = "Created.") {
  return c.json<ApiSuccess<T>>({ success: true, message, data }, 201);
}

/** 202 when work was accepted but not completed synchronously. */
export function accepted<T extends Record<string, unknown>>(c: Context, data: T, message = "Accepted for processing.") {
  return c.json<ApiSuccess<T>>({ success: true, message, data }, 202);
}

/** Success with no payload. Clients still expect the envelope, so not 204. */
export function okEmpty(c: Context, message = "OK") {
  return c.json<ApiSuccess<Record<string, never>>>({ success: true, message, data: {} }, 200);
}

/**
 * Field errors as the clients read them.
 *
 * Both the web admin form (`response.data.errors[field]`) and the mobile
 * screens render one string per field, so an array of Zod messages is joined
 * rather than passed through as an array.
 */
function flattenFieldErrors(errors: FieldErrorMap): Record<string, string> {
  const out: Record<string, string> = {};
  for (const [field, value] of Object.entries(errors)) {
    out[field] = Array.isArray(value) ? value.join(" ") : value;
  }
  return out;
}

/**
 * A failure response.
 *
 * The code and any field errors are nested inside `data`, which is where the
 * existing clients look: the web dashboard retries its security bootstrap on
 * `data.code === 'CSRF_INVALID'` rather than redirecting to the login page, and
 * both clients render `data.errors[field]`. Field errors name request fields
 * and carry safe wording only: no SQL, no stack trace, no internal identifier.
 */
export function failure(
  c: Context,
  status: ContentfulStatusCode,
  message: string,
  code?: string,
  errors?: FieldErrorMap,
  data: Record<string, unknown> = {},
) {
  const payload: Record<string, unknown> = { ...data };
  if (code) payload.code = code;
  if (errors && Object.keys(errors).length > 0) {
    payload.errors = flattenFieldErrors(errors);
  }
  return c.json<ApiFailure>({ success: false, message, data: payload }, status);
}

/**
 * Pagination as the dashboard reads it.
 *
 * The admin notification and activity-log screens both read
 * `data.pagination = { page, limit, total, pages }`, which is the shape the
 * legacy controllers emitted. It is deliberately not the same as Paginated<T>
 * below: that one belongs to routes with no existing client.
 */
export function legacyPagination(page: number, limit: number, total: number) {
  return { page, limit, total, pages: total > 0 ? Math.ceil(total / limit) : 1 };
}

/** Standard envelope for a paginated list. */
export type Paginated<T> = {
  items: T[];
  total: number;
  page: number;
  page_size: number;
  total_pages: number;
};

export function paginate<T>(items: T[], total: number, page: number, pageSize: number): Paginated<T> {
  return {
    items,
    total,
    page,
    page_size: pageSize,
    total_pages: pageSize > 0 ? Math.ceil(total / pageSize) : 0,
  };
}
