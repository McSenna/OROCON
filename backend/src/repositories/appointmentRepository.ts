/**
 * Appointment, working-hours, announcement and official data access.
 *
 * `date` and `time` columns are cast to ::text in every projection. Returning
 * them as JS Dates would reinterpret a calendar date in the process timezone
 * and could shift a resident's appointment by a day.
 */
import { pool, type Queryable } from "../database/pool.ts";
import { queryable } from "../database/transaction.ts";
import { APPOINTMENT_OCCUPYING_STATUSES, DEFAULT_WORKING_END, DEFAULT_WORKING_START } from "../config/constants.ts";
import type {
  AppointmentAnnouncementRow,
  AppointmentRow,
  AppointmentSettingsRow,
  BarangayOfficialRow,
} from "../types/models.ts";

const APPOINTMENT_COLUMNS = `
  id, user_id, resident_id, request_source, created_by, reason,
  appointment_date::text AS appointment_date,
  start_time::text       AS start_time,
  end_time::text         AS end_time,
  status, official_id, official_name_snapshot, official_position_snapshot,
  rejection_reason, created_at`;

// -- Working hours ------------------------------------------------------------

/** Per-day override, or the approved defaults when none is configured. */
export async function getWorkingHours(client: Queryable, date: string): Promise<AppointmentSettingsRow> {
  const { rows } = await client.query<{ start_working_time: string; end_working_time: string }>(
    `SELECT start_working_time::text AS start_working_time,
            end_working_time::text   AS end_working_time
       FROM appointment_settings WHERE date = $1::date`,
    [date],
  );
  const row = rows[0];
  return {
    date,
    start_working_time: row?.start_working_time ?? DEFAULT_WORKING_START,
    end_working_time: row?.end_working_time ?? DEFAULT_WORKING_END,
    uses_default: !row,
  };
}

export async function upsertWorkingHours(
  client: Queryable,
  date: string,
  start: string,
  end: string,
): Promise<AppointmentSettingsRow> {
  const { rows } = await client.query<{ start_working_time: string; end_working_time: string }>(
    `INSERT INTO appointment_settings (date, start_working_time, end_working_time)
     VALUES ($1::date, $2::time, $3::time)
     ON CONFLICT (date) DO UPDATE
        SET start_working_time = EXCLUDED.start_working_time,
            end_working_time   = EXCLUDED.end_working_time
     RETURNING start_working_time::text AS start_working_time,
               end_working_time::text   AS end_working_time`,
    [date, start, end],
  );
  return { date, ...rows[0], uses_default: false };
}

// -- Announcements -------------------------------------------------------------

export async function getAnnouncementsForDate(
  client: Queryable,
  date: string,
): Promise<AppointmentAnnouncementRow[]> {
  const { rows } = await client.query<AppointmentAnnouncementRow>(
    `SELECT id, date::text AS date, message, type, created_at
       FROM appointment_announcements WHERE date = $1::date ORDER BY id`,
    [date],
  );
  return rows;
}

export async function listAnnouncements(from?: string, to?: string): Promise<AppointmentAnnouncementRow[]> {
  const { rows } = await pool.query<AppointmentAnnouncementRow>(
    `SELECT id, date::text AS date, message, type, created_at
       FROM appointment_announcements
      WHERE ($1::date IS NULL OR date >= $1::date)
        AND ($2::date IS NULL OR date <= $2::date)
      ORDER BY date DESC, id DESC
      LIMIT 500`,
    [from ?? null, to ?? null],
  );
  return rows;
}

export async function createAnnouncement(
  client: Queryable,
  date: string,
  message: string,
  type: string,
): Promise<AppointmentAnnouncementRow> {
  const { rows } = await client.query<AppointmentAnnouncementRow>(
    `INSERT INTO appointment_announcements (date, message, type)
     VALUES ($1::date, $2, $3)
     RETURNING id, date::text AS date, message, type, created_at`,
    [date, message, type],
  );
  return rows[0];
}

// -- Appointments ---------------------------------------------------------------

/**
 * Every appointment on a date. `forUpdate` locks the rows so a concurrent
 * booking on the same date cannot read a stale occupancy set.
 */
export async function getAppointmentsForDate(
  client: Queryable,
  date: string,
  forUpdate = false,
): Promise<AppointmentRow[]> {
  const { rows } = await client.query<AppointmentRow>(
    `SELECT ${APPOINTMENT_COLUMNS} FROM appointments WHERE appointment_date = $1::date ORDER BY id${
      forUpdate ? " FOR UPDATE" : ""
    }`,
    [date],
  );
  return rows;
}

