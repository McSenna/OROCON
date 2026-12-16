/**
 * Masterlist administration: the barangay's official record of residents.
 *
 * These records are the basis for document issuance and account approval, so
 * the rules recovered from the legacy services are kept exactly:
 *
 *   - identity fields (the four names) are NOT editable through a profile
 *     edit. Correcting a name is an identity change, handled through review;
 *   - address can be changed but never cleared;
 *   - every applied change writes a resident_field_history row, so an official
 *     record always says who changed what, when and why;
 *   - an edit requires a current `update_token`. A stale token is refused
 *     rather than silently overwriting someone else's change;
 *   - creating a namesake requires an explicit confirmation and a reason.
 */
import { withTransaction, lockByName, type TxClient } from "../database/transaction.ts";
import { pool, type Queryable } from "../database/pool.ts";
import { badRequest, conflict, forbidden, notFound, validationFailed } from "../errors/AppError.ts";
import * as audit from "../repositories/auditRepository.ts";
import * as residents from "../repositories/residentRepository.ts";
import type { ResidentWritableFields } from "../repositories/residentRepository.ts";
import * as matching from "./residentMatchingService.ts";
import { sha256Hex } from "../utils/crypto.ts";
import type { AuthenticatedUser, ResidentRow } from "../types/models.ts";

/** Statuses an administrator may set on a masterlist record. */
export const MASTERLIST_STATUSES = ["active", "inactive", "moved_out", "deceased"] as const;
export type MasterlistStatus = (typeof MASTERLIST_STATUSES)[number];

/** Explanations accepted when deliberately adding a namesake. */
export const DUPLICATE_REASONS = [
  "different_person_same_name",
  "distinct_resident_records_reviewed",
] as const;

/**
 * Fields a profile edit may touch, with their maximum length in characters.
 * `weight` is numeric and checked by range instead.
 *
 * The four names and purok are absent on purpose: they are identity and are
 * not editable here. masterlist_status has its own workflow.
 */
const EDITABLE: Record<string, number> = {
  birthdate: 10,
  place_of_birth: 150,
  gender: 20,
  civil_status: 30,
  nationality: 50,
  occupation: 100,
  house_no: 50,
  address: 2000,
  contact_number: 50,
  height: 20,
  weight: 0,
  weight_unit: 10,
  educational_attainment: 100,
  resident_code: 50,
};

/** Name fields accepted only when adding a record, with their limits. */
const NAME_LIMITS: Record<string, number> = {
  first_name: 100,
  middle_name: 100,
  last_name: 100,
  suffix: 20,
  purok: 100,
};

const REQUIRED_ON_CREATE = ["first_name", "last_name", "address", "purok"] as const;

