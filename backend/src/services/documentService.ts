/**
 * Document request management.
 *
 * Business rules carried over from the legacy DocumentWorkflowService:
 *   - the catalogue is the database's document_types, not a hard-coded list;
 *   - Barangay Business Clearance carries its own detail record, and no other
 *     document requires those fields;
 *   - the lifecycle is pending -> approved -> in_progress -> ready_for_pickup
 *     -> released, with rejection available only before work starts;
 *   - every status change is written to document_request_status_log, which is
 *     append-only in the database;
 *   - the fee in force is snapshotted against the request when it is created,
 *     so a later fee change never alters what a resident was quoted.
 */
import {
  BUSINESS_CLEARANCE,
  DOCUMENT_CATALOG,
  DOCUMENT_TRANSITIONS,
  type DocumentStatus,
} from "../config/constants.ts";
import {
  PURPOSES_PROVISIONAL,
  canonicalType,
  purposeOptionsFor,
  type PurposeOption,
} from "../config/documentPurposes.ts";
import { withTransaction, isUniqueViolation } from "../database/transaction.ts";
import { conflict, forbidden, notFound, validationFailed } from "../errors/AppError.ts";
import * as audit from "../repositories/auditRepository.ts";
import * as documents from "../repositories/documentRepository.ts";
import * as queue from "../repositories/documentQueueRepository.ts";
import * as residents from "../repositories/residentRepository.ts";
import * as users from "../repositories/userRepository.ts";
import type {
  AuthenticatedUser,
  BusinessClearanceDetailsRow,
  DocumentRequestRow,
  DocumentTypeRow,
  DocumentReceiptRow,
} from "../types/models.ts";
import { randomPublicId, sha256Hex } from "../utils/crypto.ts";
import { notifyUser } from "./notificationService.ts";

export type BusinessClearanceInput = {
  applicationType: "new" | "renewal";
  businessName: string;
  businessLocation: string;
  ownerManager: string;
  postalAddress: string;
};

export function canTransition(from: DocumentStatus, to: DocumentStatus): boolean {
  if (from === to) return true;
  return DOCUMENT_TRANSITIONS[from]?.includes(to) ?? false;
}

export async function getDocumentTypes(activeOnly = true) {
  return documents.listDocumentTypes(activeOnly);
}

/** Catalogue entries with the fee currently in force, read from the database. */
export type CatalogueEntry = {
  id: number;
  name: string;
  description: string | null;
  is_active: boolean;
  fee_centavos: number | null;
  currency: string;
  purpose_options: readonly PurposeOption[];
  purposes_provisional: boolean;
};

/**
 * The catalogue a resident chooses from.
 *
 * Only the three supported services appear: a document_types row outside the
 * catalogue stays in the database as history but cannot be requested, which is
 * what the legacy controller did by filtering on the canonical name.
 *
 * Each entry carries its purpose options, because every client renders them and
 * submits a code from this list rather than free text.
 */
export async function getDocumentCatalogue(): Promise<CatalogueEntry[]> {
  const [types, fees] = await Promise.all([documents.listDocumentTypes(true), documents.listCurrentFees()]);
  const byType = new Map(fees.map((f) => [f.document_type, f]));
  const catalogue: CatalogueEntry[] = [];

  for (const t of types) {
    const canonical = canonicalType(t.name);
    if (canonical === null) continue;
    const fee = byType.get(canonical);
    catalogue.push({
      id: t.id,
      name: canonical,
      description: t.description,
      // The clients filter on this; the query already returns active rows only,
      // so it is always true here and is sent for compatibility.
      is_active: true,
      // null means no fee version has been published yet, which is different
      // from a published fee of zero.
      fee_centavos: fee ? fee.amount_centavos : null,
      currency: "PHP",
      purpose_options: purposeOptionsFor(canonical),
      purposes_provisional: PURPOSES_PROVISIONAL,
    });
  }
  return catalogue;
}

