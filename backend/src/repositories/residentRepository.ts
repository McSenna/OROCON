/**
 * Resident masterlist data access.
 *
 * Name matching uses lower() on both sides. MariaDB's utf8mb4_unicode_ci
 * collation compared names case-insensitively; PostgreSQL compares exactly, so
 * the case-insensitivity has to be explicit or the four-field match would start
 * missing records it used to find.
 */
import { pool, type Queryable } from "../database/pool.ts";
import { queryable } from "../database/transaction.ts";
import type { ResidentRow } from "../types/models.ts";

const RESIDENT_COLUMNS = `
  id, user_id, first_name, middle_name, last_name, suffix,
  birthdate::text AS birthdate, place_of_birth, gender, civil_status, nationality,
  occupation, educational_attainment, masterlist_status, resident_code,
  height, weight::text AS weight, weight_unit, record_source,
  address, house_no, purok, contact_number, face_image, verification_status, created_at`;

export async function findById(id: number, client?: Queryable): Promise<ResidentRow | null> {
  const { rows } = await queryable(client).query<ResidentRow>(
    `SELECT ${RESIDENT_COLUMNS} FROM residents WHERE id = $1`,
    [id],
  );
  return rows[0] ?? null;
}

export async function findByUserId(userId: number, client?: Queryable): Promise<ResidentRow | null> {
  const { rows } = await queryable(client).query<ResidentRow>(
    `SELECT ${RESIDENT_COLUMNS} FROM residents WHERE user_id = $1`,
    [userId],
  );
  return rows[0] ?? null;
}

/** The linked masterlist id for an account, or null when none is linked yet. */
export async function findResidentIdForUser(userId: number, client?: Queryable): Promise<number | null> {
  const { rows } = await queryable(client).query<{ id: number }>("SELECT id FROM residents WHERE user_id = $1", [
    userId,
  ]);
  return rows[0]?.id ?? null;
}

export type NameParts = {
  firstName: string | null;
  middleName: string | null;
  lastName: string | null;
  suffix: string | null;
};

/**
 * The four-field masterlist name policy: first, middle, last and suffix all
 * compared case-insensitively, with NULL and '' treated alike.
 *
 * Returns every match so the caller can tell a unique hit from an ambiguous
 * one; it never picks a winner itself.
 */
export async function findMasterlistMatches(
  client: Queryable,
  name: NameParts,
  options: { forUpdate?: boolean } = {},
): Promise<ResidentRow[]> {
  const { rows } = await client.query<ResidentRow>(
    `SELECT ${RESIDENT_COLUMNS}
       FROM residents
      WHERE lower(coalesce(first_name,  '')) = lower(coalesce($1::text, ''))
        AND lower(coalesce(middle_name, '')) = lower(coalesce($2::text, ''))
        AND lower(coalesce(last_name,   '')) = lower(coalesce($3::text, ''))
        AND lower(coalesce(suffix,      '')) = lower(coalesce($4::text, ''))
      ORDER BY id${options.forUpdate ? " FOR UPDATE" : ""}`,
    [name.firstName, name.middleName, name.lastName, name.suffix],
  );
  return rows;
}

/**
 * Claims a masterlist record for an account.
 *
 * The `user_id IS NULL` predicate is what makes this safe under concurrency:
 * two registrations racing for the same record produce one success and one
 * zero-row result, and uq_residents_user_id stops an account claiming two.
 */
export async function linkResidentToUser(
  client: Queryable,
  residentId: number,
  userId: number,
): Promise<ResidentRow | null> {
  const { rows } = await client.query<ResidentRow>(
    `UPDATE residents
        SET user_id = $2, verification_status = 'verified'
      WHERE id = $1 AND user_id IS NULL
      RETURNING ${RESIDENT_COLUMNS}`,
    [residentId, userId],
  );
  return rows[0] ?? null;
}

export type ResidentListFilters = {
  search?: string;
  masterlistStatus?: string;
  verificationStatus?: string;
  linked?: boolean;
  /** Excludes demonstration identities from operational listings. */
  excludeDemo?: boolean;
  limit: number;
  offset: number;
};

