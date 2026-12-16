/**
 * Verification evidence, review decisions and the resident-facing timeline.
 *
 * Rows here are evidence about a real person's identity claim. Nothing in this
 * module deletes a log, rewrites a decision, or edits a timeline entry: the
 * only writes are inserts and the single review settlement on a log.
 */
import { pool, type Queryable } from "../database/pool.ts";
import { queryable } from "../database/transaction.ts";
import type {
  FaceVerificationLogRow,
  RegistrationSubmissionRow,
  VerificationReviewLogRow,
  VerificationTimelineRow,
} from "../types/models.ts";

const LOG_COLUMNS = `id, user_id, selfie_path, government_id_type, government_id_path,
                     ocr_data_json, liveness_passed, face_detected, match_confidence,
                     verification_status, masterlist_match_status, matched_resident_id,
                     masterlist_match_reason, verification_notes, reviewed_by, reviewed_at,
                     review_notes, failure_reason, risk_level, approval_turnaround_minutes,
                     created_at`;

export async function findLog(id: number, client?: Queryable): Promise<FaceVerificationLogRow | null> {
  const { rows } = await queryable(client).query<FaceVerificationLogRow>(
    `SELECT ${LOG_COLUMNS} FROM face_verification_logs WHERE id = $1`,
    [id],
  );
  return rows[0] ?? null;
}

export async function findLogForUpdate(
  client: Queryable,
  id: number,
): Promise<FaceVerificationLogRow | null> {
  const { rows } = await client.query<FaceVerificationLogRow>(
    `SELECT ${LOG_COLUMNS} FROM face_verification_logs WHERE id = $1 FOR UPDATE`,
    [id],
  );
  return rows[0] ?? null;
}

/**
 * The submission that currently occupies the review queue for an account.
 *
 * A second submission while one is pending would give an applicant two shots
 * at review, so callers use this to refuse the duplicate.
 */
export async function findActiveSubmission(
  client: Queryable,
  userId: number,
  options: { forUpdate?: boolean } = {},
): Promise<FaceVerificationLogRow | null> {
  const { rows } = await client.query<FaceVerificationLogRow>(
    `SELECT ${LOG_COLUMNS}
       FROM face_verification_logs
      WHERE user_id = $1 AND verification_status IN ('pending', 'under_review')
      ORDER BY created_at DESC, id DESC
      LIMIT 1${options.forUpdate ? " FOR UPDATE" : ""}`,
    [userId],
  );
  return rows[0] ?? null;
}

export async function insertLog(
  client: Queryable,
  input: {
    userId: number;
    selfiePath: string | null;
    governmentIdType: string | null;
    governmentIdPath: string | null;
    ocrDataJson: string | null;
    livenessPassed: boolean;
    faceDetected: boolean;
    matchConfidence: number;
    verificationStatus: string;
    masterlistMatchStatus: string | null;
    matchedResidentId: number | null;
    masterlistMatchReason: string | null;
    verificationNotes: string | null;
    failureReason: string | null;
    riskLevel: string;
  },
): Promise<FaceVerificationLogRow> {
  const { rows } = await client.query<FaceVerificationLogRow>(
    `INSERT INTO face_verification_logs
       (user_id, selfie_path, government_id_type, government_id_path, ocr_data_json,
        liveness_passed, face_detected, match_confidence, verification_status,
        masterlist_match_status, matched_resident_id, masterlist_match_reason,
        verification_notes, failure_reason, risk_level)
     VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13, $14, $15)
     RETURNING ${LOG_COLUMNS}`,
    [
      input.userId,
      input.selfiePath,
      input.governmentIdType,
      input.governmentIdPath,
      input.ocrDataJson,
      input.livenessPassed,
      input.faceDetected,
      input.matchConfidence,
      input.verificationStatus,
      input.masterlistMatchStatus,
      input.matchedResidentId,
      input.masterlistMatchReason,
      input.verificationNotes,
      input.failureReason,
      input.riskLevel,
    ],
  );
  return rows[0];
}

/**
 * Settles a review.
 *
 * Compare-and-set on the expected status: two administrators opening the same
 * case produce one decision and one zero-row result, never two decisions.
 * `approval_turnaround_minutes` is computed in the database from the row's own
 * created_at, so the recorded duration cannot be supplied by a caller.
 */
