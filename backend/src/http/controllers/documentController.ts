/**
 * Document requests: the catalogue, a resident's requests, the administrative
 * queue, fees and receipts, and the printable forms.
 */
import type { Context } from "hono";
import { DOCUMENT_STATUSES } from "../../config/constants.ts";
import { QUEUE_FILTERS } from "../../repositories/documentQueueRepository.ts";
import { PURPOSES_PROVISIONAL, resolvePurpose } from "../../config/documentPurposes.ts";
import { badRequest } from "../../errors/AppError.ts";
import { assertCanAccessUser, type AppEnv } from "../../middleware/auth.ts";
import {
  parseBody,
  parseIdParam,
  parseQuery,
  paginationSchema,
  toLimitOffset,
  z,
} from "../../middleware/validate.ts";
import * as documents from "../../services/documentService.ts";
import * as pdfs from "../../services/documentPdfService.ts";
import * as residentService from "../../services/residentService.ts";
import { created, ok } from "../respond.ts";

const businessClearanceSchema = z.object({
  business_name: z.string().trim().min(1).max(200),
  business_location: z.string().trim().min(1).max(500),
  owner_manager: z.string().trim().min(1).max(255),
  postal_address: z.string().trim().min(1).max(500),
  application_type: z.enum(["new", "renewal"]),
});

function toBusinessClearance(input: z.infer<typeof businessClearanceSchema> | undefined) {
  if (!input) return null;
  return {
    businessName: input.business_name,
    businessLocation: input.business_location,
    ownerManager: input.owner_manager,
    postalAddress: input.postal_address,
    applicationType: input.application_type,
  };
}

// -- Catalogue -------------------------------------------------------------------

export async function getDocumentTypes(c: Context<AppEnv>) {
  // Fees come from document_fee_versions, so the figure a resident is shown is
  // the figure that will be snapshotted onto their request.
  const catalogue = await documents.getDocumentCatalogue();
  return ok(
    c,
    { document_types: catalogue, purpose_options_provisional: PURPOSES_PROVISIONAL },
    "Document types loaded.",
  );
}

export async function getAdminDocumentTypes(c: Context<AppEnv>) {
  const result = await documents.getAdminDocumentTypesWithFees();
  return ok(
    c,
    { document_types: result.types, supported_services: [...result.supported_services] },
    "Document types loaded.",
  );
}

const createTypeSchema = z.object({
  name: z.string().trim().min(1).max(150),
  description: z.string().trim().max(2000).nullable().optional(),
});

export async function createDocumentType(c: Context<AppEnv>) {
  const body = await parseBody(c, createTypeSchema);
  const row = await documents.createDocumentType({
    actor: c.get("user"),
    name: body.name,
    description: body.description ?? null,
  });
  return created(c, { document_type: row }, "Document type added.");
}

const updateTypeSchema = z.object({
  id: z.coerce.number().int().positive(),
  name: z.string().trim().min(1).max(150).optional(),
  description: z.string().trim().max(2000).nullable().optional(),
});

export async function updateDocumentType(c: Context<AppEnv>) {
  const body = await parseBody(c, updateTypeSchema);
  const row = await documents.updateDocumentType({
    actor: c.get("user"),
    id: body.id,
    name: body.name,
    description: body.description,
  });
  return ok(c, { document_type: row }, "Document type updated.");
}

const typeStatusSchema = z.object({
  id: z.coerce.number().int().positive(),
  is_active: z.boolean(),
});

export async function updateDocumentTypeStatus(c: Context<AppEnv>) {
  const body = await parseBody(c, typeStatusSchema);
  await documents.setDocumentTypeStatus({
    actor: c.get("user"),
    id: body.id,
    isActive: body.is_active,
  });
  return ok(c, { id: body.id, is_active: body.is_active }, "Document type status updated.");
}

const feeSchema = z.object({
  document_type: z.string().trim().min(1).max(150),
  amount_centavos: z.coerce.number().int().min(0),
  policy_ref: z.string().trim().min(1).max(120),
});