export type AdminDocumentTypeEntry = {
  id: number;
  name: string;
  description: string | null;
  is_active: boolean;
  canonical_name: string | null;
  is_supported: boolean;
  is_requestable: boolean;
  name_editable: false;
  fee_centavos: number | null;
  fee_policy_ref: string | null;
};

export async function getAdminDocumentTypesWithFees(): Promise<{
  types: AdminDocumentTypeEntry[];
  supported_services: readonly string[];
}> {
  const [types, fees] = await Promise.all([
    documents.listDocumentTypes(false),
    documents.listCurrentFees(),
  ]);
  const feeByType = new Map(fees.map((f) => [f.document_type, f]));
  const annotated: AdminDocumentTypeEntry[] = types.map((t) => {
    const canonical = canonicalType(t.name);
    const fee = canonical ? feeByType.get(canonical) : undefined;
    return {
      id: t.id,
      name: t.name,
      description: t.description,
      is_active: t.is_active,
      canonical_name: canonical,
      is_supported: canonical !== null,
      is_requestable: canonical !== null && t.is_active === true,
      name_editable: false as const,
      fee_centavos: fee ? fee.amount_centavos : null,
      fee_policy_ref: fee ? fee.policy_ref : null,
    };
  });
  return { types: annotated, supported_services: DOCUMENT_CATALOG };
}

/** The requirements a resident must satisfy for a document type. */
export function getDocumentRequirements(typeName: string): string[] {
  const shared = [
    "A verified OroConnect resident account",
    "A valid government-issued ID presented at pickup",
  ];
  if (typeName === BUSINESS_CLEARANCE) {
    return [
      ...shared,
      "Business name, location and postal address",
      "Name of the owner or manager",
      "Whether the application is new or a renewal",
    ];
  }
  if (typeName === "Certificate of Indigency") {
    return [...shared, "A stated purpose for the certificate"];
  }
  return [...shared, "A stated purpose for the certification"];
}

/**
 * Validates a request against its document type: the type must exist and be
 * active, and business-clearance fields must be present for that document and
 * absent for every other.
 */
export async function validateDocumentRequest(input: {
  documentType: string;
  purpose: string;
  businessClearance?: BusinessClearanceInput | null;
}): Promise<void> {
  const type = await documents.findDocumentTypeByName(input.documentType);
  if (!type) throw validationFailed("That document type is not offered.");
  if (!type.is_active) throw validationFailed("That document type is not currently available.");

  if (type.name === BUSINESS_CLEARANCE) {
    if (!input.businessClearance) {
      throw validationFailed("Business clearance requests need the business details.", {
        business_name: ["Business details are required for a Barangay Business Clearance."],
      });
    }
  } else if (input.businessClearance) {
    throw validationFailed(`Business details do not apply to a ${type.name}.`);
  }
}

export type CreatedRequest = {
  request: DocumentRequestRow;
  business_clearance: BusinessClearanceDetailsRow | null;
  fee_centavos: number | null;
  currency: "PHP";
};

/**
 * Submits a resident's request and snapshots the fee in force.
 *
 * The request row, its first history entry, the fee snapshot and the
 * resident's notification are written in one transaction: a resident can never
 * end up with a request that has no history, or a quote that was never frozen.
 */
export async function createDocumentRequest(input: {
  actor: AuthenticatedUser;
  documentType: string;
  purpose: string;
  businessClearance?: BusinessClearanceInput | null;
}): Promise<CreatedRequest> {
  await validateDocumentRequest(input);

  return withTransaction(async (client) => {
    const residentId = await residents.findResidentIdForUser(input.actor.id, client);

    const request = await documents.insertRequest(client, {
      userId: input.actor.id,
      residentId,
      requestSource: "online",
      createdBy: input.actor.id,
      documentType: input.documentType,
      purpose: input.purpose,
    });

    let detail: BusinessClearanceDetailsRow | null = null;
    if (input.documentType === BUSINESS_CLEARANCE && input.businessClearance) {
      detail = await documents.insertBusinessClearanceDetails(client, request.id, input.businessClearance);
    }

    const fee = await createFeeSnapshot(client, request.id, input.documentType);

    await documents.appendStatusLog(client, request.id, null, "pending", input.actor.id);
    await audit.recordAudit(client, "document_request_created", input.actor.id, input.actor.id, {
      request_id: request.id,
      document_type: input.documentType,
      fee_centavos: fee,
    });
    await notifyUser(
      client,
      input.actor.id,
      "Document request received",
      `Your ${input.documentType} request has been received and is awaiting approval.`,
    );

    return { request, business_clearance: detail, fee_centavos: fee, currency: "PHP" as const };
  });
}