export async function settleReview(
  client: Queryable,
  input: {
    logId: number;
    expectedStatus: string;
    newStatus: string;
    reviewedBy: number;
    reviewNotes: string | null;
    matchedResidentId?: number | null;
    masterlistMatchStatus?: string | null;
    masterlistMatchReason?: string | null;
    failureReason?: string | null;
  },
): Promise<FaceVerificationLogRow | null> {
  const { rows } = await client.query<FaceVerificationLogRow>(
    `UPDATE face_verification_logs
        SET verification_status      = $3,
            reviewed_by              = $4,
            reviewed_at              = now(),
            review_notes             = $5,
            matched_resident_id      = coalesce($6, matched_resident_id),
            masterlist_match_status  = coalesce($7, masterlist_match_status),
            masterlist_match_reason  = coalesce($8, masterlist_match_reason),
            failure_reason           = coalesce($9, failure_reason),
            approval_turnaround_minutes =
              greatest(0, (EXTRACT(EPOCH FROM (now() - created_at)) / 60)::integer)
      WHERE id = $1 AND verification_status = $2
      RETURNING ${LOG_COLUMNS}`,
    [
      input.logId,
      input.expectedStatus,
      input.newStatus,
      input.reviewedBy,
      input.reviewNotes,
      input.matchedResidentId ?? null,
      input.masterlistMatchStatus ?? null,
      input.masterlistMatchReason ?? null,
      input.failureReason ?? null,
    ],
  );
  return rows[0] ?? null;
}

/** Moves a pending case into review without deciding it. */
export async function claimForReview(
  client: Queryable,
  logId: number,
  adminId: number,
): Promise<FaceVerificationLogRow | null> {
  const { rows } = await client.query<FaceVerificationLogRow>(
    `UPDATE face_verification_logs
        SET verification_status = 'under_review', reviewed_by = $2
      WHERE id = $1 AND verification_status = 'pending'
      RETURNING ${LOG_COLUMNS}`,
    [logId, adminId],
  );
  return rows[0] ?? null;
}

export async function countRecentAttempts(
  client: Queryable,
  userId: number,
  hours: number,
): Promise<number> {
  const { rows } = await client.query<{ n: string }>(
    `SELECT count(*)::text AS n FROM face_verification_logs
      WHERE user_id = $1 AND created_at >= now() - make_interval(hours => $2)`,
    [userId, hours],
  );
  return Number(rows[0].n);
}

export async function countRecentFailures(
  client: Queryable,
  userId: number,
  hours: number,
): Promise<number> {
  const { rows } = await client.query<{ n: string }>(
    `SELECT count(*)::text AS n FROM face_verification_logs
      WHERE user_id = $1 AND verification_status = 'failed'
        AND created_at >= now() - make_interval(hours => $2)`,
    [userId, hours],
  );
  return Number(rows[0].n);
}

/**
 * What level of assurance an account has reached.
 *
 * `fullAssurance` means a person reviewed the evidence. `autoLogId` is the
 * latest name-only masterlist approval, which is account access only and is
 * never equivalent to a reviewed identity.
 */
export async function assuranceSummary(
  client: Queryable,
  userId: number,
): Promise<{ autoLogId: number | null; fullAssurance: boolean }> {
  const { rows } = await client.query<{ auto_log_id: number | null; full_assurance: boolean }>(
    `SELECT max(CASE WHEN verification_status = 'auto_approved' THEN id END) AS auto_log_id,
            bool_or(verification_status IN ('manually_approved', 'verified')) AS full_assurance
       FROM face_verification_logs
      WHERE user_id = $1`,
    [userId],
  );
  const row = rows[0];
  return { autoLogId: row?.auto_log_id ?? null, fullAssurance: row?.full_assurance === true };
}

/** The newest auto-approval log for an account, locked for a review action. */
export async function findAutoApprovalLogForUpdate(
  client: Queryable,
  userId: number,
  residentId?: number,
): Promise<number | null> {
  const { rows } = await client.query<{ id: number }>(
    `SELECT id FROM face_verification_logs
      WHERE user_id = $1
        AND verification_status = 'auto_approved'
        AND ($2::integer IS NULL OR matched_resident_id = $2)
      ORDER BY created_at DESC, id DESC
      LIMIT 1
        FOR UPDATE`,
    [userId, residentId ?? null],
  );
  return rows[0]?.id ?? null;
}

// -- Review log and timeline --------------------------------------------------

/**
 * Records a review decision. Fail-closed by design: if this insert fails the
 * surrounding transaction rolls back, so no decision is ever committed without
 * its audit row.
 */
export async function insertReviewLog(
  client: Queryable,
  input: {
    verificationLogId: number;
    adminId: number | null;
    action: string;
    previousStatus: string | null;
    newStatus: string | null;
    notes: string | null;
  },
): Promise<void> {
  await client.query(
    `INSERT INTO verification_review_logs
       (verification_log_id, admin_id, action, previous_status, new_status, notes)
     VALUES ($1, $2, $3, $4, $5, $6)`,
    [
      input.verificationLogId,
      input.adminId,
      input.action,
      input.previousStatus,
      input.newStatus,
      input.notes,
    ],
  );
}

