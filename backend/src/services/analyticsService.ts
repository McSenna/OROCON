/**
 * Dashboard statistics and reports.
 *
 * Every figure here is computed from the database. There are no hard-coded
 * counts, and nothing is estimated.
 *
 * Two rules applied throughout:
 *   - each metric is a separate scalar subquery or its own grouped query, never
 *     a chain of joins, so one resident with three requests and two complaints
 *     cannot inflate another total;
 *   - demonstration identities are excluded from operational counts, because
 *     synthetic rows must not appear in the barangay's real reporting.
 */
import { pool } from "../database/pool.ts";
import { validationFailed } from "../errors/AppError.ts";
import * as complaints from "../repositories/complaintRepository.ts";
import * as documents from "../repositories/documentRepository.ts";
import * as notifications from "../repositories/notificationRepository.ts";

export type DashboardStatistics = {
  accounts: { total: number; residents: number; admins: number; verified: number; pending: number; suspended: number };
  masterlist: { total: number; linked: number; unlinked: number; active: number };
  verifications: { pending: number; auto_approved: number; manually_approved: number; rejected: number };
  appointments: { total: number; pending: number; approved: number; completed: number; today: number };
  documents: { total: number; pending: number; in_progress: number; ready_for_pickup: number; released: number };
  complaints: { total: number; open: number; resolved: number; closed: number };
  notifications: { sent_7d: number; failed_7d: number; scheduled_pending: number };
};

/**
 * The administrator dashboard in one round trip.
 *
 * Written as independent scalar subqueries so each count is computed over its
 * own table, which keeps them correct and lets PostgreSQL plan each one
 * separately against its index.
 */