export async function publishFee(c: Context<AppEnv>) {
  const body = await parseBody(c, feeSchema);
  const version = await documents.publishFeeVersion({
    actor: c.get("user"),
    documentType: body.document_type,
    amountCentavos: body.amount_centavos,
    policyRef: body.policy_ref,
  });
  return created(c, { fee_version: version }, "Fee published.");
}

// -- Resident requests ------------------------------------------------------------

/**
 * What a client may send to identify the document and its purpose.
 *
 * Every field here is one the existing clients actually send: the admin walk-in
 * modal identifies the document by `document_type_id`, the resident screens by
 * name, and all of them choose a purpose by `purpose_code` from the list that
 * GET /documents/types returned. A literal `purpose` is still accepted for a
 * direct API caller, but a code always wins: the stored purpose is then the
 * barangay's own wording, not text a client composed.
 */
const requestedDocumentFields = {
  document_type: z.union([z.string().trim().max(150), z.number().int().positive()]).optional(),
  document_type_id: z.coerce.number().int().positive().optional(),
  purpose_code: z.string().trim().max(100).optional(),
  custom_purpose: z.string().max(2000).optional(),
  purpose: z.string().trim().min(1).max(500).optional(),
};

/** Resolves the type name and purpose a request will actually be stored with. */
async function resolveRequested(body: {
  document_type?: string | number;
  document_type_id?: number;
  purpose_code?: string;
  custom_purpose?: string;
  purpose?: string;
}): Promise<{ documentType: string; purpose: string }> {
  const documentType = await documents.resolveDocumentTypeName({
    documentType: body.document_type ?? null,
    documentTypeId: body.document_type_id ?? null,
  });

  if (body.purpose_code !== undefined && body.purpose_code !== "") {
    return { documentType, purpose: resolvePurpose(documentType, body.purpose_code, body.custom_purpose) };
  }
  if (body.purpose !== undefined && body.purpose !== "") {
    return { documentType, purpose: body.purpose };
  }
  throw badRequest("Select a purpose for this request.");
}

const requestSchema = z.object({
  ...requestedDocumentFields,
  business_clearance: businessClearanceSchema.optional(),
});

export async function submitRequest(c: Context<AppEnv>) {
  const body = await parseBody(c, requestSchema);
  const requested = await resolveRequested(body);
  const result = await documents.createDocumentRequest({
    actor: c.get("user"),
    documentType: requested.documentType,
    purpose: requested.purpose,
    businessClearance: toBusinessClearance(body.business_clearance),
  });
  return created(c, result, "Your document request was submitted.");
}

export async function getMyRequests(c: Context<AppEnv>) {
  const user = c.get("user");
  // The path may carry an id for the legacy clients; it must be the caller's.
  const requested = c.req.param("id");
  if (requested !== undefined) assertCanAccessUser(user, Number(requested));
  const requests = await documents.listRequestsForUser(user.id);
  return ok(c, { requests }, "Your document requests loaded.");
}

export async function getUserRequests(c: Context<AppEnv>) {
  const user = c.get("user");
  const targetId = parseIdParam(c);
  assertCanAccessUser(user, targetId);
  const requests = await documents.listRequestsForUser(targetId);
  return ok(c, { requests }, "Document requests loaded.");
}

const historyQuerySchema = z.object({ request_id: z.coerce.number().int().positive() });

export async function getStatusHistory(c: Context<AppEnv>) {
  const query = parseQuery(c, historyQuerySchema);
  const history = await documents.getDocumentStatusHistory(query.request_id, c.get("user"));
  return ok(c, { history }, "Status history loaded.");
}

export async function getRequestDetail(c: Context<AppEnv>) {
  const detail = await documents.getRequestWithDetail(parseIdParam(c), c.get("user"));
  return ok(c, detail, "Document request loaded.");
}

// -- Administrative queue -----------------------------------------------------------