/**
 * Freezes the current fee against a request.
 *
 * With no published fee version the snapshot records NULL rather than assuming
 * zero: "no fee has been set" and "the fee is free" are different facts, and
 * the schema's pairing CHECK enforces the distinction.
 */
export async function createFeeSnapshot(
  client: Parameters<typeof documents.insertRequestFeeSnapshot>[0],
  requestId: number,
  documentType: string,
): Promise<number | null> {
  const feeVersion = await documents.findCurrentFeeVersion(documentType, client);
  await documents.insertRequestFeeSnapshot(
    client,
    requestId,
    feeVersion?.id ?? null,
    feeVersion?.amount_centavos ?? null,
  );
  return feeVersion?.amount_centavos ?? null;
}

/** The fee quoted on a request, from its snapshot. */
export async function calculateDocumentFee(requestId: number): Promise<{
  amount_centavos: number | null;
  currency: string;
  fee_version_id: string | null;
}> {
  const snapshot = await documents.findRequestFee(requestId);
  if (!snapshot) throw notFound("No fee snapshot exists for that request.");
  return {
    amount_centavos: snapshot.amount_centavos,
    currency: snapshot.currency,
    fee_version_id: snapshot.fee_version_id,
  };
}

/** Walk-in request recorded at the counter on a resident's behalf. */
export async function createWalkInRequest(input: {
  actor: AuthenticatedUser;
  userId: number | null;
  residentId: number | null;
  documentType: string;
  purpose: string;
  businessClearance?: BusinessClearanceInput | null;
}): Promise<CreatedRequest> {
  await validateDocumentRequest(input);

  if (input.userId === null && input.residentId === null) {
    throw validationFailed("A walk-in request must identify the resident or their account.");
  }

  return withTransaction(async (client) => {
    // Resolve whichever identifier was not supplied, so the request is linked
    // to both the account and the masterlist record where both exist.
    let residentId = input.residentId;
    let userId = input.userId;
    if (userId !== null && residentId === null) {
      residentId = await residents.findResidentIdForUser(userId, client);
    }
    if (residentId !== null && userId === null) {
      const resident = await residents.findById(residentId, client);
      if (!resident) throw notFound("That resident record does not exist.");
      userId = resident.user_id;
    }

    const request = await documents.insertRequest(client, {
      userId,
      residentId,
      requestSource: "walk_in",
      createdBy: input.actor.id,
      documentType: input.documentType,
      purpose: input.purpose,
    });

    let detail: BusinessClearanceDetailsRow | null = null;
    if (input.documentType === BUSINESS_CLEARANCE && input.businessClearance) {
      detail = await documents.insertBusinessClearanceDetails(client, request.id, input.businessClearance);
    }

    const fee = await createFeeSnapshot(client, request.id, input.documentType);

    await documents.appendStatusLog(client, request.id, null, "pending", input.actor.id);
    await audit.recordAudit(client, "document_request_created", input.actor.id, userId, {
      request_id: request.id,
      document_type: input.documentType,
      request_source: "walk_in",
    });

    return { request, business_clearance: detail, fee_centavos: fee, currency: "PHP" as const };
  });
}

/**
 * Moves a request through its lifecycle.
 *
 * `expectedStatus` is the status the administrator saw. If the row has moved
 * since, the change is refused instead of being applied to a state nobody
 * reviewed.
 */