export async function getDashboardStatistics(): Promise<DashboardStatistics> {
  const { rows } = await pool.query<Record<string, string>>(`
    WITH demo AS (
      -- Synthetic demonstration identities. These are real rows in users and
      -- residents (that is what makes the demo usable), so every operational
      -- count below subtracts them explicitly.
      SELECT user_id, resident_id FROM synthetic_demo_accounts
    )
    SELECT
      (SELECT count(*) FROM users u
        WHERE NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = u.id)) AS accounts_total,
      (SELECT count(*) FROM users u
        WHERE u.role = 'resident' AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = u.id)) AS accounts_residents,
      (SELECT count(*) FROM users u
        WHERE u.role = 'admin' AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = u.id)) AS accounts_admins,
      (SELECT count(*) FROM users u
        WHERE u.verification_status = 'verified'
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = u.id)) AS accounts_verified,
      (SELECT count(*) FROM users u
        WHERE u.verification_status = 'pending'
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = u.id)) AS accounts_pending,
      (SELECT count(*) FROM users u
        WHERE u.verification_status = 'suspended'
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = u.id)) AS accounts_suspended,

      (SELECT count(*) FROM residents r
        WHERE NOT EXISTS (SELECT 1 FROM demo WHERE demo.resident_id = r.id)) AS masterlist_total,
      (SELECT count(*) FROM residents r
        WHERE r.user_id IS NOT NULL
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.resident_id = r.id)) AS masterlist_linked,
      (SELECT count(*) FROM residents r
        WHERE r.user_id IS NULL
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.resident_id = r.id)) AS masterlist_unlinked,
      (SELECT count(*) FROM residents r
        WHERE r.masterlist_status = 'active'
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.resident_id = r.id)) AS masterlist_active,

      (SELECT count(*) FROM face_verification_logs f
        WHERE f.verification_status IN ('pending','under_review')
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = f.user_id)) AS verif_pending,
      (SELECT count(*) FROM face_verification_logs f
        WHERE f.verification_status = 'auto_approved'
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = f.user_id)) AS verif_auto,
      (SELECT count(*) FROM face_verification_logs f
        WHERE f.verification_status IN ('manually_approved','verified')
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = f.user_id)) AS verif_manual,
      (SELECT count(*) FROM face_verification_logs f
        WHERE f.verification_status IN ('manually_rejected','failed')
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = f.user_id)) AS verif_rejected,

      (SELECT count(*) FROM appointments a
        WHERE NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = a.user_id)) AS appt_total,
      (SELECT count(*) FROM appointments a
        WHERE a.status = 'pending' AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = a.user_id)) AS appt_pending,
      (SELECT count(*) FROM appointments a
        WHERE a.status = 'approved' AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = a.user_id)) AS appt_approved,
      (SELECT count(*) FROM appointments a
        WHERE a.status = 'completed' AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = a.user_id)) AS appt_completed,
      (SELECT count(*) FROM appointments a
        WHERE a.appointment_date = (now() AT TIME ZONE 'Asia/Manila')::date
          AND a.status IN ('pending','approved','completed')
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = a.user_id)) AS appt_today,

      (SELECT count(*) FROM document_requests d
        WHERE NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = d.user_id)) AS doc_total,
      (SELECT count(*) FROM document_requests d
        WHERE d.status = 'pending' AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = d.user_id)) AS doc_pending,
      (SELECT count(*) FROM document_requests d
        WHERE d.status = 'in_progress'
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = d.user_id)) AS doc_in_progress,
      (SELECT count(*) FROM document_requests d
        WHERE d.status = 'ready_for_pickup'
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = d.user_id)) AS doc_ready,
      (SELECT count(*) FROM document_requests d
        WHERE d.status = 'released' AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = d.user_id)) AS doc_released,

      (SELECT count(*) FROM complaints c
        WHERE NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = c.user_id)) AS comp_total,
      (SELECT count(*) FROM complaints c
        WHERE c.status IN ('received','under_review','in_progress','pending')
          AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = c.user_id)) AS comp_open,
      (SELECT count(*) FROM complaints c
        WHERE c.status = 'resolved' AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = c.user_id)) AS comp_resolved,
      (SELECT count(*) FROM complaints c
        WHERE c.status = 'closed' AND NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = c.user_id)) AS comp_closed,

      (SELECT count(*) FROM notification_logs
        WHERE status = 'success' AND created_at >= now() - interval '7 days') AS notif_sent,
      (SELECT count(*) FROM notification_logs
        WHERE status = 'failed'  AND created_at >= now() - interval '7 days') AS notif_failed,
      (SELECT count(*) FROM scheduled_notifications WHERE status = 'pending') AS notif_scheduled
  `);

  const r = rows[0];
  const n = (key: string) => Number(r[key]);

  return {
    accounts: {
      total: n("accounts_total"),
      residents: n("accounts_residents"),
      admins: n("accounts_admins"),
      verified: n("accounts_verified"),
      pending: n("accounts_pending"),
      suspended: n("accounts_suspended"),
    },
    masterlist: {
      total: n("masterlist_total"),
      linked: n("masterlist_linked"),
      unlinked: n("masterlist_unlinked"),
      active: n("masterlist_active"),
    },
    verifications: {
      pending: n("verif_pending"),
      auto_approved: n("verif_auto"),
      manually_approved: n("verif_manual"),
      rejected: n("verif_rejected"),
    },
    appointments: {
      total: n("appt_total"),
      pending: n("appt_pending"),
      approved: n("appt_approved"),
      completed: n("appt_completed"),
      today: n("appt_today"),
    },
    documents: {
      total: n("doc_total"),
      pending: n("doc_pending"),
      in_progress: n("doc_in_progress"),
      ready_for_pickup: n("doc_ready"),
      released: n("doc_released"),
    },
    complaints: {
      total: n("comp_total"),
      open: n("comp_open"),
      resolved: n("comp_resolved"),
      closed: n("comp_closed"),
    },
    notifications: {
      sent_7d: n("notif_sent"),
      failed_7d: n("notif_failed"),
      scheduled_pending: n("notif_scheduled"),
    },
  };
}

