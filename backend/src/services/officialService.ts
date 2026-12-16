/**
 * The barangay officials directory.
 *
 * Officials are named on appointments and printed on issued documents, so a
 * change here is visible to residents and appears on paper. Two guarantees:
 *
 *   - an update carries the revision the administrator reviewed. If the row
 *     moved in between, the save is refused instead of overwriting;
 *   - an official is never deleted. Deactivating keeps the name available to
 *     the appointments and documents that already reference it.
 */
import { withTransaction, isUniqueViolation, type TxClient } from "../database/transaction.ts";
import { conflict, forbidden, notFound, validationFailed } from "../errors/AppError.ts";
import * as appointments from "../repositories/appointmentRepository.ts";
import * as audit from "../repositories/auditRepository.ts";
import { sha256Hex, timingSafeEqual } from "../utils/crypto.ts";
import type { AuthenticatedUser, BarangayOfficialRow } from "../types/models.ts";

const MAX_NAME = 200;
const MAX_POSITION = 100;
const CONTROL_CHARS = /[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/;

function validateText(field: "full_name" | "position", value: unknown): string {
  const label = field === "position" ? "position" : "name";
  const limit = field === "position" ? MAX_POSITION : MAX_NAME;
  if (typeof value !== "string") {
    throw validationFailed(`Enter a valid official ${label}.`, { [field]: `Enter a valid official ${label}.` });
  }
  const text = value.trim().replace(/[\p{Z}\s]+/gu, " ");
  if (text === "" || [...text].length > limit || CONTROL_CHARS.test(text)) {
    throw validationFailed(
      `Official ${label} is required and must contain at most ${limit} characters.`,
      { [field]: `Official ${label} is required and must contain at most ${limit} characters.` },
    );
  }
  return text;
}

/** Accepts true/false and 1/0, as the existing clients send either. */
function validateFlag(field: string, value: unknown): boolean {
  if (typeof value === "boolean") return value;
  if (value === 1 || value === 0) return value === 1;
  throw validationFailed("Official active and appointment_eligible values must be booleans.", {
    [field]: "Choose yes or no.",
  });
}

/**
 * The revision an administrator reviewed.
 *
 * Covers every field a save can change plus updated_at, so any concurrent edit
 * produces a different value.
 */
export function revision(row: BarangayOfficialRow): string {
  return sha256Hex(
    JSON.stringify([
      row.id,
      row.full_name,
      row.position,
      row.is_active,
      row.appointment_eligible,
      row.updated_at instanceof Date ? row.updated_at.toISOString() : String(row.updated_at ?? ""),
    ]),
  );
}

export function withRevision(row: BarangayOfficialRow) {
  return { ...row, revision: revision(row) };
}

/**
 * Officials a resident may choose when booking.
 *
 * Deliberately narrow: a resident sees the name and position needed to pick
 * someone, and nothing about the directory's internal state.
 */
export async function listEligibleOfficials() {
  const rows = await appointments.listEligibleOfficials();
  return {
    officials: rows.map((row) => ({ id: row.id, full_name: row.full_name, position: row.position })),
  };
}

/** The full directory, with revisions, for administrators. */
export async function listOfficialsForAdmin() {
  const rows = await appointments.listAllOfficials();
  return { officials: rows.map(withRevision) };
}

/** Confirms the acting administrator inside the writing transaction. */
async function assertAdminAuthority(client: TxClient, actor: AuthenticatedUser): Promise<void> {
  const { rows } = await client.query<{ role: string; verification_status: string; auth_version: string }>(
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
    throw forbidden("Administrator authorization is no longer active.");
  }
}

export async function createOfficial(input: {
  actor: AuthenticatedUser;
  payload: Record<string, unknown>;
}) {
  const fullName = validateText("full_name", input.payload.full_name);
  const position = validateText("position", input.payload.position);
  const isActive = validateFlag("is_active", input.payload.is_active);
  const appointmentEligible = validateFlag(
    "appointment_eligible",
    input.payload.appointment_eligible,
  );

  const row = await withTransaction(async (client) => {
    await assertAdminAuthority(client, input.actor);

    let created: BarangayOfficialRow;
    try {
      created = await appointments.createOfficial(client, {
        fullName,
        position,
        appointmentEligible,
      });
    } catch (err) {
      // uq_barangay_officials_full_name is on lower(full_name), so this also
      // catches a name that differs only in capitalisation.
      if (isUniqueViolation(err)) {
        throw conflict("An official with this exact name already exists.");
      }
      throw err;
    }

    // createOfficial inserts as active; honour an explicitly inactive request.
    const settled = isActive
      ? created
      : ((await appointments.updateOfficial(client, created.id, { isActive: false })) ?? created);

    await audit.recordAudit(client, "appointment_official_created", input.actor.id, null, {
      official_id: created.id,
      is_active: isActive,
      appointment_eligible: appointmentEligible,
    });

    return settled;
  });

  return { official: withRevision(row) };
}

export async function updateOfficial(input: {
  actor: AuthenticatedUser;
  officialId: number;
  payload: Record<string, unknown>;
  expectedRevision: string;
}) {
  const fullName = validateText("full_name", input.payload.full_name);
  const position = validateText("position", input.payload.position);
  const isActive = validateFlag("is_active", input.payload.is_active);
  const appointmentEligible = validateFlag(
    "appointment_eligible",
    input.payload.appointment_eligible,
  );
  if (!/^[a-f0-9]{64}$/.test(input.expectedRevision ?? "")) {
    throw validationFailed("Reload this official and include its reviewed revision.", {
      expected_revision: "A current official revision is required.",
    });
  }

  const row = await withTransaction(async (client) => {
    await assertAdminAuthority(client, input.actor);

    const { rows } = await client.query<BarangayOfficialRow>(
      `SELECT * FROM barangay_officials WHERE id = $1 FOR UPDATE`,
      [input.officialId],
    );
    const before = rows[0];
    if (!before) throw notFound("Official not found.");
    if (!timingSafeEqual(revision(before), input.expectedRevision)) {
      throw conflict("Official changed since you reviewed it. Reload before saving.");
    }

    const unchanged =
      before.full_name === fullName &&
      before.position === position &&
      before.is_active === isActive &&
      before.appointment_eligible === appointmentEligible;
    if (unchanged) return before;

    let updated: BarangayOfficialRow | null;
    try {
      updated = await appointments.updateOfficial(client, input.officialId, {
        fullName,
        position,
        isActive,
        appointmentEligible,
      });
    } catch (err) {
      if (isUniqueViolation(err)) {
        throw conflict("An official with this exact name already exists.");
      }
      throw err;
    }
    if (!updated) throw conflict("Official changed while the update was being processed.");

    await audit.recordAudit(client, "appointment_official_updated", input.actor.id, null, {
      official_id: input.officialId,
      before: {
        full_name: before.full_name,
        position: before.position,
        is_active: before.is_active,
        appointment_eligible: before.appointment_eligible,
      },
      after: {
        full_name: fullName,
        position,
        is_active: isActive,
        appointment_eligible: appointmentEligible,
      },
    });

    return updated;
  });

  return { official: withRevision(row) };
}