export async function updateRequestStatus(input: {
  actor: AuthenticatedUser;
  requestId: number;
  nextStatus: DocumentStatus;
  expectedStatus: DocumentStatus;
  adminNotes?: string | null;
}): Promise<{ request: DocumentRequestRow; replayed: boolean }> {
  const { actor, requestId, nextStatus, expectedStatus } = input;

  if (nextStatus === "rejected" && !input.adminNotes?.trim()) {
    throw validationFailed("A reason is required when rejecting a request.", {
      admin_notes: ["A reason is required when rejecting a request."],
    });
  }

  return withTransaction(async (client) => {
    const row = await documents.findRequestForUpdate(client, requestId);
    if (!row) throw notFound("Document request not found.");

    if (row.status === nextStatus) return { request: row, replayed: true };
    if (row.status !== expectedStatus) {
      throw conflict("This request changed since you reviewed it. Reload before deciding.");
    }
    if (!canTransition(row.status, nextStatus)) {
      throw validationFailed(`A request cannot move from ${row.status} to ${nextStatus}.`);
    }

    // Releasing a chargeable document requires the payment to be on record.
    if (nextStatus === "released") {
      const snapshot = await documents.findRequestFee(requestId, client);
      const chargeable = (snapshot?.amount_centavos ?? 0) > 0;
      if (chargeable) {
        const receipt = await documents.findReceiptByRequest(requestId, client);
        if (!receipt) {
          throw conflict("Issue the official receipt before releasing this document.");
        }
      }
    }

    const updated = await documents.updateRequestStatus(client, requestId, nextStatus, expectedStatus, {
      adminNotes: input.adminNotes ?? null,
      approvedBy: nextStatus === "approved" ? actor.id : null,
      markProcessed: nextStatus === "in_progress" || nextStatus === "released",
    });
    if (!updated) throw conflict("This request changed while the update was being processed.");

    await documents.appendStatusLog(client, requestId, row.status, nextStatus, actor.id);
    await audit.recordAudit(client, "document_status_changed", actor.id, row.user_id, {
      request_id: requestId,
      previous_status: row.status,
      new_status: nextStatus,
    });

    if (row.user_id !== null) {
      await notifyUser(client, row.user_id, `Document request ${nextStatus.replace(/_/g, " ")}`,
        nextStatus === "rejected"
          ? `Your ${row.document_type} request was rejected. ${input.adminNotes ?? ""}`.trim()
          : nextStatus === "ready_for_pickup"
            ? `Your ${row.document_type} is ready for pickup at the barangay hall. Bring a valid government-issued ID.`
            : `Your ${row.document_type} request is now ${nextStatus.replace(/_/g, " ")}.`);
    }

    return { request: updated, replayed: false };
  });
}

export async function getRequestWithDetail(requestId: number, caller: AuthenticatedUser) {
  const request = await documents.findRequest(requestId);
  if (!request) throw notFound("Document request not found.");
  // A resident may read only their own request.
  if (caller.role !== "admin" && request.user_id !== caller.id) {
    throw forbidden("You can only view your own document requests.");
  }

  const [detail, fee, receipt, history] = await Promise.all([
    documents.findBusinessClearanceDetails(requestId),
    documents.findRequestFee(requestId),
    documents.findReceiptByRequest(requestId),
    documents.listStatusLog(requestId),
  ]);

  return {
    request,
    business_clearance: detail,
    fee: fee ? { amount_centavos: fee.amount_centavos, currency: fee.currency } : null,
    receipt: receipt ? { receipt_number: receipt.receipt_number, created_at: receipt.created_at } : null,
    history,
  };
}

export async function getDocumentStatusHistory(requestId: number, caller: AuthenticatedUser) {
  const request = await documents.findRequest(requestId);
  if (!request) throw notFound("Document request not found.");
  if (caller.role !== "admin" && request.user_id !== caller.id) {
    throw forbidden("You can only view your own document requests.");
  }
  return documents.listStatusLog(requestId);
}

