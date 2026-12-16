/**
 * Notification data access: in-app notices, delivery logs, the scheduled queue
 * and administrator alert read-state.
 */
import { pool, type Queryable } from "../database/pool.ts";
import { queryable } from "../database/transaction.ts";
import { sha256Hex } from "../utils/crypto.ts";
import type {
  AnnouncementRow,
  NotificationLogRow,
  ScheduledNotificationRow,
  UserNotificationRow,
} from "../types/models.ts";

// -- In-app notifications -----------------------------------------------------

export async function insertUserNotification(
  client: Queryable,
  userId: number,
  title: string,
  message: string,
): Promise<void> {
  await client.query("INSERT INTO user_notifications (user_id, title, message) VALUES ($1, $2, $3)", [
    userId,
    title,
    message,
  ]);
}

export async function listUserNotifications(userId: number, limit = 50): Promise<UserNotificationRow[]> {
  const { rows } = await pool.query<UserNotificationRow>(
    `SELECT id::text AS id, user_id, title, message, created_at
       FROM user_notifications
      WHERE user_id = $1
      ORDER BY created_at DESC, id DESC
      LIMIT $2`,
    [userId, limit],
  );
  return rows;
}

/**
 * Notices newer than the caller's last seen marker.
 *
 * The schema has no per-resident read-state column, and inventing one without
 * an approved migration is out of bounds, so "unread" is derived from a
 * client-supplied `since` timestamp instead.
 */
export async function countUserNotificationsSince(userId: number, since: Date | null): Promise<number> {
  const { rows } = await pool.query<{ n: string }>(
    `SELECT count(*)::text AS n FROM user_notifications
      WHERE user_id = $1 AND ($2::timestamptz IS NULL OR created_at > $2)`,
    [userId, since],
  );
  return Number(rows[0].n);
}

// -- Delivery logs ------------------------------------------------------------

export async function recordNotificationLog(
  client: Queryable,
  input: {
    userId: number | null;
    retryOfId?: number | null;
    type: "email" | "sms";
    recipient: string;
    message: string;
    status: "success" | "failed";
    providerResponse: string | null;
    payload: Record<string, unknown> | null;
    templateType: string | null;
    retryCount?: number;
  },
): Promise<NotificationLogRow> {
  const { rows } = await client.query<NotificationLogRow>(
    `INSERT INTO notification_logs
       (user_id, retry_of_id, type, recipient, message, status, provider_response,
        payload_json, template_type, retry_count)
     VALUES ($1, $2, $3, $4, $5, $6, $7, $8::jsonb, $9, $10)
     RETURNING *`,
    [
      input.userId,
      input.retryOfId ?? null,
      input.type,
      input.recipient,
      input.message,
      input.status,
      input.providerResponse,
      input.payload ? JSON.stringify(input.payload) : null,
      input.templateType,
      input.retryCount ?? 0,
    ],
  );
  return rows[0];
}

export async function listNotificationLogs(filters: {
  status?: string;
  type?: string;
  templateType?: string;
  limit: number;
  offset: number;
}): Promise<{ items: NotificationLogRow[]; total: number }> {
  const params = [filters.status ?? null, filters.type ?? null, filters.templateType ?? null];
  const where = `WHERE ($1::text IS NULL OR status = $1)
                   AND ($2::text IS NULL OR type = $2)
                   AND ($3::text IS NULL OR template_type = $3)`;

  const totalResult = await pool.query<{ total: string }>(
    `SELECT count(*)::text AS total FROM notification_logs ${where}`,
    params,
  );
  const { rows } = await pool.query<NotificationLogRow>(
    `SELECT * FROM notification_logs ${where} ORDER BY created_at DESC, id DESC LIMIT $4 OFFSET $5`,
    [...params, filters.limit, filters.offset],
  );
  return { items: rows, total: Number(totalResult.rows[0].total) };
}

export async function findNotificationLog(id: number, client?: Queryable): Promise<NotificationLogRow | null> {
  const { rows } = await queryable(client).query<NotificationLogRow>(
    "SELECT * FROM notification_logs WHERE id = $1",
    [id],
  );
  return rows[0] ?? null;
}

export async function findNotificationLogForUpdate(
  client: Queryable,
  id: number,
): Promise<NotificationLogRow | null> {
  const { rows } = await client.query<NotificationLogRow>(
    "SELECT * FROM notification_logs WHERE id = $1 FOR UPDATE",
    [id],
  );
  return rows[0] ?? null;
}

/** Stops the same failed log being retried twice concurrently. */
export async function retryAlreadyRecorded(client: Queryable, logId: number): Promise<boolean> {
  const { rows } = await client.query<{ exists: boolean }>(
    "SELECT EXISTS (SELECT 1 FROM notification_logs WHERE retry_of_id = $1) AS exists",
    [logId],
  );
  return rows[0].exists;
}