/** Only the appointments that hold a slot. */
export function occupying(rows: AppointmentRow[]): AppointmentRow[] {
  const holding = new Set<string>(APPOINTMENT_OCCUPYING_STATUSES);
  return rows.filter((r) => holding.has(r.status));
}

export async function findById(id: number, client?: Queryable): Promise<AppointmentRow | null> {
  const { rows } = await queryable(client).query<AppointmentRow>(
    `SELECT ${APPOINTMENT_COLUMNS} FROM appointments WHERE id = $1`,
    [id],
  );
  return rows[0] ?? null;
}

export async function findByIdForUpdate(client: Queryable, id: number): Promise<AppointmentRow | null> {
  const { rows } = await client.query<AppointmentRow>(
    `SELECT ${APPOINTMENT_COLUMNS} FROM appointments WHERE id = $1 FOR UPDATE`,
    [id],
  );
  return rows[0] ?? null;
}

export async function findDateOf(id: number, client?: Queryable): Promise<string | null> {
  const { rows } = await queryable(client).query<{ appointment_date: string }>(
    "SELECT appointment_date::text AS appointment_date FROM appointments WHERE id = $1",
    [id],
  );
  return rows[0]?.appointment_date ?? null;
}

export async function insertAppointment(
  client: Queryable,
  input: {
    userId: number;
    residentId: number | null;
    requestSource: "online" | "walk_in";
    createdBy: number;
    reason: string;
    date: string;
    startTime: string;
    endTime: string;
    officialId: number | null;
    officialName: string | null;
    officialPosition: string | null;
  },
): Promise<AppointmentRow> {
  const { rows } = await client.query<AppointmentRow>(
    `INSERT INTO appointments
       (user_id, resident_id, request_source, created_by, reason, appointment_date,
        start_time, end_time, status, official_id, official_name_snapshot, official_position_snapshot)
     VALUES ($1, $2, $3, $4, $5, $6::date, $7::time, $8::time, 'pending', $9, $10, $11)
     RETURNING ${APPOINTMENT_COLUMNS}`,
    [
      input.userId,
      input.residentId,
      input.requestSource,
      input.createdBy,
      input.reason,
      input.date,
      input.startTime,
      input.endTime,
      input.officialId,
      input.officialName,
      input.officialPosition,
    ],
  );
  return rows[0];
}

/**
 * Compare-and-set status change. The `status = $3` predicate makes the update
 * fail rather than overwrite when another request moved the row first; callers
 * treat a zero row count as a 409.
 */
export async function updateStatus(
  client: Queryable,
  id: number,
  nextStatus: string,
  expectedStatus: string,
  rejectionReason: string | null,
): Promise<AppointmentRow | null> {
  const { rows } = await client.query<AppointmentRow>(
    `UPDATE appointments
        SET status = $2, rejection_reason = $4
      WHERE id = $1 AND status = $3
      RETURNING ${APPOINTMENT_COLUMNS}`,
    [id, nextStatus, expectedStatus, rejectionReason],
  );
  return rows[0] ?? null;
}

/** Guards against an accidental double submit of the same request. */
export async function findRecentDuplicate(
  client: Queryable,
  userId: number,
  reason: string,
  withinSeconds: number,
): Promise<AppointmentRow | null> {
  const { rows } = await client.query<AppointmentRow>(
    `SELECT ${APPOINTMENT_COLUMNS}
       FROM appointments
      WHERE user_id = $1 AND reason = $2
        AND created_at >= now() - make_interval(secs => $3)
      ORDER BY id DESC
      LIMIT 1`,
    [userId, reason, withinSeconds],
  );
  return rows[0] ?? null;
}

export async function listByUser(userId: number, limit = 200): Promise<AppointmentRow[]> {
  const { rows } = await pool.query<AppointmentRow>(
    `SELECT ${APPOINTMENT_COLUMNS} FROM appointments
      WHERE user_id = $1
      ORDER BY appointment_date DESC, start_time DESC, id DESC
      LIMIT $2`,
    [userId, limit],
  );
  return rows;
}

export async function listByResident(residentId: number, limit = 200): Promise<AppointmentRow[]> {
  const { rows } = await pool.query<AppointmentRow>(
    `SELECT ${APPOINTMENT_COLUMNS} FROM appointments
      WHERE resident_id = $1
      ORDER BY appointment_date DESC, start_time DESC, id DESC
      LIMIT $2`,
    [residentId, limit],
  );
  return rows;
}

export type AppointmentListFilters = {
  status?: string;
  from?: string;
  to?: string;
  search?: string;
  limit: number;
  offset: number;
};

