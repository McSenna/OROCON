/**
 * Document catalogue, requests, lifecycle history, business-clearance detail,
 * fee snapshots and receipts.
 */
import { pool, type Queryable } from "../database/pool.ts";
import { queryable } from "../database/transaction.ts";
import type {
  BusinessClearanceDetailsRow,
  DocumentFeeVersionRow,
  DocumentReceiptRow,
  DocumentRequestFeeRow,
  DocumentRequestRow,
  DocumentStatusLogRow,
  DocumentTypeRow,
} from "../types/models.ts";

// -- Catalogue ------------------------------------------------------------------

export async function listDocumentTypes(activeOnly = true): Promise<DocumentTypeRow[]> {
  const { rows } = await pool.query<DocumentTypeRow>(
    `SELECT * FROM document_types WHERE ($1::boolean = false OR is_active = true) ORDER BY name`,
    [activeOnly],
  );
  return rows;
}

export async function findDocumentTypeByName(name: string, client?: Queryable): Promise<DocumentTypeRow | null> {
  const { rows } = await queryable(client).query<DocumentTypeRow>(
    "SELECT * FROM document_types WHERE lower(name) = lower($1)",
    [name],
  );
  return rows[0] ?? null;
}

export async function findDocumentType(id: number): Promise<DocumentTypeRow | null> {
  const { rows } = await pool.query<DocumentTypeRow>("SELECT * FROM document_types WHERE id = $1", [id]);
  return rows[0] ?? null;
}

export async function createDocumentType(
  client: Queryable,
  name: string,
  description: string | null,
): Promise<DocumentTypeRow> {
  const { rows } = await client.query<DocumentTypeRow>(
    "INSERT INTO document_types (name, description, is_active) VALUES ($1, $2, true) RETURNING *",
    [name, description],
  );
  return rows[0];
}

export async function updateDocumentType(
  client: Queryable,
  id: number,
  input: { name?: string; description?: string | null; isActive?: boolean },
): Promise<DocumentTypeRow | null> {
  const { rows } = await client.query<DocumentTypeRow>(
    `UPDATE document_types
        SET name = coalesce($2, name),
            description = coalesce($3, description),
            is_active = coalesce($4, is_active)
      WHERE id = $1
      RETURNING *`,
    [id, input.name ?? null, input.description ?? null, input.isActive ?? null],
  );
  return rows[0] ?? null;
}

/** Deactivating a type must not strand requests already in flight. */
export async function countOpenRequestsOfType(client: Queryable, typeName: string): Promise<number> {
  const { rows } = await client.query<{ n: string }>(
    `SELECT count(*)::text AS n FROM document_requests
      WHERE lower(document_type) = lower($1)
        AND status IN ('pending','approved','in_progress','ready_for_pickup')`,
    [typeName],
  );
  return Number(rows[0].n);
}

// -- Requests -----------------------------------------------------------------------

export async function findRequest(id: number, client?: Queryable): Promise<DocumentRequestRow | null> {
  const { rows } = await queryable(client).query<DocumentRequestRow>(
    "SELECT * FROM document_requests WHERE id = $1",
    [id],
  );
  return rows[0] ?? null;
}

export async function findRequestForUpdate(client: Queryable, id: number): Promise<DocumentRequestRow | null> {
  const { rows } = await client.query<DocumentRequestRow>(
    "SELECT * FROM document_requests WHERE id = $1 FOR UPDATE",
    [id],
  );
  return rows[0] ?? null;
}

export async function insertRequest(
  client: Queryable,
  input: {
    userId: number | null;
    residentId: number | null;
    requestSource: "online" | "walk_in";
    createdBy: number;
    documentType: string;
    purpose: string;
  },
): Promise<DocumentRequestRow> {
  const { rows } = await client.query<DocumentRequestRow>(
    `INSERT INTO document_requests
       (user_id, resident_id, request_source, created_by, document_type, purpose, status)
     VALUES ($1, $2, $3, $4, $5, $6, 'pending')
     RETURNING *`,
    [input.userId, input.residentId, input.requestSource, input.createdBy, input.documentType, input.purpose],
  );
  return rows[0];
}

/**
 * Compare-and-set status change. A zero row count means another request moved
 * the row first, which callers report as a conflict rather than overwriting.
 */