export async function listResidents(
  filters: ResidentListFilters,
): Promise<{ items: (ResidentRow & { account_email: string | null })[]; total: number }> {
  const params = [
    filters.search ? `%${filters.search}%` : null,
    filters.masterlistStatus ?? null,
    filters.verificationStatus ?? null,
    filters.linked === undefined ? null : filters.linked,
    filters.excludeDemo ?? false,
  ];
  const where = `
    WHERE ($1::text IS NULL OR r.first_name ILIKE $1 OR r.last_name ILIKE $1
           OR r.middle_name ILIKE $1 OR r.resident_code ILIKE $1
           OR concat_ws(' ', r.first_name, r.middle_name, r.last_name) ILIKE $1)
      AND ($2::text IS NULL OR r.masterlist_status = $2)
      AND ($3::text IS NULL OR r.verification_status = $3)
      AND ($4::boolean IS NULL OR (r.user_id IS NOT NULL) = $4)
      AND (NOT $5::boolean OR NOT EXISTS (
            SELECT 1 FROM synthetic_demo_accounts d WHERE d.resident_id = r.id))`;

  const totalResult = await pool.query<{ total: string }>(
    `SELECT count(*)::text AS total FROM residents r ${where}`,
    params,
  );
  const { rows } = await pool.query<ResidentRow & { account_email: string | null }>(
    `SELECT r.id, r.user_id, r.first_name, r.middle_name, r.last_name, r.suffix,
            r.birthdate::text AS birthdate, r.place_of_birth, r.gender, r.civil_status,
            r.nationality, r.occupation, r.educational_attainment, r.masterlist_status,
            r.resident_code, r.height, r.weight::text AS weight, r.weight_unit,
            r.record_source, r.address, r.house_no, r.purok, r.contact_number,
            r.face_image, r.verification_status, r.created_at,
            u.email AS account_email
       FROM residents r
       LEFT JOIN users u ON u.id = r.user_id
       ${where}
      ORDER BY lower(coalesce(r.last_name,'')), lower(coalesce(r.first_name,'')), r.id
      LIMIT $6 OFFSET $7`,
    [...params, filters.limit, filters.offset],
  );
  return { items: rows, total: Number(totalResult.rows[0].total) };
}

/** Columns an administrator may create or edit on a masterlist record. */
export type ResidentWritableFields = {
  first_name?: string | null;
  middle_name?: string | null;
  last_name?: string | null;
  suffix?: string | null;
  birthdate?: string | null;
  place_of_birth?: string | null;
  gender?: string | null;
  civil_status?: string | null;
  nationality?: string | null;
  occupation?: string | null;
  educational_attainment?: string | null;
  resident_code?: string | null;
  height?: string | null;
  weight?: number | null;
  weight_unit?: string | null;
  address?: string | null;
  house_no?: string | null;
  purok?: string | null;
  contact_number?: string | null;
};

const WRITABLE_COLUMNS: (keyof ResidentWritableFields)[] = [
  "first_name", "middle_name", "last_name", "suffix", "birthdate", "place_of_birth",
  "gender", "civil_status", "nationality", "occupation", "educational_attainment",
  "resident_code", "height", "weight", "weight_unit", "address", "house_no",
  "purok", "contact_number",
];

export async function createResident(
  client: Queryable,
  fields: ResidentWritableFields,
  recordSource = "admin_entry",
): Promise<ResidentRow> {
  const columns = WRITABLE_COLUMNS.filter((c) => fields[c] !== undefined);
  const values = columns.map((c) => fields[c] ?? null);
  // Column names come from the fixed WRITABLE_COLUMNS list, never from input,
  // so this interpolation cannot carry caller-supplied SQL.
  const placeholders = columns.map((_, i) => `$${i + 1}`);

  const { rows } = await client.query<ResidentRow>(
    `INSERT INTO residents (${columns.join(", ")}${columns.length ? ", " : ""}record_source, masterlist_status)
     VALUES (${placeholders.join(", ")}${placeholders.length ? ", " : ""}$${columns.length + 1}, 'active')
     RETURNING ${RESIDENT_COLUMNS}`,
    [...values, recordSource],
  );
  return rows[0];
}

/**
 * Applies an administrator's edits. Only fields present in `fields` change;
 * everything omitted keeps its authoritative value.
 */
export async function updateResident(
  client: Queryable,
  residentId: number,
  fields: ResidentWritableFields,
): Promise<ResidentRow | null> {
  const columns = WRITABLE_COLUMNS.filter((c) => fields[c] !== undefined);
  if (columns.length === 0) return findById(residentId, client);

  const assignments = columns.map((c, i) => `${c} = $${i + 2}`);
  const { rows } = await client.query<ResidentRow>(
    `UPDATE residents SET ${assignments.join(", ")} WHERE id = $1 RETURNING ${RESIDENT_COLUMNS}`,
    [residentId, ...columns.map((c) => fields[c] ?? null)],
  );
  return rows[0] ?? null;
}

export async function setMasterlistStatus(
  client: Queryable,
  residentId: number,
  status: string,
): Promise<ResidentRow | null> {
  const { rows } = await client.query<ResidentRow>(
    `UPDATE residents SET masterlist_status = $2 WHERE id = $1 RETURNING ${RESIDENT_COLUMNS}`,
    [residentId, status],
  );
  return rows[0] ?? null;
}

