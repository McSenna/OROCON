/**
 * Masterlist matching for registration and administrative duplicate checks.
 *
 * This module classifies candidate records. It never links an account, never
 * changes residents.user_id, and never returns candidate details to a guest
 * client — the caller decides what, if anything, is safe to disclose.
 *
 * IMPORTANT: a masterlist match is evidence that a name appears on the
 * barangay's official list. It is not government ID authentication, biometric
 * verification, or liveness verification, and must never be presented as any
 * of those. It gates account access only.
 *
 * The rules below are a faithful port of the legacy ResidentMatchingService,
 * because registration already in production depends on their exact edges:
 *
 *   - all four name fields are compared, case-insensitively, with whitespace
 *     runs folded to a single space;
 *   - NULL and '' are equivalent for middle_name and suffix only. A blank
 *     first or last name makes a row unmatchable rather than a wildcard;
 *   - no accent folding, punctuation stripping, homoglyph mapping or fuzzy
 *     matching. "Dela Cruz" and "De la Cruz" are different people until an
 *     administrator says otherwise;
 *   - purok never establishes identity;
 *   - same first and last name but a different middle name or suffix is a
 *     CONFLICTING_IDENTITY needing review, not a new resident;
 *   - only active records sourced from the official list are eligible.
 */
import type { Queryable } from "../database/pool.ts";
import { sha256Hex } from "../utils/crypto.ts";

export const NO_MATCH = "no_match";
export const POSSIBLE_MATCH = "possible_match";
export const AMBIGUOUS_MATCH = "ambiguous_match";
export const ALREADY_LINKED = "already_linked";
export const CONFLICTING_IDENTITY = "conflicting_identity";

export type Classification =
  | typeof NO_MATCH
  | typeof POSSIBLE_MATCH
  | typeof AMBIGUOUS_MATCH
  | typeof ALREADY_LINKED
  | typeof CONFLICTING_IDENTITY;

/** Record sources that count as the barangay's official list. */
export const OFFICIAL_RECORD_SOURCES = ["admin_entry", "existing_system"] as const;

export type NameFields = {
  first_name?: string | null;
  middle_name?: string | null;
  last_name?: string | null;
  suffix?: string | null;
};

export type CandidateRecord = NameFields & {
  id: number;
  user_id: number | null;
  purok?: string | null;
  record_source: string;
  masterlist_status: string;
};

export type Candidate = {
  id: number;
  user_id: number | null;
  record_source: string;
  masterlist_status: string;
  /** True only when the stored text matches byte for byte after NULL/'' folding. */
  exact_four_field_name_match: boolean;
  /** True when the names match once case and whitespace are normalized. */
  normalized_four_field_name_match: boolean;
};

export type MatchResult = {
  classification: Classification;
  candidate_count: number;
  unlinked_candidate_count: number;
  strong_candidate_count: number;
  candidates: Candidate[];
};

const OPTIONAL_NAMES = new Set(["middle_name", "suffix"]);
const NAME_ORDER: (keyof NameFields)[] = ["last_name", "first_name", "middle_name", "suffix"];

/**
 * The four names in comparison order, with NULL/'' equivalence applied to the
 * two optional fields only.
 *
 * Returns null when the row cannot take part in matching at all — a missing or
 * blank first or last name. Such rows stay distinct instead of matching
 * everything, which is what keeps a half-filled legacy record from being
 * claimed by the next registrant.
 */
export function exactNames(row: NameFields): string[] | null {
  const names: string[] = [];
  for (const field of NAME_ORDER) {
    let value = row[field] ?? null;
    const optional = OPTIONAL_NAMES.has(field);
    if (optional && value === null) value = "";
    if (typeof value !== "string") return null;
    if (!optional && value.trim() === "") return null;
    names.push(value);
  }
  return names;
}

/** Comparison keys: case and whitespace folded, nothing else. */
export function comparisonNames(row: NameFields): string[] | null {
  const names = exactNames(row);
  if (names === null) return null;
  // \p{Z} covers the Unicode separator category, so a non-breaking space in a
  // pasted name folds the same way an ordinary space does.
  const folded = names.map((value) => value.replace(/[\p{Z}\s]+/gu, " ").trim().toLowerCase());
  if (folded[0] === "" || folded[1] === "") return null;
  return folded;
}

function isEligibleOfficialRecord(record: CandidateRecord): boolean {
  const status = (record.masterlist_status ?? "").trim().toLowerCase();
  const source = (record.record_source ?? "").trim().toLowerCase();
  return (
    status === "active" && (OFFICIAL_RECORD_SOURCES as readonly string[]).includes(source)
  );
}

function result(
  classification: Classification,
  candidates: Candidate[],
  strongCount = 0,
  unlinkedCount?: number,
): MatchResult {
  return {
    classification,
    candidate_count: candidates.length,
    unlinked_candidate_count:
      unlinkedCount ?? candidates.filter((c) => c.user_id === null).length,
    strong_candidate_count: strongCount,
    candidates,
  };
}