export async function notificationStatistics(days: number): Promise<{
  total: number;
  success: number;
  failed: number;
  by_template: { template_type: string | null; total: number; failed: number }[];
}> {
  const totals = await pool.query<{ total: string; success: string; failed: string }>(
    `SELECT count(*)::text AS total,
            count(*) FILTER (WHERE status = 'success')::text AS success,
            count(*) FILTER (WHERE status = 'failed')::text  AS failed
       FROM notification_logs
      WHERE created_at >= now() - make_interval(days => $1)`,
    [days],
  );
  const byTemplate = await pool.query<{ template_type: string | null; total: string; failed: string }>(
    `SELECT template_type,
            count(*)::text AS total,
            count(*) FILTER (WHERE status = 'failed')::text AS failed
       FROM notification_logs
      WHERE created_at >= now() - make_interval(days => $1)
      GROUP BY template_type
      ORDER BY count(*) DESC`,
    [days],
  );
  return {
    total: Number(totals.rows[0].total),
    success: Number(totals.rows[0].success),
    failed: Number(totals.rows[0].failed),
    by_template: byTemplate.rows.map((r) => ({
      template_type: r.template_type,
      total: Number(r.total),
      failed: Number(r.failed),
    })),
  };
}

// -- Scheduled queue ------------------------------------------------------------

export async function insertScheduledNotification(
  client: Queryable,
  input: {
    userId: number | null;
    type: "email" | "sms";
    recipient: string;
    payload: Record<string, unknown>;
    templateType: string | null;
    scheduledFor: Date;
  },
): Promise<ScheduledNotificationRow> {
  const { rows } = await client.query<ScheduledNotificationRow>(
    `INSERT INTO scheduled_notifications
       (user_id, type, recipient, payload_json, template_type, scheduled_for, status)
     VALUES ($1, $2, $3, $4::jsonb, $5, $6, 'pending')
     RETURNING *`,
    [input.userId, input.type, input.recipient, JSON.stringify(input.payload), input.templateType, input.scheduledFor],
  );
  return rows[0];
}

export async function listScheduledNotifications(filters: {
  status?: string;
  limit: number;
  offset: number;
}): Promise<{ items: ScheduledNotificationRow[]; total: number }> {
  const params = [filters.status ?? null];
  const where = `WHERE ($1::text IS NULL OR status = $1)`;
  const totalResult = await pool.query<{ total: string }>(
    `SELECT count(*)::text AS total FROM scheduled_notifications ${where}`,
    params,
  );
  const { rows } = await pool.query<ScheduledNotificationRow>(
    `SELECT * FROM scheduled_notifications ${where} ORDER BY scheduled_for DESC, id DESC LIMIT $2 OFFSET $3`,
    [...params, filters.limit, filters.offset],
  );
  return { items: rows, total: Number(totalResult.rows[0].total) };
}

/**
 * Claims one due notification for delivery.
 *
 * FOR UPDATE SKIP LOCKED lets several workers drain the queue at once without
 * two of them claiming the same row, which is what would cause a duplicate
 * send. The dispatch ledger row is created in the same transaction.
 */
export async function claimDueNotification(
  client: Queryable,
  requestedBy: number,
): Promise<ScheduledNotificationRow | null> {
  const { rows } = await client.query<ScheduledNotificationRow>(
    `SELECT s.*
       FROM scheduled_notifications s
       LEFT JOIN scheduled_email_dispatches d ON d.schedule_id = s.id
      WHERE s.status = 'pending'
        AND s.scheduled_for <= now()
        AND (d.schedule_id IS NULL OR d.state = 'pending')
      ORDER BY s.scheduled_for
      LIMIT 1
      FOR UPDATE OF s SKIP LOCKED`,
    [],
  );
  const row = rows[0];
  if (!row) return null;

  await client.query(
    `INSERT INTO scheduled_email_dispatches
       (schedule_id, requested_by, request_key, request_sha256, payload_sha256,
        due_at_utc, state, claim_token, started_at_utc, updated_at_utc)
     VALUES ($1, $2, $3, $4, $5, $6, 'dispatching', $7, now(), now())
     ON CONFLICT (schedule_id) DO UPDATE
        SET state = 'dispatching', claim_token = EXCLUDED.claim_token,
            started_at_utc = now(), updated_at_utc = now()`,
    [
      row.id,
      requestedBy,
      sha256Hex(`schedule:${row.id}`),
      sha256Hex(`request:${row.id}`),
      sha256Hex(JSON.stringify(row.payload_json)),
      row.scheduled_for,
      sha256Hex(`claim:${row.id}:${Date.now()}`),
    ],
  );
  return row;
}