/**
 * Issues the official receipt for a request.
 *
 * Idempotent and single-issue: document_receipts.request_id is UNIQUE, so a
 * concurrent double submit produces one receipt and one conflict rather than
 * two receipt numbers for the same payment.
 */
export async function issueDocumentReceipt(input: {
  actor: AuthenticatedUser;
  requestId: number;
  paymentRef: string;
  evidenceSha256: string;
}): Promise<DocumentReceiptRow> {
  return withTransaction(async (client) => {
    const request = await documents.findRequestForUpdate(client, input.requestId);
    if (!request) throw notFound("Document request not found.");

    const existing = await documents.findReceiptByRequest(input.requestId, client);
    if (existing) {
      // A retry with the same payment reference returns the original receipt;
      // a different reference is a genuine conflict.
      if (existing.payment_ref === input.paymentRef) return existing;
      throw conflict("A receipt has already been issued for this request.", {
        receipt_number: existing.receipt_number,
      });
    }

    const snapshot = await documents.findRequestFee(input.requestId, client);
    if (!snapshot || snapshot.amount_centavos === null) {
      throw conflict("This request has no fee snapshot, so a receipt cannot be issued.");
    }
    if (snapshot.amount_centavos === 0) {
      throw validationFailed("This document carries no fee, so no receipt is issued.");
    }
    if (request.status === "pending" || request.status === "rejected") {
      throw conflict("Approve the request before issuing its receipt.");
    }

    const year = new Date().getUTCFullYear();
    const receiptNumber = await documents.nextReceiptNumber(client, year);
    const id = randomPublicId();

    const receipt = await documents.insertReceipt(client, {
      id,
      receiptNumber,
      requestId: input.requestId,
      ownerUserId: request.user_id,
      residentId: request.resident_id,
      amountCentavos: snapshot.amount_centavos,
      paymentRef: input.paymentRef,
      evidenceSha256: input.evidenceSha256,
      actorId: input.actor.id,
      operationKey: sha256Hex(`receipt:${input.requestId}:${input.paymentRef}`),
      payloadSha256: sha256Hex(
        JSON.stringify([input.requestId, snapshot.amount_centavos, input.paymentRef, input.evidenceSha256]),
      ),
    });

    await documents.recordFinanceAudit(client, {
      id: randomPublicId(),
      actorId: input.actor.id,
      requestId: input.requestId,
      eventType: "receipt_issued",
      metadata: { receipt_number: receiptNumber, amount_centavos: snapshot.amount_centavos },
    });
    await audit.recordAudit(client, "document_receipt_issued", input.actor.id, request.user_id, {
      request_id: input.requestId,
      receipt_number: receiptNumber,
    });

    if (request.user_id !== null) {
      await notifyUser(client, request.user_id, "Official receipt issued",
        `Receipt ${receiptNumber} for PHP ${(snapshot.amount_centavos / 100).toFixed(2)} has been recorded for your ${request.document_type}.`);
    }

    return receipt;
  });
}

export async function getReceipt(requestId: number, caller: AuthenticatedUser) {
  const request = await documents.findRequest(requestId);
  if (!request) throw notFound("Document request not found.");
  if (caller.role !== "admin" && request.user_id !== caller.id) {
    throw forbidden("You can only view your own receipts.");
  }
  const receipt = await documents.findReceiptByRequest(requestId);
  if (!receipt) throw notFound("No receipt has been issued for that request.");
  return receipt;
}

export async function listRequestsForUser(userId: number) {
  return documents.listRequestsByUser(userId);
}

/**
 * The dashboard's document queue.
 *
 * The shape is the dashboard's, not this service's: it reads `requests`,
 * `counts` and `pagination` and renders a per-status tab badge from the
 * counts, so the queue repository returns all three together.
 */
/**
 * A filtered administrative listing, with date range and source filters the
 * dashboard's queue tabs do not offer. Served at GET /documents for reporting.
 */
export async function listAllRequests(filters: Parameters<typeof documents.listRequests>[0]) {
  return documents.listRequests(filters);
}