export async function listReviewLogs(
  verificationLogId: number,
  client?: Queryable,
): Promise<VerificationReviewLogRow[]> {
  const { rows } = await queryable(client).query<VerificationReviewLogRow>(
    `SELECT id, verification_log_id, admin_id, action, previous_status, new_status, notes, created_at
       FROM verification_review_logs
      WHERE verification_log_id = $1
      ORDER BY created_at ASC, id ASC`,
    [verificationLogId],
  );
  return rows;
}

/** Adds an entry the resident can read about their own verification. */
export async function insertTimelineEvent(
  client: Queryable,
  input: {
    userId: number | null;
    verificationLogId: number | null;
    eventType: string;
    eventTitle: string;
    eventDescription: string | null;
  },
): Promise<void> {
  await client.query(
    `INSERT INTO verification_timelines
       (user_id, verification_log_id, event_type, event_title, event_description)
     VALUES ($1, $2, $3, $4, $5)`,
    [
      input.userId,
      input.verificationLogId,
      input.eventType,
      input.eventTitle,
      input.eventDescription,
    ],
  );
}

export async function listTimeline(
  userId: number,
  limit = 100,
  client?: Queryable,
): Promise<VerificationTimelineRow[]> {
  const { rows } = await queryable(client).query<VerificationTimelineRow>(
    `SELECT id, user_id, verification_log_id, event_type, event_title, event_description, created_at
       FROM verification_timelines
      WHERE user_id = $1
      ORDER BY created_at ASC, id ASC
      LIMIT $2`,
    [userId, limit],
  );
  return rows;
}

// -- Registration submissions -------------------------------------------------

export async function insertSubmission(
  client: Queryable,
  input: {
    userId: number;
    verificationLogId: number | null;
    submittedName: string;
    firstName: string | null;
    middleName: string | null;
    lastName: string | null;
    suffix: string | null;
    email: string;
    phoneNumber: string;
    birthdate: string | null;
    placeOfBirth: string | null;
    gender: string | null;
    houseNo: string | null;
    address: string | null;
    purok: string | null;
    submittedIdNumber: string | null;
  },
): Promise<RegistrationSubmissionRow> {
  const { rows } = await client.query<RegistrationSubmissionRow>(
    `INSERT INTO registration_submissions
       (user_id, verification_log_id, submitted_name, first_name, middle_name, last_name,
        suffix, email, phone_number, birthdate, place_of_birth, gender, house_no,
        address, purok, submitted_id_number)
     VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13, $14, $15, $16)
     ON CONFLICT (user_id) DO UPDATE
        SET verification_log_id = EXCLUDED.verification_log_id,
            submitted_name      = EXCLUDED.submitted_name,
            first_name          = EXCLUDED.first_name,
            middle_name         = EXCLUDED.middle_name,
            last_name           = EXCLUDED.last_name,
            suffix              = EXCLUDED.suffix,
            email               = EXCLUDED.email,
            phone_number        = EXCLUDED.phone_number,
            birthdate           = EXCLUDED.birthdate,
            place_of_birth      = EXCLUDED.place_of_birth,
            gender              = EXCLUDED.gender,
            house_no            = EXCLUDED.house_no,
            address             = EXCLUDED.address,
            purok               = EXCLUDED.purok,
            submitted_id_number = EXCLUDED.submitted_id_number
     RETURNING id, user_id, verification_log_id, submitted_name, first_name, middle_name,
               last_name, suffix, email, phone_number, birthdate::text AS birthdate,
               place_of_birth, gender, house_no, address, purok, submitted_id_number, created_at`,
    [
      input.userId,
      input.verificationLogId,
      input.submittedName,
      input.firstName,
      input.middleName,
      input.lastName,
      input.suffix,
      input.email,
      input.phoneNumber,
      input.birthdate,
      input.placeOfBirth,
      input.gender,
      input.houseNo,
      input.address,
      input.purok,
      input.submittedIdNumber,
    ],
  );
  return rows[0];
}

export async function findSubmissionByUser(
  userId: number,
  client?: Queryable,
): Promise<RegistrationSubmissionRow | null> {
  const { rows } = await queryable(client).query<RegistrationSubmissionRow>(
    `SELECT id, user_id, verification_log_id, submitted_name, first_name, middle_name,
            last_name, suffix, email, phone_number, birthdate::text AS birthdate,
            place_of_birth, gender, house_no, address, purok, submitted_id_number, created_at
       FROM registration_submissions WHERE user_id = $1`,
    [userId],
  );
  return rows[0] ?? null;
}

export async function findSubmissionByLog(
  verificationLogId: number,
  client?: Queryable,
): Promise<RegistrationSubmissionRow | null> {
  const { rows } = await queryable(client).query<RegistrationSubmissionRow>(
    `SELECT id, user_id, verification_log_id, submitted_name, first_name, middle_name,
            last_name, suffix, email, phone_number, birthdate::text AS birthdate,
            place_of_birth, gender, house_no, address, purok, submitted_id_number, created_at
       FROM registration_submissions WHERE verification_log_id = $1`,
    [verificationLogId],
  );
  return rows[0] ?? null;
}

