/**
 * Complaints: filing, responding, status changes and evidence photos.
 *
 * A complaint can name neighbours and describe disputes, so reads are scoped:
 * a resident sees their own, an administrator sees the queue, and evidence
 * images are streamed only to someone entitled to the complaint.
 *
 * Filing is multipart, because that is what both existing clients send: the
 * text fields and an optional photo arrive in one request.
 */
import type { Context } from "hono";
import { COMPLAINT_STATUSES } from "../../config/constants.ts";
import { env } from "../../config/env.ts";
import { badRequest, forbidden } from "../../errors/AppError.ts";
import { assertCanAccessUser, type AppEnv } from "../../middleware/auth.ts";
import {
  paginationSchema,
  parseBody,
  parseIdParam,
  parseQuery,
  toLimitOffset,
  z,
} from "../../middleware/validate.ts";
import * as complaints from "../../services/complaintService.ts";
import * as residentService from "../../services/residentService.ts";
import * as storage from "../../services/storageService.ts";
import { created, ok } from "../respond.ts";

const CONTROL_CHARS = /[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/;

type ComplaintFields = {
  userId: number | null;
  category: string;
  subject: string | null;
  complaintText: string;
  image: File | null;
};

/**
 * Reads the filing fields from either a multipart form or a JSON body.
 *
 * The web and mobile clients both post multipart; JSON is accepted so an
 * integration without a file can use the same route.
 */
async function readComplaintFields(c: Context<AppEnv>): Promise<ComplaintFields> {
  const contentType = c.req.header("content-type") ?? "";
  const errors: Record<string, string> = {};

  let raw: Record<string, unknown>;
  let image: File | null = null;

  if (contentType.includes("multipart/form-data")) {
    const form = await c.req.formData();
    raw = Object.fromEntries(
      [...form.entries()].filter(([, value]) => typeof value === "string"),
    );
    const file = form.get("image");
    if (file instanceof File && file.size > 0) image = file;
  } else {
    try {
      raw = (await c.req.json()) as Record<string, unknown>;
    } catch {
      throw badRequest("Send the complaint as a form or a JSON body.");
    }
  }

  const category = String(raw.category ?? "General").trim();
  const subjectRaw = raw.subject === undefined || raw.subject === null ? "" : String(raw.subject).trim();
  const text = String(raw.complaint_text ?? raw.description ?? "").trim();

  if (category === "" || [...category].length > 100) errors.category = "Choose a complaint category.";
  if (subjectRaw !== "" && [...subjectRaw].length > 180) {
    errors.subject = "Keep the subject within 180 characters.";
  }
  if (text === "" || [...text].length > 5000 || CONTROL_CHARS.test(text)) {
    errors.complaint_text = "Describe your complaint in at most 5000 characters.";
  }
  if (image && image.size > env.maxUploadBytes) {
    errors.image = `Attach an image of at most ${Math.floor(env.maxUploadBytes / 1_000_000)} MB.`;
  }
  if (Object.keys(errors).length > 0) {
    throw badRequest("Please correct the highlighted fields.");
  }

  const userIdRaw = raw.user_id === undefined || raw.user_id === null ? null : Number(raw.user_id);
  return {
    userId: userIdRaw !== null && Number.isInteger(userIdRaw) ? userIdRaw : null,
    category,
    subject: subjectRaw === "" ? null : subjectRaw,
    complaintText: text,
    image,
  };
}

/**
 * Stores an attached photo and records it on the complaint.
 *
 * Done after the complaint exists so the object is always reachable from a
 * row; a failed upload leaves the complaint filed, which is the right
 * trade-off — the text is what matters most.
 */
async function attachImageIfPresent(
  c: Context<AppEnv>,
  complaintId: number,
  image: File | null,
): Promise<boolean> {
  if (!image) return false;
  const stored = await storage.putImage({
    namespace: storage.NAMESPACES.complaintEvidence,
    scope: complaintId,
    bytes: new Uint8Array(await image.arrayBuffer()),
  });
  await complaints.attachComplaintEvidence({
    actor: c.get("user"),
    complaintId,
    objectKey: stored.key,
  });
  return true;
}

export async function createComplaint(c: Context<AppEnv>) {
  const user = c.get("user");
  const fields = await readComplaintFields(c);
  // A supplied user_id must be the caller's own: a resident files for
  // themselves, and an administrator uses the walk-in route.
  if (fields.userId !== null) assertCanAccessUser(user, fields.userId);

  const complaint = await complaints.createComplaint({
    actor: user,
    category: fields.category,
    subject: fields.subject,
    complaintText: fields.complaintText,
  });
  const hasImage = await attachImageIfPresent(c, complaint.id, fields.image);

  return created(c, { complaint: { ...complaint, has_image: hasImage } }, "Your complaint was filed.");
}

export async function createWalkInComplaint(c: Context<AppEnv>) {
  const fields = await readComplaintFields(c);
  if (fields.userId === null) {
    throw badRequest("A walk-in complaint must identify the resident's account.");
  }

  const complaint = await complaints.createWalkInComplaint({
    actor: c.get("user"),
    userId: fields.userId,
    category: fields.category,
    subject: fields.subject,
    complaintText: fields.complaintText,
  });
  const hasImage = await attachImageIfPresent(c, complaint.id, fields.image);

  return created(c, { complaint: { ...complaint, has_image: hasImage } }, "Walk-in complaint recorded.");
}

const respondSchema = z.object({
  id: z.coerce.number().int().positive(),
  response: z.string().trim().min(1).max(5000),
  expected_status: z.enum(COMPLAINT_STATUSES),
});

export async function respond(c: Context<AppEnv>) {
  const body = await parseBody(c, respondSchema);
  const complaint = await complaints.respondToComplaint({
    actor: c.get("user"),
    complaintId: body.id,
    response: body.response,
    expectedStatus: body.expected_status,
  });
  return ok(c, { complaint }, "Response recorded.");
}

const statusSchema = z.object({
  id: z.coerce.number().int().positive(),
  status: z.enum(COMPLAINT_STATUSES),
  expected_status: z.enum(COMPLAINT_STATUSES),
  resolution: z.string().trim().max(5000).nullable().optional(),
  closure_reason: z.string().trim().max(32).nullable().optional(),
});

export async function updateStatus(c: Context<AppEnv>) {
  const body = await parseBody(c, statusSchema);
  const complaint = await complaints.updateComplaintStatus({
    actor: c.get("user"),
    complaintId: body.id,
    nextStatus: body.status,
    expectedStatus: body.expected_status,
    resolution: body.resolution ?? null,
    closureReason: body.closure_reason ?? null,
  });
  return ok(c, { complaint }, "Complaint updated.");
}

/** Attaches a photograph to a complaint that was already filed. */
export async function attachEvidence(c: Context<AppEnv>) {
  const complaintId = parseIdParam(c);
  const form = await c.req.formData();
  const file = form.get("image");
  if (!(file instanceof File) || file.size === 0) throw badRequest("Attach an image file.");
  if (file.size > env.maxUploadBytes) {
    throw badRequest(`Attach an image of at most ${Math.floor(env.maxUploadBytes / 1_000_000)} MB.`);
  }

  await attachImageIfPresent(c, complaintId, file);
  const complaint = await complaints.getComplaintDetails(complaintId, c.get("user"));
  return ok(c, { complaint }, "Evidence attached.");
}

/**
 * Streams a complaint's evidence image.
 *
 * Authorization is re-checked by loading the complaint as this caller, so a
 * guessed complaint id reveals nothing.
 */
export async function serveImage(c: Context<AppEnv>) {
  const complaint = await complaints.getComplaintDetails(parseIdParam(c), c.get("user"));
  if (!complaint.image) {
    return ok(c, { has_image: false }, "No image is attached to this complaint.");
  }

  const file = await storage.readObject(complaint.image, storage.NAMESPACES.complaintEvidence);
  return c.body(
    file.body as unknown as ArrayBuffer,
    200,
    storage.privateFileHeaders(file.contentType, file.sizeBytes),
  );
}

// -- Reads -------------------------------------------------------------------

export async function getUserComplaints(c: Context<AppEnv>) {
  const user = c.get("user");
  const targetId = parseIdParam(c);
  assertCanAccessUser(user, targetId);
  const rows = await complaints.getResidentComplaints(targetId);
  return ok(c, { complaints: rows }, "Complaints loaded.");
}

export async function getMyComplaints(c: Context<AppEnv>) {
  const rows = await complaints.getResidentComplaints(c.get("user").id);
  return ok(c, { complaints: rows }, "Complaints loaded.");
}

const listQuerySchema = paginationSchema.extend({
  status: z.enum(COMPLAINT_STATUSES).optional(),
  category: z.string().trim().max(100).optional(),
  search: z.string().trim().max(120).optional(),
});

export async function getAllComplaints(c: Context<AppEnv>) {
  const query = parseQuery(c, listQuerySchema);
  const { limit, offset } = toLimitOffset(query);
  const result = await complaints.listComplaints({
    status: query.status,
    category: query.category,
    search: query.search,
    limit,
    offset,
  });
  return ok(c, result, "Complaints loaded.");
}

export async function getComplaint(c: Context<AppEnv>) {
  const complaint = await complaints.getComplaintDetails(parseIdParam(c), c.get("user"));
  return ok(c, { complaint }, "Complaint loaded.");
}

export async function getStatistics(c: Context<AppEnv>) {
  if (c.get("user").role !== "admin") throw forbidden("Administrator access required.");
  return ok(c, await complaints.getComplaintStatistics(), "Complaint statistics loaded.");
}

export async function getResidentComplaints(c: Context<AppEnv>) {
  const result = await residentService.getResidentServiceHistory(parseIdParam(c), "complaints");
  return ok(c, result, "Resident complaints loaded.");
}