/**
 * Pure classification, shared by the database wrappers and by the tests.
 *
 * Candidate details stay with the caller; this function discloses nothing.
 */
export function classifyCandidates(input: NameFields, residents: CandidateRecord[]): MatchResult {
  const names = comparisonNames(input);
  if (names === null) return result(NO_MATCH, []);

  const inputExact = exactNames(input);
  const exactMatches: Candidate[] = [];
  const conflictingNames: Candidate[] = [];

  for (const resident of residents) {
    if (!isEligibleOfficialRecord(resident)) continue;

    const candidateNames = comparisonNames(resident);
    if (candidateNames === null) continue;

    const residentExact = exactNames(resident);
    const candidate: Candidate = {
      id: resident.id,
      user_id: resident.user_id,
      record_source: resident.record_source,
      masterlist_status: resident.masterlist_status,
      // The isolated auto-approval gate stays strict: a proposal that differs
      // only in formatting still goes to manual review.
      exact_four_field_name_match:
        residentExact !== null &&
        inputExact !== null &&
        residentExact.length === inputExact.length &&
        residentExact.every((v, i) => v === inputExact[i]),
      normalized_four_field_name_match: candidateNames.every((v, i) => v === names[i]),
    };

    if (candidate.normalized_four_field_name_match) {
      exactMatches.push(candidate);
    } else if (candidateNames[0] === names[0] && candidateNames[1] === names[1]) {
      // Same last and first name, different middle name or suffix.
      conflictingNames.push(candidate);
    }
  }

  if (exactMatches.length === 0) {
    return conflictingNames.length > 0
      ? result(CONFLICTING_IDENTITY, conflictingNames)
      : result(NO_MATCH, []);
  }

  if (exactMatches.length > 1) {
    // Two official records share this exact name. Picking one would be a
    // guess about which person is registering, so neither is offered.
    return result(AMBIGUOUS_MATCH, exactMatches, exactMatches.length);
  }

  const only = exactMatches[0];
  if (only.user_id !== null) return result(ALREADY_LINKED, exactMatches, 1, 0);

  return result(POSSIBLE_MATCH, exactMatches, 1, 1);
}

const CANDIDATE_COLUMNS = `id, user_id, first_name, middle_name, last_name, suffix,
                           purok, record_source, masterlist_status`;

/**
 * Read-only classification, for administrative screens and duplicate warnings.
 *
 * Narrowed in SQL to eligible rows, because nothing downstream will commit on
 * the result.
 */
export async function classify(client: Queryable, input: NameFields): Promise<MatchResult> {
  const { rows } = await client.query<CandidateRecord>(
    `SELECT ${CANDIDATE_COLUMNS}
       FROM residents
      WHERE first_name IS NOT NULL AND last_name IS NOT NULL
        AND masterlist_status = 'active'
        AND record_source = ANY($1::text[])
      ORDER BY id`,
    [OFFICIAL_RECORD_SOURCES],
  );
  return classifyCandidates(input, rows);
}

/**
 * Classification for a registration that is about to link an account.
 *
 * Locks a current view that includes inactive official records, so a different
 * namesake cannot be reactivated between classification and commit. Eligibility
 * is then applied in memory over the locked rows: filtering it in SQL would
 * leave the inactive namesake unlocked and free to change underneath us.
 *
 * Must run inside a transaction; FOR UPDATE outside one locks nothing.
 */
export async function classifyForRegistration(
  client: Queryable,
  input: NameFields,
): Promise<MatchResult> {
  const { rows } = await client.query<CandidateRecord>(
    `SELECT ${CANDIDATE_COLUMNS}
       FROM residents
      WHERE first_name IS NOT NULL AND last_name IS NOT NULL
        AND record_source = ANY($1::text[])
      ORDER BY id
        FOR UPDATE`,
    [OFFICIAL_RECORD_SOURCES],
  );
  return classifyCandidates(input, rows);
}

/**
 * The advisory lock name that serializes work on one exact four-field name.
 *
 * Registration and administrative creation take the same name, so a namesake
 * cannot be inserted while a registration is deciding whether its name is
 * unique. A row whose names are unusable for matching gets a lock keyed on its
 * raw values, which is still a stable string and still mutually exclusive.
 */
export function nameLockName(row: NameFields): string {
  const key =
    comparisonNames(row) ??
    [row.last_name ?? "", row.first_name ?? "", row.middle_name ?? "", row.suffix ?? ""];
  return `resident_name:${sha256Hex(JSON.stringify(key)).slice(0, 44)}`;
}

/** Display name built from the four fields, with blanks dropped. */
export function displayName(row: NameFields): string {
  return [row.first_name, row.middle_name, row.last_name, row.suffix]
    .map((v) => (typeof v === "string" ? v.trim() : ""))
    .filter((v) => v !== "")
    .join(" ");
}