export async function listAdminQueue(filters: {
  status: queue.QueueFilter;
  search: string;
  page: number | null;
  perPage: number | null;
}): Promise<queue.QueueView> {
  return queue.readQueue(filters);
}

/**
 * Publishes a new fee version.
 *
 * Append-only: the previous version stays on record and every request already
 * snapshotted keeps the amount it was quoted.
 */
export async function publishFeeVersion(input: {
  actor: AuthenticatedUser;
  documentType: string;
  amountCentavos: number;
  policyRef: string;
}): Promise<{ id: string; amount_centavos: number }> {
  if (!Number.isInteger(input.amountCentavos) || input.amountCentavos < 0) {
    throw validationFailed("The fee must be a whole number of centavos, zero or more.");
  }

  return withTransaction(async (client) => {
    const type = await documents.findDocumentTypeByName(input.documentType, client);
    if (!type) throw validationFailed("That document type is not offered.");

    const current = await documents.findCurrentFeeVersion(input.documentType, client);
    if (current && current.amount_centavos === input.amountCentavos) {
      // Nothing changed; do not add a version that records no decision.
      return { id: current.id, amount_centavos: current.amount_centavos };
    }

    const id = randomPublicId();
    const version = await documents.insertFeeVersion(client, {
      id,
      documentType: input.documentType,
      amountCentavos: input.amountCentavos,
      policyRef: input.policyRef,
      actorId: input.actor.id,
      operationKey: sha256Hex(`fee:${input.documentType}:${id}`),
      payloadSha256: sha256Hex(JSON.stringify([input.documentType, input.amountCentavos, input.policyRef])),
    });

    await audit.recordAudit(client, "document_fee_published", input.actor.id, null, {
      document_type: input.documentType,
      previous_centavos: current?.amount_centavos ?? null,
      amount_centavos: input.amountCentavos,
      policy_ref: input.policyRef,
    });

    return { id: version.id, amount_centavos: version.amount_centavos };
  });
}

/** Activates or deactivates a catalogue entry. */
export async function setDocumentTypeStatus(input: {
  actor: AuthenticatedUser;
  id: number;
  isActive: boolean;
}): Promise<void> {
  await withTransaction(async (client) => {
    const type = await documents.findDocumentType(input.id);
    if (!type) throw notFound("That document type does not exist.");

    if (!input.isActive) {
      const open = await documents.countOpenRequestsOfType(client, type.name);
      if (open > 0) {
        throw conflict(`${open} request(s) for that document are still open. Complete them before deactivating it.`);
      }
    }

    await documents.updateDocumentType(client, input.id, { isActive: input.isActive });
    await audit.recordAudit(client, "document_type_status_changed", input.actor.id, null, {
      document_type_id: input.id,
      name: type.name,
      is_active: input.isActive,
    });
  });
}

/** Verifies that whoever is collecting matches the request's owner. */
export async function verifyDocumentRequester(
  requestId: number,
  presentedUserId: number,
): Promise<{ outcome: "verified" | "mismatch"; reason_code: string }> {
  const request = await documents.findRequest(requestId);
  if (!request) throw notFound("Document request not found.");

  if (request.user_id === null) {
    return { outcome: "mismatch", reason_code: "request_has_no_account" };
  }
  if (request.user_id !== presentedUserId) {
    return { outcome: "mismatch", reason_code: "account_mismatch" };
  }

  const account = await users.findById(presentedUserId);
  if (!account || account.verification_status !== "verified") {
    return { outcome: "mismatch", reason_code: "account_not_verified" };
  }
  return { outcome: "verified", reason_code: "owner_match" };
}

/**
 * Adds a document type to the catalogue.
 *
 * The name is the catalogue's identity — requests store it as text and fees
 * are published against it — so a duplicate (ignoring case) is refused by
 * uq_document_types_name rather than creating a second entry residents cannot
 * tell apart.
 */