export async function findByIdForUpdate(client: Queryable, id: number): Promise<ResidentRow | null> {
  const { rows } = await client.query<ResidentRow>(
    `SELECT ${RESIDENT_COLUMNS} FROM residents WHERE id = $1 FOR UPDATE`,
    [id],
  );
  return rows[0] ?? null;
}

// -- Field history ------------------------------------------------------------

export type FieldHistoryRow = {
  id: string;
  resident_id: number;
  user_id: number | null;
  verification_log_id: number | null;
  field_name: string;
  previous_value: string | null;
  proposed_value: string | null;
  applied: boolean;
  status: string;
  source: string;
  approval_method: string;
  decided_at: Date | null;
  decision_reason: string | null;
  created_at: Date;
};

/** Records a proposed or applied change to an official record. */
export async function recordFieldHistory(
  client: Queryable,
  input: {
    residentId: number;
    userId: number | null;
    verificationLogId: number | null;
    fieldName: string;
    previousValue: string | null;
    proposedValue: string | null;
    applied: boolean;
    status: string;
    source?: string;
    approvalMethod?: string;
    adminId?: number | null;
    decisionReason?: string | null;
  },
): Promise<void> {
  await client.query(
    `INSERT INTO resident_field_history
       (resident_id, user_id, verification_log_id, field_name, previous_value, proposed_value,
        applied, status, source, approval_method, admin_id, decided_by, decided_at, decision_reason)
     VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $11,
             CASE WHEN $8 = 'pending' THEN NULL ELSE now() END, $12)
     ON CONFLICT (resident_id, verification_log_id, field_name) DO UPDATE
        SET proposed_value  = EXCLUDED.proposed_value,
            applied         = EXCLUDED.applied,
            status          = EXCLUDED.status,
            decided_at      = EXCLUDED.decided_at,
            decision_reason = EXCLUDED.decision_reason`,
    [
      input.residentId,
      input.userId,
      input.verificationLogId,
      input.fieldName,
      input.previousValue,
      input.proposedValue,
      input.applied,
      input.status,
      input.source ?? "registration_snapshot",
      input.approvalMethod ?? "manual",
      input.adminId ?? null,
      input.decisionReason ?? null,
    ],
  );
}

export async function listFieldHistory(residentId: number, limit = 200): Promise<FieldHistoryRow[]> {
  const { rows } = await pool.query<FieldHistoryRow>(
    `SELECT id::text AS id, resident_id, user_id, verification_log_id, field_name,
            previous_value, proposed_value, applied, status, source, approval_method,
            decided_at, decision_reason, created_at
       FROM resident_field_history
      WHERE resident_id = $1
      ORDER BY created_at DESC, id DESC
      LIMIT $2`,
    [residentId, limit],
  );
  return rows;
}

/** Enrichment proposals still awaiting an administrator's decision. */
export async function listPendingEnrichment(limit = 200): Promise<(FieldHistoryRow & { resident_name: string })[]> {
  const { rows } = await pool.query<FieldHistoryRow & { resident_name: string }>(
    `SELECT h.id::text AS id, h.resident_id, h.user_id, h.verification_log_id, h.field_name,
            h.previous_value, h.proposed_value, h.applied, h.status, h.source,
            h.approval_method, h.decided_at, h.decision_reason, h.created_at,
            concat_ws(' ', r.first_name, r.middle_name, r.last_name) AS resident_name
       FROM resident_field_history h
       JOIN residents r ON r.id = h.resident_id
      WHERE h.status = 'pending'
      ORDER BY h.created_at DESC, h.id DESC
      LIMIT $1`,
    [limit],
  );
  return rows;
}

export async function findFieldHistoryForUpdate(
  client: Queryable,
  id: string,
): Promise<FieldHistoryRow | null> {
  const { rows } = await client.query<FieldHistoryRow>(
    `SELECT id::text AS id, resident_id, user_id, verification_log_id, field_name,
            previous_value, proposed_value, applied, status, source, approval_method,
            decided_at, decision_reason, created_at
       FROM resident_field_history WHERE id = $1::bigint FOR UPDATE`,
    [id],
  );
  return rows[0] ?? null;
}

export async function decideFieldHistory(
  client: Queryable,
  id: string,
  status: "applied" | "rejected" | "conflict" | "superseded",
  adminId: number,
  reason: string | null,
): Promise<void> {
  await client.query(
    `UPDATE resident_field_history
        SET status = $2, applied = ($2 = 'applied'), admin_id = $3, decided_by = $3,
            decided_at = now(), decision_reason = $4
      WHERE id = $1::bigint`,
    [id, status, adminId, reason],
  );
}