const queueQuerySchema = paginationSchema.extend({
  status: z.enum(DOCUMENT_STATUSES).optional(),
  document_type: z.string().trim().max(150).optional(),
  search: z.string().trim().max(120).optional(),
});

/**
 * Query parameters the dashboard sends: `status` (including the pseudo-filters
 * `all` and `queue`), `page`, `per_page` and `q`. These names are the
 * dashboard's, carried over from the legacy queue endpoint.
 */
const adminQueueQuerySchema = z.object({
  status: z.enum(QUEUE_FILTERS).default("queue"),
  q: z.string().max(150).default(""),
  page: z.coerce.number().int().min(1).optional(),
  per_page: z.coerce.number().int().min(1).max(100).optional(),
});

export async function getAdminQueue(c: Context<AppEnv>) {
  const query = parseQuery(c, adminQueueQuerySchema);
  // Paging is opt-in, as it was before: with neither parameter the whole
  // filtered queue is returned.
  const paged = query.page !== undefined || query.per_page !== undefined;
  const result = await documents.listAdminQueue({
    status: query.status,
    search: query.q,
    page: paged ? (query.page ?? 1) : null,
    perPage: paged ? (query.per_page ?? 20) : null,
  });
  return ok(c, result, "Document queue loaded.");
}

export async function getAllRequests(c: Context<AppEnv>) {
  const query = parseQuery(c, queueQuerySchema);
  const { limit, offset } = toLimitOffset(query);
  const result = await documents.listAllRequests({
    status: query.status,
    documentType: query.document_type,
    search: query.search,
    limit,
    offset,
  });
  return ok(c, result, "Document requests loaded.");
}

export async function getAdminStatusHistory(c: Context<AppEnv>) {
  const query = parseQuery(c, historyQuerySchema);
  const history = await documents.getDocumentStatusHistory(query.request_id, c.get("user"));
  return ok(c, { history }, "Status history loaded.");
}

/**
 * Status changes carry the status the administrator was looking at.
 *
 * Without it, two administrators acting on the same stale screen could each
 * apply a transition the other never saw.
 */
const statusChangeSchema = z.object({
  id: z.coerce.number().int().positive().optional(),
  status: z.enum(DOCUMENT_STATUSES),
  expected_status: z.enum(DOCUMENT_STATUSES),
  admin_notes: z.string().trim().max(2000).nullable().optional(),
});

async function changeStatus(c: Context<AppEnv>, forcedStatus?: (typeof DOCUMENT_STATUSES)[number]) {
  const body = await parseBody(c, statusChangeSchema);
  const pathId = c.req.param("id");
  const requestId = pathId !== undefined ? Number(pathId) : body.id;
  if (!requestId || !Number.isInteger(requestId) || requestId < 1) {
    return ok(c, {}, "A valid document request id is required.");
  }

  const result = await documents.updateRequestStatus({
    actor: c.get("user"),
    requestId,
    nextStatus: forcedStatus ?? body.status,
    expectedStatus: body.expected_status,
    adminNotes: body.admin_notes ?? null,
  });
  return ok(
    c,
    result,
    result.replayed ? "That request was already in this status." : "Document request updated.",
  );
}

export const approveRequest = (c: Context<AppEnv>) => changeStatus(c, "approved");
export const rejectRequest = (c: Context<AppEnv>) => changeStatus(c, "rejected");
export const updateStatus = (c: Context<AppEnv>) => changeStatus(c);

const walkInSchema = z.object({
  user_id: z.coerce.number().int().positive().nullable().optional(),
  resident_id: z.coerce.number().int().positive().nullable().optional(),
  ...requestedDocumentFields,
  business_clearance: businessClearanceSchema.optional(),
});