export async function updateRequestStatus(
  client: Queryable,
  id: number,
  nextStatus: string,
  expectedStatus: string,
  input: { adminNotes?: string | null; approvedBy?: number | null; markProcessed?: boolean } = {},
): Promise<DocumentRequestRow | null> {
  const { rows } = await client.query<DocumentRequestRow>(
    `UPDATE document_requests
        SET status = $2,
            admin_notes = coalesce($4, admin_notes),
            approved_by = coalesce($5, approved_by),
            processed_at = CASE WHEN $6::boolean THEN now() ELSE processed_at END
      WHERE id = $1 AND status = $3
      RETURNING *`,
    [id, nextStatus, expectedStatus, input.adminNotes ?? null, input.approvedBy ?? null, input.markProcessed ?? false],
  );
  return rows[0] ?? null;
}

export async function appendStatusLog(
  client: Queryable,
  requestId: number,
  previousStatus: string | null,
  newStatus: string,
  actorId: number | null,
): Promise<void> {
  await client.query(
    `INSERT INTO document_request_status_log
       (document_request_id, previous_status, new_status, actor_id)
     VALUES ($1, $2, $3, $4)`,
    [requestId, previousStatus, newStatus, actorId],
  );
}

export async function listStatusLog(requestId: number): Promise<DocumentStatusLogRow[]> {
  const { rows } = await pool.query<DocumentStatusLogRow>(
    `SELECT l.id::text AS id, l.document_request_id, l.previous_status, l.new_status,
            l.actor_id, l.created_at
       FROM document_request_status_log l
      WHERE l.document_request_id = $1
      ORDER BY l.created_at, l.id`,
    [requestId],
  );
  return rows;
}

export async function listRequestsByUser(userId: number, limit = 200): Promise<DocumentRequestRow[]> {
  const { rows } = await pool.query<DocumentRequestRow>(
    "SELECT * FROM document_requests WHERE user_id = $1 ORDER BY created_at DESC, id DESC LIMIT $2",
    [userId, limit],
  );
  return rows;
}

export async function listRequestsByResident(residentId: number, limit = 200): Promise<DocumentRequestRow[]> {
  const { rows } = await pool.query<DocumentRequestRow>(
    "SELECT * FROM document_requests WHERE resident_id = $1 ORDER BY created_at DESC, id DESC LIMIT $2",
    [residentId, limit],
  );
  return rows;
}

export type DocumentRequestListItem = DocumentRequestRow & {
  user_name: string | null;
  user_email: string | null;
  amount_centavos: number | null;
  receipt_number: string | null;
};

/**
 * Administrative queue. Fee and receipt are joined one-to-one, so the counts in
 * the surrounding list cannot be inflated by a fan-out join.
 */
export async function listRequests(filters: {
  status?: string;
  documentType?: string;
  source?: string;
  search?: string;
  from?: string;
  to?: string;
  limit: number;
  offset: number;
}): Promise<{ items: DocumentRequestListItem[]; total: number }> {
  const params = [
    filters.status ?? null,
    filters.documentType ?? null,
    filters.source ?? null,
    filters.search ? `%${filters.search}%` : null,
    filters.from ?? null,
    filters.to ?? null,
  ];
  const where = `WHERE ($1::text IS NULL OR d.status = $1)
                   AND ($2::text IS NULL OR d.document_type = $2)
                   AND ($3::text IS NULL OR d.request_source = $3)
                   AND ($4::text IS NULL OR u.name ILIKE $4 OR u.email ILIKE $4 OR d.purpose ILIKE $4)
                   AND ($5::timestamptz IS NULL OR d.created_at >= $5)
                   AND ($6::timestamptz IS NULL OR d.created_at <  $6)`;

  const totalResult = await pool.query<{ total: string }>(
    `SELECT count(*)::text AS total FROM document_requests d LEFT JOIN users u ON u.id = d.user_id ${where}`,
    params,
  );
  const { rows } = await pool.query<DocumentRequestListItem>(
    `SELECT d.*, u.name AS user_name, u.email AS user_email,
            f.amount_centavos, r.receipt_number
       FROM document_requests d
       LEFT JOIN users u ON u.id = d.user_id
       LEFT JOIN document_request_fees f ON f.request_id = d.id
       LEFT JOIN document_receipts r ON r.request_id = d.id
       ${where}
      ORDER BY d.created_at DESC, d.id DESC
      LIMIT $7 OFFSET $8`,
    [...params, filters.limit, filters.offset],
  );
  return { items: rows, total: Number(totalResult.rows[0].total) };
}