/** Admin queue, joined to the requesting account for display. */
export async function listAll(
  filters: AppointmentListFilters,
): Promise<{ items: (AppointmentRow & { user_name: string | null; user_email: string | null })[]; total: number }> {
  const params = [
    filters.status ?? null,
    filters.from ?? null,
    filters.to ?? null,
    filters.search ? `%${filters.search}%` : null,
  ];
  const where = `WHERE ($1::text IS NULL OR a.status = $1)
                   AND ($2::date IS NULL OR a.appointment_date >= $2::date)
                   AND ($3::date IS NULL OR a.appointment_date <= $3::date)
                   AND ($4::text IS NULL OR u.name ILIKE $4 OR u.email ILIKE $4 OR a.reason ILIKE $4)`;

  const totalResult = await pool.query<{ total: string }>(
    `SELECT count(*)::text AS total FROM appointments a JOIN users u ON u.id = a.user_id ${where}`,
    params,
  );
  const { rows } = await pool.query<AppointmentRow & { user_name: string | null; user_email: string | null }>(
    `SELECT a.id, a.user_id, a.resident_id, a.request_source, a.created_by, a.reason,
            a.appointment_date::text AS appointment_date,
            a.start_time::text       AS start_time,
            a.end_time::text         AS end_time,
            a.status, a.official_id, a.official_name_snapshot, a.official_position_snapshot,
            a.rejection_reason, a.created_at,
            u.name AS user_name, u.email AS user_email
       FROM appointments a
       JOIN users u ON u.id = a.user_id
       ${where}
      ORDER BY a.appointment_date DESC, a.start_time DESC, a.id DESC
      LIMIT $5 OFFSET $6`,
    [...params, filters.limit, filters.offset],
  );
  return { items: rows, total: Number(totalResult.rows[0].total) };
}

// -- Officials -------------------------------------------------------------------

export async function listEligibleOfficials(): Promise<BarangayOfficialRow[]> {
  const { rows } = await pool.query<BarangayOfficialRow>(
    `SELECT * FROM barangay_officials
      WHERE is_active = true AND appointment_eligible = true
      ORDER BY full_name`,
  );
  return rows;
}

export async function listAllOfficials(): Promise<BarangayOfficialRow[]> {
  const { rows } = await pool.query<BarangayOfficialRow>(
    "SELECT * FROM barangay_officials ORDER BY is_active DESC, full_name",
  );
  return rows;
}

/** Locks the official so deactivation cannot race a booking that selected them. */
export async function findEligibleOfficialForUpdate(
  client: Queryable,
  id: number,
): Promise<BarangayOfficialRow | null> {
  const { rows } = await client.query<BarangayOfficialRow>(
    `SELECT * FROM barangay_officials
      WHERE id = $1 AND is_active = true AND appointment_eligible = true
      FOR UPDATE`,
    [id],
  );
  return rows[0] ?? null;
}

export async function createOfficial(
  client: Queryable,
  input: { fullName: string; position: string; appointmentEligible: boolean },
): Promise<BarangayOfficialRow> {
  const { rows } = await client.query<BarangayOfficialRow>(
    `INSERT INTO barangay_officials (full_name, position, is_active, appointment_eligible)
     VALUES ($1, $2, true, $3)
     RETURNING *`,
    [input.fullName, input.position, input.appointmentEligible],
  );
  return rows[0];
}

export async function updateOfficial(
  client: Queryable,
  id: number,
  input: { fullName?: string; position?: string; isActive?: boolean; appointmentEligible?: boolean },
): Promise<BarangayOfficialRow | null> {
  const { rows } = await client.query<BarangayOfficialRow>(
    `UPDATE barangay_officials
        SET full_name            = coalesce($2, full_name),
            position             = coalesce($3, position),
            is_active            = coalesce($4, is_active),
            appointment_eligible = coalesce($5, appointment_eligible)
      WHERE id = $1
      RETURNING *`,
    [id, input.fullName ?? null, input.position ?? null, input.isActive ?? null, input.appointmentEligible ?? null],
  );
  return rows[0] ?? null;
}

/** Count of appointments that hold a slot on a date, for analytics. */
export async function countOccupiedOnDate(date: string): Promise<number> {
  const { rows } = await pool.query<{ n: string }>(
    `SELECT count(*)::text AS n FROM appointments
      WHERE appointment_date = $1::date AND status = ANY($2::text[])`,
    [date, [...APPOINTMENT_OCCUPYING_STATUSES]],
  );
  return Number(rows[0].n);
}
