/**
 * Administrative audit trail and rate-limit event store.
 *
 * admin_action_audit_logs is append-only at the database level, so these
 * helpers only ever INSERT and SELECT.
 */
import { pool, type Queryable } from "../database/pool.ts";
import { queryable } from "../database/transaction.ts";
import type { AdminAuditLogRow } from "../types/models.ts";

export type AuditMetadata = Record<string, unknown>;

/**
 * Records an administrative or workflow action. Called inside the same
 * transaction as the change it describes, so an audit entry can never survive a
 * rolled-back operation, nor a change go unrecorded.
 */
export async function recordAudit(
  client: Queryable,
  actionType: string,
  actorUserId: number,
  targetUserId: number | null,
  metadata: AuditMetadata = {},
): Promise<void> {
  await client.query(
    `INSERT INTO admin_action_audit_logs (action_type, actor_user_id, target_user_id, metadata_json)
     VALUES ($1, $2, $3, $4::jsonb)`,
    [actionType, actorUserId, targetUserId, JSON.stringify(metadata)],
  );
}

/**
 * Finds a previous audit entry for an idempotent retry.
 *
 * The legacy workflow stored a request_key_hash and payload_hash in the audit
 * metadata and replayed the original result when both matched. A retry key that
 * arrives with *different* details is a client bug, so it is reported rather
 * than silently treated as a new request.
 */
export async function findReplay(
  client: Queryable,
  actionType: string,
  actorUserId: number,
  requestKeyHash: string,
): Promise<{ metadata: AuditMetadata; payloadHash: string | null } | null> {
  const { rows } = await client.query<{ metadata_json: AuditMetadata }>(
    `SELECT metadata_json
       FROM admin_action_audit_logs
      WHERE actor_user_id = $1
        AND action_type = $2
        AND metadata_json ->> 'request_key_hash' = $3
      ORDER BY id DESC
      LIMIT 1`,
    [actorUserId, actionType, requestKeyHash],
  );
  const row = rows[0];
  if (!row) return null;
  const payloadHash = row.metadata_json?.payload_hash;
  return { metadata: row.metadata_json, payloadHash: typeof payloadHash === "string" ? payloadHash : null };
}

export async function listAuditLogs(options: {
  actionType?: string;
  actorUserId?: number;
  targetUserId?: number;
  from?: string;
  to?: string;
  limit: number;
  offset: number;
}): Promise<{ items: AdminAuditLogRow[]; total: number }> {
  const params = [
    options.actionType ?? null,
    options.actorUserId ?? null,
    options.targetUserId ?? null,
    options.from ?? null,
    options.to ?? null,
  ];
  const where = `WHERE ($1::text IS NULL OR action_type = $1)
                   AND ($2::int  IS NULL OR actor_user_id = $2)
                   AND ($3::int  IS NULL OR target_user_id = $3)
                   AND ($4::timestamptz IS NULL OR created_at >= $4)
                   AND ($5::timestamptz IS NULL OR created_at <  $5)`;

  const totalResult = await pool.query<{ total: string }>(
    `SELECT count(*)::text AS total FROM admin_action_audit_logs ${where}`,
    params,
  );
  const { rows } = await pool.query<AdminAuditLogRow>(
    `SELECT id::text AS id, action_type, actor_user_id, target_user_id, metadata_json, created_at
       FROM admin_action_audit_logs ${where}
      ORDER BY created_at DESC, id DESC
      LIMIT $6 OFFSET $7`,
    [...params, options.limit, options.offset],
  );
  return { items: rows, total: Number(totalResult.rows[0].total) };
}

export async function findAuditLog(id: string): Promise<AdminAuditLogRow | null> {
  const { rows } = await pool.query<AdminAuditLogRow>(
    `SELECT id::text AS id, action_type, actor_user_id, target_user_id, metadata_json, created_at
       FROM admin_action_audit_logs WHERE id = $1::bigint`,
    [id],
  );
  return rows[0] ?? null;
}

export async function auditSummary(days: number): Promise<{ action_type: string; total: number }[]> {
  const { rows } = await pool.query<{ action_type: string; total: string }>(
    `SELECT action_type, count(*)::text AS total
       FROM admin_action_audit_logs
      WHERE created_at >= now() - make_interval(days => $1)
      GROUP BY action_type
      ORDER BY count(*) DESC`,
    [days],
  );
  return rows.map((r) => ({ action_type: r.action_type, total: Number(r.total) }));
}

// -- Rate limiting ------------------------------------------------------------

/**
 * Counts attempts in a sliding window and records the current one.
 *
 * Both statements share the caller's connection so the count and the insert are
 * part of the same transaction when one is open, which stops two concurrent
 * requests from each seeing a stale count.
 */
export async function countAndRecordAttempt(
  client: Queryable,
  scope: string,
  subjectKey: string,
  windowSeconds: number,
): Promise<number> {
  const { rows } = await client.query<{ n: string }>(
    `SELECT count(*)::text AS n
       FROM rate_limit_events
      WHERE scope = $1 AND subject_key = $2
        AND created_at >= now() - make_interval(secs => $3)`,
    [scope, subjectKey, windowSeconds],
  );
  await client.query("INSERT INTO rate_limit_events (scope, subject_key) VALUES ($1, $2)", [scope, subjectKey]);
  return Number(rows[0].n);
}

/** Counts attempts without recording a new one. */
export async function countAttempts(
  scope: string,
  subjectKey: string,
  windowSeconds: number,
  client?: Queryable,
): Promise<number> {
  const { rows } = await queryable(client).query<{ n: string }>(
    `SELECT count(*)::text AS n
       FROM rate_limit_events
      WHERE scope = $1 AND subject_key = $2
        AND created_at >= now() - make_interval(secs => $3)`,
    [scope, subjectKey, windowSeconds],
  );
  return Number(rows[0].n);
}

/** Clears a subject's attempts after a success, so one failure run does not linger. */
export async function clearAttempts(scope: string, subjectKey: string, client?: Queryable): Promise<void> {
  await queryable(client).query("DELETE FROM rate_limit_events WHERE scope = $1 AND subject_key = $2", [
    scope,
    subjectKey,
  ]);
}