// -- Business clearance detail -------------------------------------------------------

export async function insertBusinessClearanceDetails(
  client: Queryable,
  requestId: number,
  input: {
    applicationType: "new" | "renewal";
    businessName: string;
    businessLocation: string;
    ownerManager: string;
    postalAddress: string;
  },
): Promise<BusinessClearanceDetailsRow> {
  const { rows } = await client.query<BusinessClearanceDetailsRow>(
    `INSERT INTO business_clearance_details
       (document_request_id, application_type, business_name, business_location, owner_manager, postal_address)
     VALUES ($1, $2, $3, $4, $5, $6)
     RETURNING id, document_request_id, application_type, business_name,
               business_location, owner_manager, postal_address`,
    [
      requestId,
      input.applicationType,
      input.businessName,
      input.businessLocation,
      input.ownerManager,
      input.postalAddress,
    ],
  );
  return rows[0];
}

export async function findBusinessClearanceDetails(
  requestId: number,
  client?: Queryable,
): Promise<BusinessClearanceDetailsRow | null> {
  const { rows } = await queryable(client).query<BusinessClearanceDetailsRow>(
    `SELECT id, document_request_id, application_type, business_name,
            business_location, owner_manager, postal_address
       FROM business_clearance_details WHERE document_request_id = $1`,
    [requestId],
  );
  return rows[0] ?? null;
}

// -- Fees -------------------------------------------------------------------------------

/**
 * The fee currently in force for a document type: the highest sequence_id, so
 * superseded versions stay on record and historical snapshots keep their value.
 */
export async function findCurrentFeeVersion(
  documentType: string,
  client?: Queryable,
): Promise<DocumentFeeVersionRow | null> {
  const { rows } = await queryable(client).query<DocumentFeeVersionRow>(
    `SELECT sequence_id::text AS sequence_id, id, document_type, amount_centavos,
            currency, policy_ref, actor_id, created_at
       FROM document_fee_versions
      WHERE document_type = $1
      ORDER BY sequence_id DESC
      LIMIT 1`,
    [documentType],
  );
  return rows[0] ?? null;
}

export async function listCurrentFees(): Promise<DocumentFeeVersionRow[]> {
  const { rows } = await pool.query<DocumentFeeVersionRow>(
    `SELECT DISTINCT ON (document_type)
            sequence_id::text AS sequence_id, id, document_type, amount_centavos,
            currency, policy_ref, actor_id, created_at
       FROM document_fee_versions
      ORDER BY document_type, sequence_id DESC`,
  );
  return rows;
}

/** Freezes the fee against a request at creation time. */
export async function insertRequestFeeSnapshot(
  client: Queryable,
  requestId: number,
  feeVersionId: string | null,
  amountCentavos: number | null,
): Promise<DocumentRequestFeeRow> {
  const { rows } = await client.query<DocumentRequestFeeRow>(
    `INSERT INTO document_request_fees (request_id, fee_version_id, amount_centavos, currency, created_at)
     VALUES ($1, $2, $3, 'PHP', now())
     RETURNING *`,
    [requestId, feeVersionId, amountCentavos],
  );
  return rows[0];
}

export async function findRequestFee(
  requestId: number,
  client?: Queryable,
): Promise<DocumentRequestFeeRow | null> {
  const { rows } = await queryable(client).query<DocumentRequestFeeRow>(
    "SELECT * FROM document_request_fees WHERE request_id = $1",
    [requestId],
  );
  return rows[0] ?? null;
}