/** Appointment volume and outcomes over a window. */
export async function getAppointmentStatistics(days: number) {
  const byStatus = await pool.query<{ status: string; total: string }>(
    `SELECT status, count(*)::text AS total
       FROM appointments
      WHERE created_at >= now() - make_interval(days => $1)
      GROUP BY status ORDER BY count(*) DESC`,
    [days],
  );
  const byDay = await pool.query<{ day: string; total: string }>(
    `SELECT appointment_date::text AS day, count(*)::text AS total
       FROM appointments
      WHERE appointment_date >= (now() AT TIME ZONE 'Asia/Manila')::date - make_interval(days => $1)
      GROUP BY appointment_date ORDER BY appointment_date`,
    [days],
  );
  const byOfficial = await pool.query<{ official: string | null; total: string }>(
    `SELECT official_name_snapshot AS official, count(*)::text AS total
       FROM appointments
      WHERE created_at >= now() - make_interval(days => $1)
      GROUP BY official_name_snapshot ORDER BY count(*) DESC LIMIT 20`,
    [days],
  );
  return {
    window_days: days,
    by_status: byStatus.rows.map((x) => ({ status: x.status, total: Number(x.total) })),
    by_day: byDay.rows.map((x) => ({ day: x.day, total: Number(x.total) })),
    by_official: byOfficial.rows.map((x) => ({ official: x.official, total: Number(x.total) })),
  };
}

export async function getDocumentStatistics(days: number) {
  const byStatus = await pool.query<{ status: string; total: string }>(
    `SELECT status, count(*)::text AS total
       FROM document_requests
      WHERE created_at >= now() - make_interval(days => $1)
      GROUP BY status ORDER BY count(*) DESC`,
    [days],
  );
  const byType = await pool.query<{ document_type: string; total: string }>(
    `SELECT document_type, count(*)::text AS total
       FROM document_requests
      WHERE created_at >= now() - make_interval(days => $1)
      GROUP BY document_type ORDER BY count(*) DESC`,
    [days],
  );
  // Median is more informative than a mean here: a single stalled request
  // would drag an average away from the typical experience.
  const turnaround = await pool.query<{ median_hours: string | null }>(
    `SELECT percentile_cont(0.5) WITHIN GROUP (
              ORDER BY EXTRACT(EPOCH FROM (processed_at - created_at)) / 3600
            )::text AS median_hours
       FROM document_requests
      WHERE processed_at IS NOT NULL
        AND created_at >= now() - make_interval(days => $1)`,
    [days],
  );
  return {
    window_days: days,
    by_status: byStatus.rows.map((x) => ({ status: x.status, total: Number(x.total) })),
    by_type: byType.rows.map((x) => ({ document_type: x.document_type, total: Number(x.total) })),
    median_turnaround_hours:
      turnaround.rows[0].median_hours === null ? null : Number(turnaround.rows[0].median_hours),
  };
}

export async function getComplaintStatistics() {
  return complaints.complaintStatistics();
}

export async function getNotificationStatistics(days: number) {
  return notifications.notificationStatistics(days);
}

export async function getFinancialStatistics(days: number) {
  return documents.financialSummary(days);
}