// -- Queues and listings --------------------------------------------------------

export type QueueEntry = FaceVerificationLogRow & {
  account_name: string | null;
  account_email: string | null;
  submitted_name: string | null;
  priority_score: number;
};

/**
 * The review queue, oldest and riskiest first.
 *
 * Priority is computed in SQL from the row's own age, risk level, confidence
 * and liveness outcome, matching the legacy scoring so the queue order
 * administrators are used to does not change.
 */
export async function listReviewQueue(filters: {
  status?: string;
  riskLevel?: string;
  limit: number;
  offset: number;
}): Promise<{ items: QueueEntry[]; total: number }> {
  const params = [filters.status ?? null, filters.riskLevel ?? null];
  const where = `
    WHERE ($1::text IS NULL OR f.verification_status = $1)
      AND ($2::text IS NULL OR f.risk_level = $2)
      AND ($1::text IS NOT NULL OR f.verification_status IN ('pending', 'under_review'))`;

  const totals = await pool.query<{ total: string }>(
    `SELECT count(*)::text AS total FROM face_verification_logs f ${where}`,
    params,
  );

  const { rows } = await pool.query<QueueEntry>(
    `SELECT ${LOG_COLUMNS.split(",").map((c) => `f.${c.trim()}`).join(", ")},
            u.name  AS account_name,
            u.email AS account_email,
            s.submitted_name,
            least(100,
              CASE f.risk_level WHEN 'high_risk' THEN 40 WHEN 'medium_risk' THEN 22 ELSE 8 END
              + CASE WHEN f.match_confidence > 0 AND f.match_confidence < 80 THEN 30
                     WHEN f.match_confidence > 0 AND f.match_confidence < 90 THEN 15
                     ELSE 0 END
              + CASE WHEN f.liveness_passed THEN 0 ELSE 12 END
              + CASE WHEN coalesce(f.failure_reason, '') <> '' THEN 10 ELSE 0 END
              + least(25, floor(EXTRACT(EPOCH FROM (now() - f.created_at)) / 3600)::integer * 2)
            ) AS priority_score
       FROM face_verification_logs f
       LEFT JOIN users u ON u.id = f.user_id
       LEFT JOIN registration_submissions s ON s.verification_log_id = f.id
       ${where}
      ORDER BY priority_score DESC, f.created_at ASC, f.id ASC
      LIMIT $3 OFFSET $4`,
    [...params, filters.limit, filters.offset],
  );

  return { items: rows, total: Number(totals.rows[0].total) };
}

export async function listRecentLogs(limit = 50): Promise<QueueEntry[]> {
  const { rows } = await pool.query<QueueEntry>(
    `SELECT ${LOG_COLUMNS.split(",").map((c) => `f.${c.trim()}`).join(", ")},
            u.name AS account_name, u.email AS account_email,
            s.submitted_name, 0 AS priority_score
       FROM face_verification_logs f
       LEFT JOIN users u ON u.id = f.user_id
       LEFT JOIN registration_submissions s ON s.verification_log_id = f.id
      ORDER BY f.created_at DESC, f.id DESC
      LIMIT $1`,
    [limit],
  );
  return rows;
}

/**
 * Accounts approved by name-only masterlist matching.
 *
 * These are the accounts a dispute can reach: approved on a name match, with
 * no reviewed identity behind them.
 */
export async function listAutoApprovedAccounts(limit = 200): Promise<
  {
    user_id: number;
    name: string;
    email: string;
    verification_status: string;
    resident_id: number | null;
    verification_log_id: number;
    approved_at: Date;
  }[]
> {
  const { rows } = await pool.query<{
    user_id: number;
    name: string;
    email: string;
    verification_status: string;
    resident_id: number | null;
    verification_log_id: number;
    approved_at: Date;
  }>(
    `SELECT u.id AS user_id, u.name, u.email, u.verification_status,
            r.id AS resident_id, f.id AS verification_log_id,
            coalesce(f.reviewed_at, f.created_at) AS approved_at
       FROM face_verification_logs f
       JOIN users u ON u.id = f.user_id
       LEFT JOIN residents r ON r.user_id = u.id
      WHERE f.verification_status = 'auto_approved'
        AND NOT EXISTS (
          SELECT 1 FROM face_verification_logs g
           WHERE g.user_id = f.user_id
             AND g.verification_status IN ('manually_approved', 'verified')
        )
      ORDER BY approved_at DESC
      LIMIT $1`,
    [limit],
  );
  return rows;
}