// C0/C1 control characters, which have no place in a stored name or address
// and are a common smuggling vector in text that later reaches a PDF.
const CONTROL_CHARS = /[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/;

type FieldErrors = Record<string, string>;

function normalizeText(raw: string): string {
  return raw.trim().replace(/[\p{Z}\s]+/gu, " ").trim();
}

function todayInManila(): string {
  return new Intl.DateTimeFormat("en-CA", {
    timeZone: "Asia/Manila",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date());
}

/**
 * Validates only the fields actually present.
 *
 * An omitted field keeps its stored value; an explicit null or '' clears an
 * optional field. Address is the exception — it may be corrected but not
 * emptied, because documents are issued against it.
 */
export function validateProfileFields(
  payload: Record<string, unknown>,
): [ResidentWritableFields, FieldErrors] {
  const values: Record<string, string | number | null> = {};
  const errors: FieldErrors = {};

  for (const [field, raw] of Object.entries(payload)) {
    if (field === "id" || field === "update_token") continue;
    if (!(field in EDITABLE)) {
      errors[field] = "This field cannot be changed through a profile edit.";
      continue;
    }

    if (raw === null || raw === "") {
      values[field] = null;
      if (field === "address") errors[field] = "Address cannot be cleared.";
      continue;
    }

    if (field === "weight") {
      const weight = typeof raw === "number" ? raw : typeof raw === "string" ? Number(raw) : NaN;
      if (!Number.isFinite(weight) || weight < 0 || weight > 9999.99) {
        errors[field] = "Enter a weight between 0 and 9999.99.";
      } else {
        values[field] = Math.round(weight * 100) / 100;
      }
      continue;
    }

    if (typeof raw !== "string") {
      errors[field] = "Enter a valid text value.";
      continue;
    }

    const value = normalizeText(raw);
    // Count by code point, so a name written in a script outside the BMP is
    // not rejected for a length it does not have.
    if ([...value].length > EDITABLE[field] || CONTROL_CHARS.test(value)) {
      errors[field] = "Enter a valid value within the field length limit.";
      continue;
    }

    if (field === "birthdate") {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(value) || value > todayInManila()) {
        errors[field] = "Use a valid birthdate in YYYY-MM-DD format, no later than today.";
        continue;
      }
      const parsed = new Date(`${value}T00:00:00Z`);
      if (Number.isNaN(parsed.getTime()) || parsed.toISOString().slice(0, 10) !== value) {
        errors[field] = "Use a valid birthdate in YYYY-MM-DD format, no later than today.";
        continue;
      }
    }

    values[field] = value === "" ? null : value;
    if (field === "address" && values[field] === null) errors[field] = "Address cannot be cleared.";
  }

  if (Object.keys(values).length === 0 && Object.keys(errors).length === 0) {
    errors._form = "Supply at least one editable field.";
  }
  return [values as ResidentWritableFields, errors];
}

/**
 * Opaque optimistic-concurrency token over a resident row.
 *
 * The client receives it with the record and returns it with the edit. If the
 * record moved in between — another administrator, a registration link, an
 * approved enrichment — the hashes differ and the edit is refused.
 */
export function updateToken(row: ResidentRow): string {
  const snapshot: Record<string, string | null> = {};
  for (const key of Object.keys(row).sort()) {
    const value = (row as unknown as Record<string, unknown>)[key];
    snapshot[key] =
      value === null || value === undefined
        ? null
        : value instanceof Date
          ? value.toISOString()
          : String(value);
  }
  return sha256Hex(JSON.stringify(snapshot));
}

/** A resident record as the API returns it: row, display name and edit token. */
export function presentResident(
  row: ResidentRow & { account_email?: string | null; account_name?: string | null },
) {
  return {
    ...row,
    display_name: matching.displayName(row),
    update_token: updateToken(row as ResidentRow),
  };
}

// -- Reads --------------------------------------------------------------------

export async function listMasterlist(filters: {
  search?: string;
  masterlistStatus?: string;
  verificationStatus?: string;
  linked?: boolean;
  includeDemo?: boolean;
  limit: number;
  offset: number;
}) {
  const { items, total } = await residents.listResidents({
    search: filters.search,
    masterlistStatus: filters.masterlistStatus,
    verificationStatus: filters.verificationStatus,
    linked: filters.linked,
    // Demonstration identities are hidden unless explicitly requested, so the
    // operational masterlist never mixes synthetic rows with real residents.
    excludeDemo: !filters.includeDemo,
    limit: filters.limit,
    offset: filters.offset,
  });
  return { residents: items.map((r) => presentResident(r)), total };
}

export async function getResident(residentId: number) {
  const row = await residents.findById(residentId);
  if (!row) throw notFound("Resident not found.");
  const history = await residents.listFieldHistory(residentId, 50);
  return { resident: presentResident(row), history };
}

/** The signed-in resident's own masterlist record, if one is linked. */
export async function getOwnProfile(user: AuthenticatedUser) {
  const row = await residents.findByUserId(user.id);
  if (!row) {
    // Not an error: a verified account may still be awaiting a masterlist link.
    return { resident: null, display_name: null };
  }
  return { resident: presentResident(row), display_name: matching.displayName(row) };
}

// -- Writes -------------------------------------------------------------------

/**
 * Re-reads the acting administrator under a row lock.
 *
 * Authority is confirmed inside the transaction that performs the write, so a
 * suspension or credential change landing mid-request cannot be outrun by a
 * request that passed the middleware check a moment earlier.
 */
async function assertAdminAuthority(client: TxClient, actor: AuthenticatedUser): Promise<void> {
  const { rows } = await client.query<{
    role: string;
    verification_status: string;
    auth_version: string;
  }>(
    `SELECT role, verification_status, auth_version::text AS auth_version
       FROM users WHERE id = $1 FOR UPDATE`,
    [actor.id],
  );
  const row = rows[0];
  if (
    !row ||
    row.role !== "admin" ||
    row.verification_status === "suspended" ||
    row.auth_version !== actor.authVersion
  ) {
    throw forbidden("Administrator access required.");
  }
}

type MutateOptions = {
  actor: AuthenticatedUser;
  residentId: number;
  updateToken: string;
  values: ResidentWritableFields | { masterlist_status: MasterlistStatus };
  isStatusChange: boolean;
  reason: string;
};

/**
 * The single write path for a masterlist record.
 *
 * Lock order is deliberate and shared with the enrichment workflow: acting
 * administrator, then the linked account, then the resident row. Taking them
 * in one order everywhere is what keeps two administrators working on related
 * records from deadlocking.
 */
async function mutateResident(options: MutateOptions): Promise<ResidentRow> {
  if (!/^[a-f0-9]{64}$/.test(options.updateToken)) {
    throw validationFailed("Reload the resident before saving.", {
      update_token: "A current resident revision is required.",
    });
  }

  return withTransaction(async (client) => {
    await assertAdminAuthority(client, options.actor);

    // Read the linkage before locking the resident, so the account lock is
    // never acquired after it. The row token still catches any change.
    const hint = await client.query<{ user_id: number | null }>(
      `SELECT user_id FROM residents WHERE id = $1`,
      [options.residentId],
    );
    if (hint.rowCount === 0) throw notFound("Resident not found.");
    const hintedUser = hint.rows[0].user_id;
    if (hintedUser !== null && hintedUser !== options.actor.id) {
      await client.query(`SELECT id FROM users WHERE id = $1 FOR UPDATE`, [hintedUser]);
    }

    const before = await residents.findByIdForUpdate(client, options.residentId);
    if (!before) throw notFound("Resident not found.");
    if (before.user_id !== hintedUser) {
      // The linkage changed between the two reads. Acquiring a different
      // account's lock now would invert the lock order, so stop instead.
      throw conflict("Resident linkage changed. Reload before saving.");
    }
    if (updateToken(before) !== options.updateToken) {
      throw conflict("This resident changed since it was loaded. Reload it and review your changes.");
    }

    const changes: Record<string, string | number | null> = {};
    for (const [field, value] of Object.entries(options.values)) {
      const old = (before as unknown as Record<string, unknown>)[field] ?? null;
      const next = value ?? null;
      const same =
        old === null || next === null
          ? old === next
          : field === "weight"
            ? Number(old) === Number(next)
            : String(old) === String(next);
      if (!same) changes[field] = next as string | number | null;
    }

    if (Object.keys(changes).length === 0) {
      // Nothing to write. Reporting success without a change is honest here:
      // the record already says what the administrator asked it to say.
      return before;
    }

    const updated = options.isStatusChange
      ? await residents.setMasterlistStatus(
          client,
          options.residentId,
          changes.masterlist_status as string,
        )
      : await residents.updateResident(client, options.residentId, changes as ResidentWritableFields);
    if (!updated) throw conflict("Could not update the resident. Reload and try again.");

    for (const [field, value] of Object.entries(changes)) {
      await residents.recordFieldHistory(client, {
        residentId: options.residentId,
        userId: before.user_id,
        verificationLogId: null,
        fieldName: field,
        previousValue:
          (before as unknown as Record<string, unknown>)[field] === null ||
          (before as unknown as Record<string, unknown>)[field] === undefined
            ? null
            : String((before as unknown as Record<string, unknown>)[field]),
        proposedValue: value === null ? null : String(value),
        applied: true,
        status: "applied",
        source: options.isStatusChange ? "admin_status_change" : "admin_profile_update",
        approvalMethod: "manual",
        adminId: options.actor.id,
        decisionReason: options.reason,
      });
    }

    await audit.recordAudit(
      client,
      options.isStatusChange ? "resident_masterlist_status_changed" : "resident_profile_updated",
      options.actor.id,
      before.user_id,
      { resident_id: options.residentId, fields: Object.keys(changes), reason: options.reason },
    );

    return updated;
  });
}

export async function updateResidentProfile(input: {
  actor: AuthenticatedUser;
  residentId: number;
  updateToken: string;
  payload: Record<string, unknown>;
}): Promise<ResidentRow> {
  const [values, errors] = validateProfileFields(input.payload);
  if (Object.keys(errors).length > 0) {
    throw validationFailed("Please correct the highlighted fields.", errors);
  }
  return mutateResident({
    actor: input.actor,
    residentId: input.residentId,
    updateToken: input.updateToken,
    values,
    isStatusChange: false,
    reason: "Administrative profile edit.",
  });
}

export async function changeMasterlistStatus(input: {
  actor: AuthenticatedUser;
  residentId: number;
  updateToken: string;
  status: string;
  reason: string;
}): Promise<ResidentRow> {
  const errors: FieldErrors = {};
  if (!(MASTERLIST_STATUSES as readonly string[]).includes(input.status)) {
    errors.masterlist_status = "Choose an allowed masterlist status.";
  }
  const reason = typeof input.reason === "string" ? input.reason.trim() : "";
  if (reason === "" || [...reason].length > 1000) {
    errors.reason = "Enter a status-change reason of at most 1000 characters.";
  }
  if (Object.keys(errors).length > 0) {
    throw validationFailed("Please correct the highlighted fields.", errors);
  }

  return mutateResident({
    actor: input.actor,
    residentId: input.residentId,
    updateToken: input.updateToken,
    values: { masterlist_status: input.status as MasterlistStatus },
    isStatusChange: true,
    reason,
  });
}

export type CreateResidentResult =
  | { created: true; resident: ResidentRow }
  | {
      created: false;
      duplicate_warning: true;
      candidate: { id: number; name: string; masterlist_status: string };
      candidate_count: number;
    };

/**
 * Adds a record to the masterlist. Administrative insert only: it creates no
 * account, sends no notification, and merges nothing.
 *
 * A record with an identical four-field name stops the insert and returns a
 * warning. Proceeding takes `allowDuplicate` plus a reason, which is written
 * to the audit trail — so a deliberate namesake is distinguishable from a
 * mistake forever after.
 */
export async function createResidentRecord(input: {
  actor: AuthenticatedUser;
  payload: Record<string, unknown>;
  allowDuplicate?: boolean;
  duplicateReason?: string | null;
}): Promise<CreateResidentResult> {
  const errors: FieldErrors = {};
  const values: Record<string, string | number | null> = {};

  const allowedFields = new Set([
    ...Object.keys(EDITABLE),
    ...Object.keys(NAME_LIMITS),
    "masterlist_status",
    "allow_duplicate",
    "duplicate_reason",
  ]);
  for (const field of Object.keys(input.payload)) {
    if (!allowedFields.has(field)) {
      errors[field] = "This field cannot be supplied when adding a resident.";
    }
  }

  // Profile fields reuse the edit rules, so limits cannot drift apart.
  const profilePayload: Record<string, unknown> = {};
  for (const field of Object.keys(EDITABLE)) {
    if (field in input.payload) profilePayload[field] = input.payload[field];
  }
  if (Object.keys(profilePayload).length > 0) {
    const [profileValues, profileErrors] = validateProfileFields(profilePayload);
    Object.assign(values, profileValues);
    for (const [field, message] of Object.entries(profileErrors)) {
      if (field !== "_form" && !(field in errors)) errors[field] = message;
    }
  }

  for (const [field, max] of Object.entries(NAME_LIMITS)) {
    const raw = input.payload[field];
    if (raw === null || raw === undefined || raw === "") continue;
    if (typeof raw !== "string") {
      errors[field] = "Enter a valid text value.";
      continue;
    }
    const text = normalizeText(raw);
    if ([...text].length > max || CONTROL_CHARS.test(text)) {
      errors[field] = `Enter a valid value of at most ${max} characters.`;
      continue;
    }
    values[field] = text === "" ? null : text;
  }

  for (const field of REQUIRED_ON_CREATE) {
    if (!(field in errors) && (values[field] ?? null) === null) {
      errors[field] = "This field is required when adding a resident.";
    }
  }

  const status = (input.payload.masterlist_status as string | undefined) ?? "active";
  if (!(MASTERLIST_STATUSES as readonly string[]).includes(status)) {
    errors.masterlist_status = "Choose an allowed masterlist status.";
  }

  const allowDuplicate = input.allowDuplicate === true;
  const duplicateReason = input.duplicateReason ?? null;
  if (duplicateReason !== null && !(DUPLICATE_REASONS as readonly string[]).includes(duplicateReason)) {
    errors.duplicate_reason = "Choose an allowed namesake explanation.";
  }
  if (allowDuplicate && !(DUPLICATE_REASONS as readonly string[]).includes(duplicateReason ?? "")) {
    errors.duplicate_reason = "Choose why this is a separate resident before continuing.";
  }

  if (Object.keys(errors).length > 0) {
    throw validationFailed("Please correct the highlighted fields.", errors);
  }

  const nameFields: matching.NameFields = {
    first_name: (values.first_name as string) ?? null,
    middle_name: (values.middle_name as string) ?? null,
    last_name: (values.last_name as string) ?? null,
    suffix: (values.suffix as string) ?? null,
  };

  return withTransaction(async (client) => {
    // Same lock registration takes, so a namesake cannot be inserted while a
    // registration is deciding whether that name is unique. Transaction-scoped:
    // it is released by commit or rollback and cannot leak.
    await lockByName(client, matching.nameLockName(nameFields));
    await assertAdminAuthority(client, input.actor);

    const match = await matching.classifyForRegistration(client, nameFields);
    const duplicates = match.candidates.filter((c) => c.normalized_four_field_name_match);

    if (duplicates.length > 0 && !allowDuplicate) {
      const candidateRow = await residents.findById(duplicates[0].id, client);
      return {
        created: false as const,
        duplicate_warning: true as const,
        candidate: {
          id: duplicates[0].id,
          name: candidateRow ? matching.displayName(candidateRow) : "",
          masterlist_status: duplicates[0].masterlist_status,
        },
        candidate_count: duplicates.length,
      };
    }

    const created = await residents.createResident(
      client,
      {
        ...(values as ResidentWritableFields),
        // The four names and purok are set here, not through the edit path.
        first_name: nameFields.first_name,
        middle_name: nameFields.middle_name,
        last_name: nameFields.last_name,
        suffix: nameFields.suffix,
        purok: (values.purok as string) ?? null,
      },
      "admin_entry",
    );

    if (status !== "active") {
      await residents.setMasterlistStatus(client, created.id, status);
    }

    await audit.recordAudit(client, "resident_created", input.actor.id, null, {
      resident_id: created.id,
      record_source: "admin_entry",
      duplicate_overridden: duplicates.length > 0 && allowDuplicate,
      duplicate_reason: duplicates.length > 0 ? duplicateReason : null,
      duplicate_candidate_ids: duplicates.map((c) => c.id),
    });

    const row = await residents.findById(created.id, client);
    if (!row || row.record_source !== "admin_entry" || row.user_id !== null) {
      // The row did not come back as written. Rolling back is the only honest
      // outcome: nothing should report a record that may not exist.
      throw conflict("Could not add the resident safely. Please refresh and try again.");
    }
    return { created: true as const, resident: status === "active" ? row : { ...row, masterlist_status: status } };
  });
}

// -- Enrichment proposals -----------------------------------------------------

/**
 * Field corrections proposed from registration evidence, awaiting review.
 *
 * Nothing here has been applied to an official record yet. The proposed value
 * is what a registrant's submitted document appeared to say, which is not
 * authority to change the barangay's record on its own.
 */
export async function listEnrichmentProposals(limit = 200) {
  const proposals = await residents.listPendingEnrichment(limit);
  return { proposals };
}

/**
 * Applies or rejects a proposed correction.
 *
 * Approval writes the proposed value onto the official record inside the same
 * transaction that settles the proposal, so a proposal can never read as
 * applied while the record still holds the old value.
 */
export async function decideEnrichmentProposal(input: {
  actor: AuthenticatedUser;
  proposalId: string;
  decision: "approve" | "reject";
  reason: string | null;
}): Promise<{ proposal_id: string; status: string }> {
  if (!/^[0-9]+$/.test(input.proposalId)) throw badRequest("Enter a valid proposal id.");

  return withTransaction(async (client) => {
    await assertAdminAuthority(client, input.actor);

    const proposal = await residents.findFieldHistoryForUpdate(client, input.proposalId);
    if (!proposal) throw notFound("Proposal not found.");
    if (proposal.status !== "pending") {
      throw conflict("That proposal was already decided.");
    }

    if (input.decision === "reject") {
      await residents.decideFieldHistory(client, proposal.id, "rejected", input.actor.id, input.reason);
      await audit.recordAudit(client, "enrichment_rejected", input.actor.id, proposal.user_id, {
        resident_id: proposal.resident_id,
        field: proposal.field_name,
        proposal_id: proposal.id,
        reason: input.reason,
      });
      return { proposal_id: proposal.id, status: "rejected" };
    }

    // Only fields that an administrator could edit directly may be written by
    // an approval. A proposal naming anything else is a conflict, not a change.
    if (!(proposal.field_name in EDITABLE)) {
      throw conflict("That field cannot be changed through enrichment.");
    }

    const before = await residents.findByIdForUpdate(client, proposal.resident_id);
    if (!before) throw notFound("Resident not found.");

    const current = (before as unknown as Record<string, unknown>)[proposal.field_name];
    const currentText = current === null || current === undefined ? null : String(current);
    if (currentText !== proposal.previous_value) {
      // The record moved since the proposal was raised, so the proposed value
      // may no longer be a correction. Mark it conflicting for a fresh review.
      await residents.decideFieldHistory(
        client,
        proposal.id,
        "conflict",
        input.actor.id,
        "The record changed after this correction was proposed.",
      );
      throw conflict("This record changed after the correction was proposed. Review it again.");
    }

    await residents.updateResident(client, proposal.resident_id, {
      [proposal.field_name]: proposal.proposed_value,
    } as ResidentWritableFields);
    await residents.decideFieldHistory(client, proposal.id, "applied", input.actor.id, input.reason);
    await audit.recordAudit(client, "enrichment_approved", input.actor.id, proposal.user_id, {
      resident_id: proposal.resident_id,
      field: proposal.field_name,
      proposal_id: proposal.id,
      previous_value: proposal.previous_value,
      proposed_value: proposal.proposed_value,
      reason: input.reason,
    });

    return { proposal_id: proposal.id, status: "applied" };
  });
}

// -- Export -------------------------------------------------------------------

const EXPORT_COLUMNS = [
  "id", "resident_code", "last_name", "first_name", "middle_name", "suffix",
  "birthdate", "gender", "civil_status", "nationality", "occupation",
  "educational_attainment", "house_no", "purok", "address", "contact_number",
  "masterlist_status", "verification_status", "record_source", "created_at",
] as const;

/**
 * Masterlist export for official use.
 *
 * Personal data leaves the system here, so the export excludes demonstration
 * identities, carries no account credentials or biometric evidence, and the
 * caller records who exported it.
 */
export async function exportMasterlist(
  actor: AuthenticatedUser,
  options: { includeInactive?: boolean } = {},
): Promise<{ filename: string; csv: string; rowCount: number }> {
  const { rows } = await pool.query<Record<string, unknown>>(
    `SELECT r.id, r.resident_code, r.last_name, r.first_name, r.middle_name, r.suffix,
            r.birthdate::text AS birthdate, r.gender, r.civil_status, r.nationality,
            r.occupation, r.educational_attainment, r.house_no, r.purok, r.address,
            r.contact_number, r.masterlist_status, r.verification_status,
            r.record_source, r.created_at
       FROM residents r
      WHERE ($1::boolean OR r.masterlist_status = 'active')
        AND NOT EXISTS (SELECT 1 FROM synthetic_demo_accounts d WHERE d.resident_id = r.id)
      ORDER BY lower(coalesce(r.last_name, '')), lower(coalesce(r.first_name, '')), r.id`,
    [options.includeInactive ?? false],
  );

  const csv = [
    EXPORT_COLUMNS.join(","),
    ...rows.map((row) => EXPORT_COLUMNS.map((column) => csvCell(row[column])).join(",")),
  ].join("\r\n");

  await withTransaction(async (client) => {
    await audit.recordAudit(client, "masterlist_exported", actor.id, null, {
      row_count: rows.length,
      include_inactive: options.includeInactive ?? false,
    });
  });

  return {
    filename: `masterlist-${todayInManila()}.csv`,
    csv,
    rowCount: rows.length,
  };
}

/**
 * Quotes one CSV field.
 *
 * A leading =, +, - or @ is prefixed with a single quote: spreadsheet software
 * treats those as formulas, and an address field is attacker-influenced text.
 */
function csvCell(value: unknown): string {
  if (value === null || value === undefined) return "";
  const text = value instanceof Date ? value.toISOString() : String(value);
  const guarded = /^[=+\-@\t\r]/.test(text) ? `'${text}` : text;
  return `"${guarded.replace(/"/g, '""')}"`;
}

/** Service records attached to one resident, for the administrative view. */
export async function getResidentServiceHistory(
  residentId: number,
  kind: "documents" | "appointments" | "complaints",
  client?: Queryable,
) {
  const db = client ?? pool;
  const row = await residents.findById(residentId, db);
  if (!row) throw notFound("Resident not found.");

  if (kind === "documents") {
    const { rows } = await db.query(
      `SELECT id, document_type, purpose, status, created_at, processed_at
         FROM document_requests
        WHERE resident_id = $1 OR (user_id IS NOT NULL AND user_id = $2)
        ORDER BY created_at DESC LIMIT 200`,
      [residentId, row.user_id],
    );
    return { documents: rows };
  }

  if (kind === "appointments") {
    const { rows } = await db.query(
      `SELECT id, appointment_date::text AS appointment_date, start_time::text AS start_time,
              end_time::text AS end_time, purpose, status, official_name_snapshot, created_at
         FROM appointments
        WHERE resident_id = $1 OR (user_id IS NOT NULL AND user_id = $2)
        ORDER BY appointment_date DESC, start_time DESC LIMIT 200`,
      [residentId, row.user_id],
    );
    return { appointments: rows };
  }

  const { rows } = await db.query(
    `SELECT id, category, subject, status, created_at, updated_at
       FROM complaints
      WHERE resident_id = $1 OR (user_id IS NOT NULL AND user_id = $2)
      ORDER BY created_at DESC LIMIT 200`,
    [residentId, row.user_id],
  );
  return { complaints: rows };
}