/** Marks the outcome of a dispatch attempt. */
export async function settleDispatch(
  client: Queryable,
  scheduleId: number,
  state: "accepted" | "rejected" | "unknown",
  notificationStatus: "sent" | "failed",
): Promise<void> {
  await client.query(
    `UPDATE scheduled_email_dispatches
        SET state = $2, updated_at_utc = now(),
            completed_at_utc = CASE WHEN $2 = 'accepted' THEN now() ELSE completed_at_utc END
      WHERE schedule_id = $1`,
    [scheduleId, state],
  );
  await client.query("UPDATE scheduled_notifications SET status = $2 WHERE id = $1", [
    scheduleId,
    notificationStatus,
  ]);
}

// -- Announcements ---------------------------------------------------------------

export async function listActiveAnnouncements(limit = 50): Promise<AnnouncementRow[]> {
  const { rows } = await pool.query<AnnouncementRow>(
    `SELECT * FROM announcements WHERE is_active = true ORDER BY updated_at DESC, id DESC LIMIT $1`,
    [limit],
  );
  return rows;
}

export async function listAllAnnouncements(limit = 200): Promise<AnnouncementRow[]> {
  const { rows } = await pool.query<AnnouncementRow>(
    "SELECT * FROM announcements ORDER BY updated_at DESC, id DESC LIMIT $1",
    [limit],
  );
  return rows;
}

export async function findAnnouncement(id: number): Promise<AnnouncementRow | null> {
  const { rows } = await pool.query<AnnouncementRow>("SELECT * FROM announcements WHERE id = $1", [id]);
  return rows[0] ?? null;
}

export async function createAnnouncement(
  client: Queryable,
  title: string,
  message: string,
  isActive: boolean,
): Promise<AnnouncementRow> {
  const { rows } = await client.query<AnnouncementRow>(
    "INSERT INTO announcements (title, message, is_active) VALUES ($1, $2, $3) RETURNING *",
    [title, message, isActive],
  );
  return rows[0];
}

export async function updateAnnouncement(
  client: Queryable,
  id: number,
  input: { title?: string; message?: string; isActive?: boolean },
): Promise<AnnouncementRow | null> {
  const { rows } = await client.query<AnnouncementRow>(
    `UPDATE announcements
        SET title = coalesce($2, title),
            message = coalesce($3, message),
            is_active = coalesce($4, is_active)
      WHERE id = $1
      RETURNING *`,
    [id, input.title ?? null, input.message ?? null, input.isActive ?? null],
  );
  return rows[0] ?? null;
}

// -- Administrator alerts ----------------------------------------------------------

export async function markAlertRead(
  client: Queryable,
  adminId: number,
  sourceType: string,
  sourceId: number,
): Promise<void> {
  await client.query(
    `INSERT INTO admin_alert_reads (admin_id, source_type, source_id)
     VALUES ($1, $2, $3)
     ON CONFLICT (admin_id, source_type, source_id) DO UPDATE SET read_at = now()`,
    [adminId, sourceType, sourceId],
  );
}

export type AdminAlert = {
  source_type: string;
  source_id: number;
  title: string;
  detail: string;
  created_at: Date;
  read: boolean;
};

/**
 * The administrator alert feed: everything currently awaiting a decision across
 * the four queues, with this administrator's read-state applied.
 */
export async function listAdminAlerts(adminId: number, limit = 100): Promise<AdminAlert[]> {
  const { rows } = await pool.query<AdminAlert>(
    `WITH alerts AS (
       SELECT 'appointment' AS source_type, a.id AS source_id,
              'Appointment awaiting approval' AS title,
              concat_ws(' ', u.name, '-', a.appointment_date::text) AS detail,
              a.created_at
         FROM appointments a JOIN users u ON u.id = a.user_id
        WHERE a.status = 'pending'
       UNION ALL
       SELECT 'document', d.id,
              'Document request awaiting approval',
              concat_ws(' ', coalesce(u.name, 'Walk-in'), '-', d.document_type),
              d.created_at
         FROM document_requests d LEFT JOIN users u ON u.id = d.user_id
        WHERE d.status = 'pending'
       UNION ALL
       SELECT 'complaint', c.id,
              'Complaint awaiting review',
              concat_ws(' ', u.name, '-', c.category),
              c.created_at
         FROM complaints c JOIN users u ON u.id = c.user_id
        WHERE c.status IN ('received', 'pending')
       UNION ALL
       SELECT 'verification', v.id,
              'Registration awaiting verification',
              coalesce(u.name, 'Applicant'),
              v.created_at
         FROM face_verification_logs v LEFT JOIN users u ON u.id = v.user_id
        WHERE v.verification_status IN ('pending', 'under_review')
     )
     SELECT alerts.source_type, alerts.source_id, alerts.title, alerts.detail, alerts.created_at,
            (r.admin_id IS NOT NULL) AS read
       FROM alerts
       LEFT JOIN admin_alert_reads r
         ON r.admin_id = $1 AND r.source_type = alerts.source_type AND r.source_id = alerts.source_id
      ORDER BY alerts.created_at DESC
      LIMIT $2`,
    [adminId, limit],
  );
  return rows;
}