export async function createDocumentType(input: {
  actor: AuthenticatedUser;
  name: string;
  description: string | null;
}): Promise<DocumentTypeRow> {
  const name = input.name.trim().replace(/[\p{Z}\s]+/gu, " ");
  if (name === "" || [...name].length > 150) {
    throw validationFailed("Enter a document name of at most 150 characters.", {
      name: ["Enter a document name of at most 150 characters."],
    });
  }

  return withTransaction(async (client) => {
    try {
      const row = await documents.createDocumentType(client, name, input.description);
      await audit.recordAudit(client, "document_type_created", input.actor.id, null, {
        document_type_id: row.id,
        name: row.name,
      });
      return row;
    } catch (err) {
      if (isUniqueViolation(err)) {
        throw conflict("A document type with that name already exists.");
      }
      throw err;
    }
  });
}

/**
 * Renames or re-describes a catalogue entry.
 *
 * Renaming does not rewrite requests already made under the old name: those
 * rows record what the resident actually asked for, and changing them would
 * rewrite history.
 */
export async function updateDocumentType(input: {
  actor: AuthenticatedUser;
  id: number;
  name?: string;
  description?: string | null;
}): Promise<DocumentTypeRow> {
  const name = input.name?.trim().replace(/[\p{Z}\s]+/gu, " ");
  if (name !== undefined && (name === "" || [...name].length > 150)) {
    throw validationFailed("Enter a document name of at most 150 characters.", {
      name: ["Enter a document name of at most 150 characters."],
    });
  }

  return withTransaction(async (client) => {
    const before = await documents.findDocumentType(input.id);
    if (!before) throw notFound("That document type does not exist.");

    let row: DocumentTypeRow | null;
    try {
      row = await documents.updateDocumentType(client, input.id, {
        name,
        description: input.description,
      });
    } catch (err) {
      if (isUniqueViolation(err)) {
        throw conflict("A document type with that name already exists.");
      }
      throw err;
    }
    if (!row) throw notFound("That document type does not exist.");

    await audit.recordAudit(client, "document_type_updated", input.actor.id, null, {
      document_type_id: row.id,
      before: { name: before.name, description: before.description },
      after: { name: row.name, description: row.description },
    });
    return row;
  });
}

/**
 * Resolves what the client asked for into a canonical document type name.
 *
 * The clients are not consistent about this, and all of their forms are in use:
 * the admin walk-in modal sends `document_type_id`, the resident screens send
 * `document_type` as a name, and some older callers send a numeric id in the
 * `document_type` field. The legacy resolveDocumentType accepted all three, so
 * this does too.
 *
 * On failure the error carries `allowed_document_types`, which the mobile
 * request screen renders to tell the resident what it can accept.
 */
export async function resolveDocumentTypeName(input: {
  documentType?: string | number | null;
  documentTypeId?: number | null;
}): Promise<string> {
  const active = (await documents.listDocumentTypes(true)).filter((t) => canonicalType(t.name) !== null);
  const allowed = active.map((t) => canonicalType(t.name) as string);

  const invalid = (message: string) =>
    validationFailed(message, { document_type: message }, { allowed_document_types: allowed });

  const raw = typeof input.documentType === "string" ? input.documentType.trim() : input.documentType;

  // A numeric id, in either field.
  const numeric =
    input.documentTypeId && input.documentTypeId > 0
      ? input.documentTypeId
      : typeof raw === "number"
        ? raw
        : typeof raw === "string" && /^[0-9]+$/.test(raw)
          ? Number(raw)
          : 0;

  if (numeric > 0) {
    const match = active.find((t) => t.id === numeric);
    if (!match) throw invalid("That document type is not available for new requests.");
    return canonicalType(match.name) as string;
  }

  if (typeof raw === "string" && raw !== "") {
    const canonical = canonicalType(raw);
    // The name must also be an active row, not merely one of the three services.
    if (canonical && allowed.includes(canonical)) return canonical;
    throw invalid("That document type is not available for new requests.");
  }

  throw invalid("Choose a document type.");
}
