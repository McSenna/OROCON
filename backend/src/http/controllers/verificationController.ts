/**
 * Identity verification: submitting evidence, the review queue, decisions, and
 * the disputes process for accounts approved on a name match alone.
 *
 * Evidence images are streamed through authenticated endpoints rather than
 * signed URLs, so each read is checked against the caller.
 */
import type { Context } from "hono";
import { SUPPORTED_ID_TYPES, VERIFICATION_LOG_STATUSES } from "../../config/constants.ts";
import { env } from "../../config/env.ts";
import { badRequest } from "../../errors/AppError.ts";
import { assertCanAccessUser, type AppEnv } from "../../middleware/auth.ts";
import {
  paginationSchema,
  parseBody,
  parseIdParam,
  parseQuery,
  toLimitOffset,
  z,
} from "../../middleware/validate.ts";
import * as analytics from "../../services/analyticsService.ts";
import * as verification from "../../services/verificationService.ts";
import * as storage from "../../services/storageService.ts";
import { created, ok } from "../respond.ts";

/**
 * Submits selfie and government ID images for review.
 *
 * Multipart, as both clients send it. Nothing about the images is scored here:
 * there is no biometric provider, and inventing a match confidence would be
 * inventing evidence.
 */
export async function verify(c: Context<AppEnv>) {
  const form = await c.req.formData();
  const selfie = form.get("selfie");
  const governmentId = form.get("government_id") ?? form.get("id_image");
  const idType = String(form.get("government_id_type") ?? form.get("id_type") ?? "").trim();

  if (!(selfie instanceof File) || selfie.size === 0) throw badRequest("Attach your selfie.");
  if (!(governmentId instanceof File) || governmentId.size === 0) {
    throw badRequest("Attach a photo of your government ID.");
  }
  if (selfie.size > env.maxUploadBytes || governmentId.size > env.maxUploadBytes) {
    throw badRequest(
      `Each image must be at most ${Math.floor(env.maxUploadBytes / 1_000_000)} MB.`,
    );
  }
  if (!(SUPPORTED_ID_TYPES as readonly string[]).includes(idType)) {
    throw badRequest("Choose a National ID, driver's licence or postal ID.");
  }

  const result = await verification.submitVerification({
    user: c.get("user"),
    submission: {
      selfie: new Uint8Array(await selfie.arrayBuffer()),
      governmentId: new Uint8Array(await governmentId.arrayBuffer()),
      governmentIdType: idType,
      ocrData: null,
    },
  });

  return created(c, result, result.message);
}

// -- Resident-facing reads ------------------------------------------------------

export async function status(c: Context<AppEnv>) {
  const user = c.get("user");
  const pathId = c.req.param("id");
  if (pathId !== undefined) assertCanAccessUser(user, Number(pathId));
  return ok(c, await verification.getVerificationStatus(user), "Verification status loaded.");
}

export async function timeline(c: Context<AppEnv>) {
  const user = c.get("user");
  const pathId = c.req.param("id");
  const targetId = pathId !== undefined ? Number(pathId) : user.id;
  if (targetId !== user.id) assertCanAccessUser(user, targetId);
  return ok(c, await verification.getTimeline(targetId), "Verification timeline loaded.");
}

export async function registrationStatus(c: Context<AppEnv>) {
  const user = c.get("sessionUser");
  if (!user) {
    // A guest has not started a registration that this endpoint can report on.
    return ok(
      c,
      { account_status: "unauthenticated", next_step: "sign_in" },
      "Sign in to see your registration status.",
    );
  }
  return ok(c, await verification.getRegistrationStatus(user), "Registration status loaded.");
}

// -- Review queue ---------------------------------------------------------------

const queueQuerySchema = paginationSchema.extend({
  status: z.enum(VERIFICATION_LOG_STATUSES).optional(),
  risk_level: z.enum(["low_risk", "medium_risk", "high_risk"]).optional(),
});

export async function queue(c: Context<AppEnv>) {
  const query = parseQuery(c, queueQuerySchema);
  const { limit, offset } = toLimitOffset(query);
  // The review screen reads data.items; the service names the list queue.
  const result = await verification.getReviewQueue({
    status: query.status,
    riskLevel: query.risk_level,
    limit,
    offset,
  });
  return ok(c, { items: result.queue, total: result.total }, "Verification queue loaded.");
}

export async function recent(c: Context<AppEnv>) {
  return ok(c, await verification.getRecentVerifications(50), "Recent verifications loaded.");
}

export async function detail(c: Context<AppEnv>) {
  return ok(c, await verification.getVerificationDetail(parseIdParam(c)), "Verification loaded.");
}

export async function analyticsSummary(c: Context<AppEnv>) {
  const query = parseQuery(c, z.object({ days: z.coerce.number().int().min(1).max(365).optional() }));
  return ok(
    c,
    await analytics.getVerificationStatistics(query.days ?? 30),
    "Verification analytics loaded.",
  );
}

/** Streams the stored selfie for an authorized administrator. */
export async function serveSelfie(c: Context<AppEnv>) {
  const file = await verification.readEvidenceImage(parseIdParam(c), "selfie");
  return c.body(
    file.body as unknown as ArrayBuffer,
    200,
    storage.privateFileHeaders(file.contentType, file.sizeBytes),
  );
}