export async function insertFeeVersion(
  client: Queryable,
  input: {
    id: string;
    documentType: string;
    amountCentavos: number;
    policyRef: string;
    actorId: number;
    operationKey: string;
    payloadSha256: string;
  },
): Promise<DocumentFeeVersionRow> {
  const { rows } = await client.query<DocumentFeeVersionRow>(
    `INSERT INTO document_fee_versions
       (id, document_type, amount_centavos, currency, policy_ref, actor_id,
        operation_key, payload_sha256, created_at)
     VALUES ($1, $2, $3, 'PHP', $4, $5, $6, $7, now())
     RETURNING sequence_id::text AS sequence_id, id, document_type, amount_centavos,
               currency, policy_ref, actor_id, created_at`,
    [
      input.id,
      input.documentType,
      input.amountCentavos,
      input.policyRef,
      input.actorId,
      input.operationKey,
      input.payloadSha256,
    ],
  );
  return rows[0];
}

// -- Receipts -------------------------------------------------------------------------------

export async function findReceiptByRequest(
  requestId: number,
  client?: Queryable,
): Promise<DocumentReceiptRow | null> {
  const { rows } = await queryable(client).query<DocumentReceiptRow>(
    "SELECT * FROM document_receipts WHERE request_id = $1",
    [requestId],
  );
  return rows[0] ?? null;
}

export async function insertReceipt(
  client: Queryable,
  input: {
    id: string;
    receiptNumber: string;
    requestId: number;
    ownerUserId: number | null;
    residentId: number | null;
    amountCentavos: number;
    paymentRef: string;
    evidenceSha256: string;
    actorId: number;
    operationKey: string;
    payloadSha256: string;
  },
): Promise<DocumentReceiptRow> {
  const { rows } = await client.query<DocumentReceiptRow>(
    `INSERT INTO document_receipts
       (id, receipt_number, request_id, owner_user_id, resident_id, amount_centavos,
        currency, payment_ref, evidence_sha256, actor_id, operation_key, payload_sha256, created_at)
     VALUES ($1, $2, $3, $4, $5, $6, 'PHP', $7, $8, $9, $10, $11, now())
     RETURNING *`,
    [
      input.id,
      input.receiptNumber,
      input.requestId,
      input.ownerUserId,
      input.residentId,
      input.amountCentavos,
      input.paymentRef,
      input.evidenceSha256,
      input.actorId,
      input.operationKey,
      input.payloadSha256,
    ],
  );
  return rows[0];
}

/** Next receipt number in the yearly series, allocated under the caller's lock. */
export async function nextReceiptNumber(client: Queryable, year: number): Promise<string> {
  const { rows } = await client.query<{ n: string }>(
    `SELECT count(*)::text AS n FROM document_receipts
      WHERE receipt_number LIKE $1`,
    [`OR-${year}-%`],
  );
  return `OR-${year}-${String(Number(rows[0].n) + 1).padStart(6, "0")}`;
}

export async function recordFinanceAudit(
  client: Queryable,
  input: { id: string; actorId: number; requestId: number; eventType: string; metadata: Record<string, unknown> },
): Promise<void> {
  await client.query(
    `INSERT INTO document_finance_audit (id, actor_id, request_id, event_type, metadata_json, created_at)
     VALUES ($1, $2, $3, $4, $5, now())`,
    [input.id, input.actorId, input.requestId, input.eventType, JSON.stringify(input.metadata)],
  );
}

export async function financialSummary(days: number): Promise<{
  receipts_issued: number;
  total_centavos: number;
  by_type: { document_type: string; receipts: number; total_centavos: number }[];
}> {
  const totals = await pool.query<{ receipts: string; total: string }>(
    `SELECT count(*)::text AS receipts, coalesce(sum(amount_centavos), 0)::text AS total
       FROM document_receipts
      WHERE created_at >= now() - make_interval(days => $1)`,
    [days],
  );
  const byType = await pool.query<{ document_type: string; receipts: string; total: string }>(
    `SELECT d.document_type,
            count(*)::text AS receipts,
            coalesce(sum(r.amount_centavos), 0)::text AS total
       FROM document_receipts r
       JOIN document_requests d ON d.id = r.request_id
      WHERE r.created_at >= now() - make_interval(days => $1)
      GROUP BY d.document_type
      ORDER BY sum(r.amount_centavos) DESC`,
    [days],
  );
  return {
    receipts_issued: Number(totals.rows[0].receipts),
    total_centavos: Number(totals.rows[0].total),
    by_type: byType.rows.map((r) => ({
      document_type: r.document_type,
      receipts: Number(r.receipts),
      total_centavos: Number(r.total),
    })),
  };
}