export async function createWalkInRequest(c: Context<AppEnv>) {
  const body = await parseBody(c, walkInSchema);
  const requested = await resolveRequested(body);
  const result = await documents.createWalkInRequest({
    actor: c.get("user"),
    userId: body.user_id ?? null,
    residentId: body.resident_id ?? null,
    documentType: requested.documentType,
    purpose: requested.purpose,
    businessClearance: toBusinessClearance(body.business_clearance),
  });
  return created(c, result, "Walk-in request recorded.");
}

// -- Receipts ------------------------------------------------------------------------

const receiptSchema = z.object({
  request_id: z.coerce.number().int().positive(),
  // The reference printed on the official receipt book entry. It is also the
  // idempotency key: re-posting the same reference returns the same receipt.
  payment_ref: z.string().trim().min(1).max(64),
  // Digest of the payment evidence the cashier recorded, so the receipt can
  // be tied back to it later.
  evidence_sha256: z.string().trim().regex(/^[a-f0-9]{64}$/, "Provide the evidence digest."),
});

export async function issueReceipt(c: Context<AppEnv>) {
  const body = await parseBody(c, receiptSchema);
  const receipt = await documents.issueDocumentReceipt({
    actor: c.get("user"),
    requestId: body.request_id,
    paymentRef: body.payment_ref,
    evidenceSha256: body.evidence_sha256,
  });
  return created(c, receipt, "Receipt issued.");
}

export async function getReceipt(c: Context<AppEnv>) {
  const receipt = await documents.getReceipt(parseIdParam(c), c.get("user"));
  return ok(c, receipt, "Receipt loaded.");
}

const requesterSchema = z.object({
  request_id: z.coerce.number().int().positive(),
  presented_user_id: z.coerce.number().int().positive(),
});

export async function verifyRequester(c: Context<AppEnv>) {
  const body = await parseBody(c, requesterSchema);
  const result = await documents.verifyDocumentRequester(body.request_id, body.presented_user_id);
  return ok(c, result, "Requester check completed.");
}

// -- Printable forms -------------------------------------------------------------------

/**
 * Streams a generated document.
 *
 * A request that has not been released is returned as a draft: the response
 * says so in a header and in the filename, so a printed copy of an unapproved
 * request cannot pass as an issued document.
 */
async function sendPdf(c: Context<AppEnv>, kind: pdfs.DocumentKind) {
  const requestId = parseIdParam(c);
  const rendered = await pdfs.renderDocumentPdf(kind, requestId);
  return c.body(rendered.bytes as unknown as ArrayBuffer, 200, {
    ...pdfs.pdfHeaders(kind, requestId, rendered.official),
    "X-Oroconnect-Issue-Date": rendered.issue_date,
  });
}

export const clearancePdf = (c: Context<AppEnv>) => sendPdf(c, "clearance");
export const certificationPdf = (c: Context<AppEnv>) => sendPdf(c, "certification");
export const indigencyPdf = (c: Context<AppEnv>) => sendPdf(c, "indigency");
export const businessClearancePdf = (c: Context<AppEnv>) => sendPdf(c, "business_clearance");

/**
 * The clearance preview.
 *
 * Same content as the printable clearance and explicitly marked as a preview,
 * so nobody mistakes the screen for the issued document.
 */
export async function clearancePreview(c: Context<AppEnv>) {
  const requestId = parseIdParam(c);
  const rendered = await pdfs.renderClearancePdf(requestId);
  return c.body(rendered.bytes as unknown as ArrayBuffer, 200, {
    "Content-Type": "application/pdf",
    "Cache-Control": "private, no-store, max-age=0",
    "Content-Disposition": `inline; filename="clearance-preview-${requestId}.pdf"`,
    "X-Content-Type-Options": "nosniff",
    "X-Oroconnect-Document-State": rendered.official ? "released" : "draft",
  });
}

// -- Resident-scoped administrative views ------------------------------------------------

export async function getResidentDocuments(c: Context<AppEnv>) {
  const residentId = parseIdParam(c);
  const result = await residentService.getResidentServiceHistory(residentId, "documents");
  return ok(c, result, "Resident documents loaded.");
}