/** Streams the stored government ID image for an authorized administrator. */
export async function serveGovernmentId(c: Context<AppEnv>) {
  const file = await verification.readEvidenceImage(parseIdParam(c), "government_id");
  return c.body(
    file.body as unknown as ArrayBuffer,
    200,
    storage.privateFileHeaders(file.contentType, file.sizeBytes),
  );
}

// -- Decisions ---------------------------------------------------------------------

const beginSchema = z.object({ verification_log_id: z.coerce.number().int().positive() });

export async function begin(c: Context<AppEnv>) {
  const body = await parseBody(c, beginSchema);
  const log = await verification.beginReview({
    actor: c.get("user"),
    logId: body.verification_log_id,
  });
  return ok(c, { verification: log }, "Case opened for review.");
}

const approveSchema = z.object({
  verification_log_id: z.coerce.number().int().positive(),
  expected_status: z.enum(["pending", "under_review"]),
  resident_id: z.coerce.number().int().positive().nullable().optional(),
  notes: z.string().trim().max(2000).nullable().optional(),
});

export async function approve(c: Context<AppEnv>) {
  const body = await parseBody(c, approveSchema);
  const log = await verification.approveVerification({
    actor: c.get("user"),
    logId: body.verification_log_id,
    expectedStatus: body.expected_status,
    residentId: body.resident_id ?? null,
    notes: body.notes ?? null,
  });
  return ok(c, { verification: log }, "Verification approved.");
}

const rejectSchema = z.object({
  verification_log_id: z.coerce.number().int().positive(),
  expected_status: z.enum(["pending", "under_review"]),
  reason: z.string().trim().min(1).max(100),
  notes: z.string().trim().max(2000).nullable().optional(),
});

export async function reject(c: Context<AppEnv>) {
  const body = await parseBody(c, rejectSchema);
  const log = await verification.rejectVerification({
    actor: c.get("user"),
    logId: body.verification_log_id,
    expectedStatus: body.expected_status,
    reason: body.reason,
    notes: body.notes ?? null,
  });
  return ok(c, { verification: log }, "Verification rejected.");
}

/**
 * The context a reviewer needs to resolve a registration: the submitted
 * details beside the masterlist candidates, with the match classification.
 */
export async function resolutionContext(c: Context<AppEnv>) {
  const query = parseQuery(
    c,
    z.object({ verification_log_id: z.coerce.number().int().positive() }),
  );
  return ok(
    c,
    await verification.getVerificationDetail(query.verification_log_id),
    "Registration review context loaded.",
  );
}

/**
 * Resolves a registration by deciding which official record the applicant is,
 * or that none of them is.
 */
const resolveSchema = z.object({
  verification_log_id: z.coerce.number().int().positive(),
  expected_status: z.enum(["pending", "under_review"]),
  decision: z.enum(["approve", "reject"]),
  resident_id: z.coerce.number().int().positive().nullable().optional(),
  reason: z.string().trim().max(100).optional(),
  notes: z.string().trim().max(2000).nullable().optional(),
});

export async function resolveRegistration(c: Context<AppEnv>) {
  const body = await parseBody(c, resolveSchema);

  if (body.decision === "approve") {
    const log = await verification.approveVerification({
      actor: c.get("user"),
      logId: body.verification_log_id,
      expectedStatus: body.expected_status,
      residentId: body.resident_id ?? null,
      notes: body.notes ?? null,
    });
    return ok(c, { verification: log }, "Registration approved.");
  }

  const reason = body.reason?.trim();
  if (!reason) throw badRequest("Give the reason this registration was not approved.");

  const log = await verification.rejectVerification({
    actor: c.get("user"),
    logId: body.verification_log_id,
    expectedStatus: body.expected_status,
    reason,
    notes: body.notes ?? null,
  });
  return ok(c, { verification: log }, "Registration rejected.");
}

// -- Disputes over name-only approvals ------------------------------------------------

export async function autoApprovals(c: Context<AppEnv>) {
  return ok(c, await verification.getAutoApprovedAccounts(200), "Automatic approvals loaded.");
}

const disputeSchema = z.object({
  user_id: z.coerce.number().int().positive(),
  reason: z.string().trim().min(1).max(1000),
});

export async function suspend(c: Context<AppEnv>) {
  const body = await parseBody(c, disputeSchema);
  const result = await verification.suspendAutoApproved({
    actor: c.get("user"),
    userId: body.user_id,
    reason: body.reason,
  });
  return ok(c, result, "Account suspended pending review.");
}

export async function reinstate(c: Context<AppEnv>) {
  const body = await parseBody(c, disputeSchema);
  const result = await verification.reinstateAutoApproved({
    actor: c.get("user"),
    userId: body.user_id,
    reason: body.reason,
  });
  return ok(c, result, "Account reinstated.");
}

const releaseSchema = disputeSchema.extend({
  resident_id: z.coerce.number().int().positive(),
});

export async function release(c: Context<AppEnv>) {
  const body = await parseBody(c, releaseSchema);
  const result = await verification.releaseDisputedLink({
    actor: c.get("user"),
    userId: body.user_id,
    residentId: body.resident_id,
    reason: body.reason,
  });
  return ok(c, result, "Masterlist link released.");
}