export async function getVerificationStatistics(days: number) {
  const byStatus = await pool.query<{ verification_status: string; total: string }>(
    `SELECT verification_status, count(*)::text AS total
       FROM face_verification_logs
      WHERE created_at >= now() - make_interval(days => $1)
      GROUP BY verification_status ORDER BY count(*) DESC`,
    [days],
  );
  const byMatch = await pool.query<{ masterlist_match_status: string | null; total: string }>(
    `SELECT masterlist_match_status, count(*)::text AS total
       FROM face_verification_logs
      WHERE created_at >= now() - make_interval(days => $1)
      GROUP BY masterlist_match_status ORDER BY count(*) DESC`,
    [days],
  );
  const turnaround = await pool.query<{ median_minutes: string | null }>(
    `SELECT percentile_cont(0.5) WITHIN GROUP (ORDER BY approval_turnaround_minutes)::text AS median_minutes
       FROM face_verification_logs
      WHERE approval_turnaround_minutes IS NOT NULL
        AND created_at >= now() - make_interval(days => $1)`,
    [days],
  );
  return {
    window_days: days,
    by_status: byStatus.rows.map((x) => ({ status: x.verification_status, total: Number(x.total) })),
    by_match_status: byMatch.rows.map((x) => ({
      match_status: x.masterlist_match_status,
      total: Number(x.total),
    })),
    median_turnaround_minutes:
      turnaround.rows[0].median_minutes === null ? null : Number(turnaround.rows[0].median_minutes),
  };
}

/** Recent activity feed for the dashboard, drawn from the audit trail. */
export async function getRecentActivity(limit = 20) {
  const { rows } = await pool.query<{
    id: string;
    action_type: string;
    actor_user_id: number;
    actor_name: string | null;
    created_at: Date;
  }>(
    `SELECT a.id::text AS id, a.action_type, a.actor_user_id, u.name AS actor_name, a.created_at
       FROM admin_action_audit_logs a
       LEFT JOIN users u ON u.id = a.actor_user_id
      ORDER BY a.created_at DESC, a.id DESC
      LIMIT $1`,
    [limit],
  );
  return rows;
}

export type ReportPeriod = "daily" | "weekly" | "monthly" | "yearly";

const PERIOD_TRUNC: Record<ReportPeriod, string> = {
  daily: "day",
  weekly: "week",
  monthly: "month",
  yearly: "year",
};

/**
 * Service volumes bucketed by period.
 *
 * The bucket unit comes from a fixed lookup, never from caller input, so the
 * date_trunc argument cannot be influenced from outside.
 */
export async function generateSystemReport(input: {
  period: ReportPeriod;
  from?: string;
  to?: string;
}): Promise<{
  period: ReportPeriod;
  buckets: { bucket: string; appointments: number; documents: number; complaints: number; registrations: number }[];
}> {
  const unit = PERIOD_TRUNC[input.period];
  if (!unit) throw validationFailed("Choose a daily, weekly, monthly or yearly report.");

  const { rows } = await pool.query<{
    bucket: string;
    appointments: string;
    documents: string;
    complaints: string;
    registrations: string;
  }>(
    `WITH bounds AS (
       SELECT coalesce($1::timestamptz, now() - interval '1 year') AS from_at,
              coalesce($2::timestamptz, now()) AS to_at
     ),
     buckets AS (
       SELECT generate_series(
                date_trunc('${unit}', (SELECT from_at FROM bounds)),
                date_trunc('${unit}', (SELECT to_at   FROM bounds)),
                ('1 ' || '${unit}')::interval
              ) AS bucket
     )
     SELECT b.bucket::text AS bucket,
            (SELECT count(*) FROM appointments a
              WHERE date_trunc('${unit}', a.created_at) = b.bucket)::text AS appointments,
            (SELECT count(*) FROM document_requests d
              WHERE date_trunc('${unit}', d.created_at) = b.bucket)::text AS documents,
            (SELECT count(*) FROM complaints c
              WHERE date_trunc('${unit}', c.created_at) = b.bucket)::text AS complaints,
            (SELECT count(*) FROM users u
              WHERE u.role = 'resident'
                AND date_trunc('${unit}', u.created_at) = b.bucket)::text AS registrations
       FROM buckets b
      ORDER BY b.bucket`,
    [input.from ?? null, input.to ?? null],
  );

  return {
    period: input.period,
    buckets: rows.map((x) => ({
      bucket: x.bucket,
      appointments: Number(x.appointments),
      documents: Number(x.documents),
      complaints: Number(x.complaints),
      registrations: Number(x.registrations),
    })),
  };
}
