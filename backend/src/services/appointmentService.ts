/**
 * Automated appointment scheduling.
 *
 * The resident chooses a preferred date; the backend assigns the time. The
 * algorithm, its defaults and its guard rails are carried over from the legacy
 * AppointmentWorkflowService so resident-visible behaviour does not change:
 *
 *   1. validate the date, reject past dates and Sundays
 *   2. honour an `unavailable` announcement as a closed day
 *   3. read the configured working hours, else the approved 08:00-17:00 default
 *   4. divide the day into 30-minute slots
 *   5. drop slots already held by a pending, approved or completed appointment
 *   6. drop slots that have already started, for today
 *   7. take the first free slot; if the day is full, roll forward (skipping
 *      Sundays) up to APPOINTMENT_SEARCH_DAYS
 *   8. write the appointment, its audit entry and the resident's notification
 *      in one transaction
 *
 * Concurrency: each candidate date is booked under a transaction-scoped
 * advisory lock, and the partial unique index uq_appointments_live_slot makes
 * double booking impossible even if a lock were ever bypassed.
 */
import {
  APPOINTMENT_SEARCH_DAYS,
  APPOINTMENT_SLOT_MINUTES,
  APPOINTMENT_TRANSITIONS,
  type AppointmentStatus,
} from "../config/constants.ts";
import { conflict, forbidden, notFound, validationFailed } from "../errors/AppError.ts";
import * as appointments from "../repositories/appointmentRepository.ts";
import * as audit from "../repositories/auditRepository.ts";
import * as residents from "../repositories/residentRepository.ts";
import {
  appointmentDateLock,
  isUniqueViolation,
  tryLockByName,
  withTransaction,
  type TxClient,
} from "../database/transaction.ts";
import type { AppointmentAnnouncementRow, AppointmentRow, AuthenticatedUser } from "../types/models.ts";
import {
  addDays,
  generateSlots,
  isSunday,
  manilaNow,
  overlaps,
  timeToSeconds,
  type Slot,
} from "../utils/datetime.ts";
import { sha256Hex } from "../utils/crypto.ts";
import { notifyUser } from "./notificationService.ts";

/** Two submits of the same reason inside this window are treated as one. */
const DUPLICATE_WINDOW_SECONDS = 30;

export type DayState = {
  settings: { date: string; start_working_time: string; end_working_time: string; uses_default: boolean };
  announcements: AppointmentAnnouncementRow[];
  is_unavailable: boolean;
  unavailable_note: string;
  existing_bookings: number;
  occupied: AppointmentRow[];
};

/**
 * Everything the scheduler needs to know about one date. `forUpdate` locks the
 * appointment rows for the remainder of the transaction.
 */
export async function getDayState(client: TxClient, date: string, forUpdate = false): Promise<DayState> {
  const settings = await appointments.getWorkingHours(client, date);
  const announcements = await appointments.getAnnouncementsForDate(client, date);
  const all = await appointments.getAppointmentsForDate(client, date, forUpdate);
  const occupied = appointments.occupying(all);

  // Sunday closes the day; an 'unavailable' announcement closes it too, and its
  // message replaces the generic note.
  let isUnavailable = isSunday(date);
  let note = isUnavailable ? "Sunday is closed." : "";
  for (const announcement of announcements) {
    if (announcement.type === "unavailable") {
      isUnavailable = true;
      note = announcement.message;
    }
  }

  return {
    settings,
    announcements,
    is_unavailable: isUnavailable,
    unavailable_note: note,
    existing_bookings: occupied.length,
    occupied,
  };
}

/** A slot is bookable when it is in the future and nothing holds it. */
function isSlotFree(slot: Slot, day: DayState, date: string, now = manilaNow()): boolean {
  if (date < now.date) return false;
  // Today: a slot that has already begun can no longer be booked.
  if (date === now.date && timeToSeconds(slot.start) <= timeToSeconds(now.time)) return false;
  return !day.occupied.some((row) => overlaps(slot, row));
}

export type AvailabilityView = {
  date: string;
  timezone: string;
  duration_minutes: number;
  auto_assign: true;
  settings: DayState["settings"] & { is_unavailable: boolean; unavailable_note: string; existing_bookings: number };
  announcements: AppointmentAnnouncementRow[];
  slots: (Slot & { available: boolean; label: string })[];
  available_count: number;
};

/** Read-only availability view for the date picker. */
export async function getAppointmentAvailability(date: string): Promise<AvailabilityView> {
  return withTransaction(async (client) => {
    const day = await getDayState(client, date);
    const now = manilaNow();
    const slots = generateSlots(
      day.settings.start_working_time,
      day.settings.end_working_time,
      APPOINTMENT_SLOT_MINUTES,
    ).map((slot) => ({
      ...slot,
      available: !day.is_unavailable && isSlotFree(slot, day, date, now),
      label: `${slot.start.slice(0, 5)} - ${slot.end.slice(0, 5)}`,
    }));

    return {
      date,
      timezone: "Asia/Manila",
      duration_minutes: APPOINTMENT_SLOT_MINUTES,
      auto_assign: true as const,
      settings: {
        ...day.settings,
        is_unavailable: day.is_unavailable,
        unavailable_note: day.unavailable_note,
        existing_bookings: day.existing_bookings,
      },
      announcements: day.announcements,
      slots,
      available_count: slots.filter((s) => s.available).length,
    };
  });
}

export async function getWorkingHours(date: string): Promise<DayState["settings"] & { is_unavailable: boolean }> {
  return withTransaction(async (client) => {
    const day = await getDayState(client, date);
    return { ...day.settings, is_unavailable: day.is_unavailable };
  });
}

export type BookingResult = { appointment: AppointmentRow; requested_date: string; replayed: boolean };

/**
 * Books the first available slot on or after the requested date.
 *
 * `requestKey` makes the operation idempotent: a retry with the same key
 * returns the original appointment instead of booking a second one, and the
 * same key with different details is reported as a conflict rather than
 * silently treated as a new request.
 */
export async function createAppointment(input: {
  actor: AuthenticatedUser;
  userId: number;
  date: string;
  reason: string;
  officialId: number;
  requestKey?: string;
}): Promise<BookingResult> {
  const { actor, date, reason, officialId } = input;

  if (actor.id !== input.userId) throw forbidden("You cannot book an appointment for another account.");

  const now = manilaNow();
  if (date < now.date) throw validationFailed("Choose a date that has not passed.");
  if (isSunday(date)) throw validationFailed("Sunday is closed. Choose another date.");

  const requestKeyHash = input.requestKey ? sha256Hex(input.requestKey) : null;
  const payloadHash = sha256Hex(JSON.stringify([actor.id, date, reason, officialId]));

  let cursor = date;
  for (let attempt = 0; attempt < APPOINTMENT_SEARCH_DAYS; attempt += 1, cursor = addDays(cursor, 1)) {
    if (isSunday(cursor)) continue;
    const dayDate = cursor;

    const result = await withTransaction(async (client): Promise<BookingResult | "full"> => {
      // Serialises all booking activity for this date.
      if (!(await tryLockByName(client, appointmentDateLock(dayDate)))) {
        throw conflict("This date is being updated. Please retry.");
      }

      // Idempotent retry: return the appointment the first attempt created.
      if (requestKeyHash) {
        const replay = await audit.findReplay(client, "appointment_created", actor.id, requestKeyHash);
        if (replay) {
          if (replay.payloadHash && replay.payloadHash !== payloadHash) {
            throw conflict("This retry identifier belongs to different appointment details.");
          }
          const existingId = Number(replay.metadata.appointment_id);
          const existing = Number.isInteger(existingId) ? await appointments.findById(existingId, client) : null;
          if (existing) return { appointment: existing, requested_date: date, replayed: true };
        }
      }

      // Accidental double submit of the same form.
      const duplicate = await appointments.findRecentDuplicate(client, actor.id, reason, DUPLICATE_WINDOW_SECONDS);
      if (duplicate) return { appointment: duplicate, requested_date: date, replayed: true };

      const official = await appointments.findEligibleOfficialForUpdate(client, officialId);
      if (!official) throw validationFailed("Choose an active appointment-eligible official.");

      const day = await getDayState(client, dayDate, true);
      if (day.is_unavailable) return "full";

      const slot = generateSlots(
        day.settings.start_working_time,
        day.settings.end_working_time,
        APPOINTMENT_SLOT_MINUTES,
      ).find((candidate) => isSlotFree(candidate, day, dayDate));
      if (!slot) return "full";

      const residentId = await residents.findResidentIdForUser(actor.id, client);

      let appointment: AppointmentRow;
      try {
        appointment = await appointments.insertAppointment(client, {
          userId: actor.id,
          residentId,
          requestSource: "online",
          createdBy: actor.id,
          reason,
          date: dayDate,
          startTime: slot.start,
          endTime: slot.end,
          officialId,
          officialName: official.full_name,
          officialPosition: official.position,
        });
      } catch (err) {
        // The database's last line of defence against double booking.
        if (isUniqueViolation(err, "uq_appointments_live_slot")) return "full";
        throw err;
      }

      await audit.recordAudit(client, "appointment_created", actor.id, actor.id, {
        appointment_id: appointment.id,
        date: dayDate,
        official_id: officialId,
        request_key_hash: requestKeyHash,
        payload_hash: payloadHash,
      });

      await notifyUser(client, actor.id, "Appointment requested",
        `Your appointment for ${dayDate} at ${slot.start.slice(0, 5)} has been received and is awaiting approval.`);

      return { appointment, requested_date: date, replayed: false };
    });

    if (result !== "full") return result;
  }

  throw conflict(
    `No appointment slot is available within ${APPOINTMENT_SEARCH_DAYS} days of the date you chose.`,
  );
}

/** Whether a status change is permitted. Identity is allowed, for replay. */
export function canTransition(from: AppointmentStatus, to: AppointmentStatus): boolean {
  if (from === to) return true;
  return APPOINTMENT_TRANSITIONS[from]?.includes(to) ?? false;
}

/**
 * Resident cancellation.
 *
 * Narrower than booking on purpose: a resident may release only their own
 * pending or approved slot, and only before it starts.
 */
export async function cancelAppointment(actor: AuthenticatedUser, appointmentId: number): Promise<AppointmentRow> {
  const date = await appointments.findDateOf(appointmentId);
  if (!date) throw notFound("Appointment not found.");

  return withTransaction(async (client) => {
    if (!(await tryLockByName(client, appointmentDateLock(date)))) {
      throw conflict("This date is being updated. Please retry.");
    }

    const row = await appointments.findByIdForUpdate(client, appointmentId);
    if (!row) throw notFound("Appointment not found.");
    if (row.user_id !== actor.id) throw forbidden("You can cancel only your own appointment.");
    if (row.appointment_date !== date) throw conflict("Appointment date changed. Reload before cancelling.");
    if (row.status !== "pending" && row.status !== "approved") {
      throw conflict("Only pending or approved appointments can be cancelled.");
    }

    const now = manilaNow();
    const started =
      row.appointment_date < now.date ||
      (row.appointment_date === now.date && timeToSeconds(row.start_time) <= timeToSeconds(now.time));
    if (started) throw conflict("Appointments can only be cancelled before their scheduled start time.");

    const updated = await appointments.updateStatus(client, appointmentId, "cancelled", row.status, null);
    if (!updated) throw conflict("Appointment changed while the cancellation was being processed.");

    await audit.recordAudit(client, "appointment_status_changed", actor.id, actor.id, {
      appointment_id: appointmentId,
      date,
      previous_status: row.status,
      new_status: "cancelled",
      cancellation_source: "resident",
    });

    await notifyUser(client, actor.id, "Appointment cancelled",
      `Your appointment for ${row.appointment_date} at ${row.start_time.slice(0, 5)} has been cancelled.`);

    return updated;
  });
}

/**
 * Administrative status change, with optimistic concurrency.
 *
 * `expectedStatus` is the status the administrator saw when they decided. If
 * the row has moved on since, the change is refused rather than applied to a
 * state the administrator never reviewed.
 */
export async function updateAppointmentStatus(input: {
  actor: AuthenticatedUser;
  appointmentId: number;
  nextStatus: AppointmentStatus;
  expectedStatus: AppointmentStatus;
  rejectionReason?: string | null;
}): Promise<{ appointment: AppointmentRow; replayed: boolean }> {
  const { actor, appointmentId, nextStatus, expectedStatus } = input;

  if (nextStatus === "rejected" && !input.rejectionReason?.trim()) {
    throw validationFailed("A rejection reason is required.", { rejection_reason: ["A rejection reason is required."] });
  }
  const rejectionReason = nextStatus === "rejected" ? input.rejectionReason!.trim() : null;

  const date = await appointments.findDateOf(appointmentId);
  if (!date) throw notFound("Appointment not found.");

  return withTransaction(async (client) => {
    if (!(await tryLockByName(client, appointmentDateLock(date)))) {
      throw conflict("This date is being updated. Please retry.");
    }

    const row = await appointments.findByIdForUpdate(client, appointmentId);
    if (!row) throw notFound("Appointment not found.");
    if (row.appointment_date !== date) throw conflict("Appointment date changed. Reload before deciding.");

    // Already in the requested state: report success without a second audit entry.
    if (row.status === nextStatus) return { appointment: row, replayed: true };

    if (row.status !== expectedStatus) {
      throw conflict("This appointment changed since you reviewed it. Reload before deciding.");
    }
    if (!canTransition(row.status, nextStatus)) {
      throw validationFailed(`An appointment cannot move from ${row.status} to ${nextStatus}.`);
    }
    if (nextStatus === "rejected" && row.status !== "pending") {
      throw validationFailed("Only pending appointments can be rejected.");
    }

    const updated = await appointments.updateStatus(client, appointmentId, nextStatus, expectedStatus, rejectionReason);
    if (!updated) throw conflict("Appointment changed while the status update was being processed.");

    await audit.recordAudit(client, "appointment_status_changed", actor.id, row.user_id, {
      appointment_id: appointmentId,
      date,
      previous_status: row.status,
      new_status: nextStatus,
      rejection_reason: rejectionReason,
    });

    await notifyUser(client, row.user_id, `Appointment ${nextStatus}`,
      nextStatus === "rejected"
        ? `Your appointment for ${row.appointment_date} was rejected. Reason: ${rejectionReason}`
        : `Your appointment for ${row.appointment_date} at ${row.start_time.slice(0, 5)} is now ${nextStatus}.`);

    return { appointment: updated, replayed: false };
  });
}

/**
 * Walk-in appointment recorded at the counter by staff. The slot search is the
 * same; only the source and the acting account differ.
 */
export async function createWalkInAppointment(input: {
  actor: AuthenticatedUser;
  userId: number;
  date: string;
  reason: string;
  officialId: number;
}): Promise<BookingResult> {
  const { actor, userId, date, reason, officialId } = input;
  const now = manilaNow();
  if (date < now.date) throw validationFailed("Choose a date that has not passed.");
  if (isSunday(date)) throw validationFailed("Sunday is closed. Choose another date.");

  let cursor = date;
  for (let attempt = 0; attempt < APPOINTMENT_SEARCH_DAYS; attempt += 1, cursor = addDays(cursor, 1)) {
    if (isSunday(cursor)) continue;
    const dayDate = cursor;

    const result = await withTransaction(async (client): Promise<BookingResult | "full"> => {
      if (!(await tryLockByName(client, appointmentDateLock(dayDate)))) {
        throw conflict("This date is being updated. Please retry.");
      }

      const official = await appointments.findEligibleOfficialForUpdate(client, officialId);
      if (!official) throw validationFailed("Choose an active appointment-eligible official.");

      const day = await getDayState(client, dayDate, true);
      if (day.is_unavailable) return "full";

      const slot = generateSlots(
        day.settings.start_working_time,
        day.settings.end_working_time,
        APPOINTMENT_SLOT_MINUTES,
      ).find((candidate) => isSlotFree(candidate, day, dayDate));
      if (!slot) return "full";

      const residentId = await residents.findResidentIdForUser(userId, client);

      let appointment: AppointmentRow;
      try {
        appointment = await appointments.insertAppointment(client, {
          userId,
          residentId,
          requestSource: "walk_in",
          createdBy: actor.id,
          reason,
          date: dayDate,
          startTime: slot.start,
          endTime: slot.end,
          officialId,
          officialName: official.full_name,
          officialPosition: official.position,
        });
      } catch (err) {
        if (isUniqueViolation(err, "uq_appointments_live_slot")) return "full";
        throw err;
      }

      await audit.recordAudit(client, "appointment_created", actor.id, userId, {
        appointment_id: appointment.id,
        date: dayDate,
        official_id: officialId,
        request_source: "walk_in",
      });

      return { appointment, requested_date: date, replayed: false };
    });

    if (result !== "full") return result;
  }

  throw conflict(`No appointment slot is available within ${APPOINTMENT_SEARCH_DAYS} days of that date.`);
}

/** Saves per-day working hours, refusing a window with no complete slot. */
export async function saveWorkingHours(input: {
  actor: AuthenticatedUser;
  date: string;
  startWorkingTime: string;
  endWorkingTime: string;
}): Promise<DayState["settings"]> {
  const { actor, date, startWorkingTime, endWorkingTime } = input;

  if (timeToSeconds(endWorkingTime) - timeToSeconds(startWorkingTime) < APPOINTMENT_SLOT_MINUTES * 60) {
    throw validationFailed(
      `Working hours must contain at least one complete ${APPOINTMENT_SLOT_MINUTES}-minute slot.`,
    );
  }

  return withTransaction(async (client) => {
    if (!(await tryLockByName(client, appointmentDateLock(date)))) {
      throw conflict("This date is being updated. Please retry.");
    }

    const before = await getDayState(client, date, true);

    // Narrowing the window must not strand an appointment outside it.
    const stranded = before.occupied.filter(
      (row) =>
        timeToSeconds(row.start_time) < timeToSeconds(startWorkingTime) ||
        timeToSeconds(row.end_time) > timeToSeconds(endWorkingTime),
    );
    if (stranded.length > 0) {
      throw conflict(
        `${stranded.length} existing appointment(s) fall outside those hours. Move or cancel them first.`,
        { appointment_ids: stranded.map((r) => r.id) },
      );
    }

    const saved = await appointments.upsertWorkingHours(client, date, startWorkingTime, endWorkingTime);

    await audit.recordAudit(client, "appointment_settings_changed", actor.id, null, {
      date,
      before: before.settings,
      start_working_time: startWorkingTime,
      end_working_time: endWorkingTime,
    });

    return saved;
  });
}

/** Posts a dated notice. An `unavailable` notice closes the day to booking. */
export async function createAppointmentAnnouncement(input: {
  actor: AuthenticatedUser;
  date: string;
  message: string;
  type: "info" | "warning" | "unavailable";
}): Promise<AppointmentAnnouncementRow> {
  const { actor, date, message, type } = input;

  return withTransaction(async (client) => {
    if (!(await tryLockByName(client, appointmentDateLock(date)))) {
      throw conflict("This date is being updated. Please retry.");
    }

    // Closing a day with live appointments on it needs those resolved first,
    // otherwise residents keep a booking the office will not honour.
    if (type === "unavailable") {
      const day = await getDayState(client, date, true);
      const live = day.occupied.filter((row) => row.status === "pending" || row.status === "approved");
      if (live.length > 0) {
        throw conflict(
          `${live.length} appointment(s) are still booked for that date. Cancel or reject them before marking it unavailable.`,
          { appointment_ids: live.map((r) => r.id) },
        );
      }
    }

    const announcement = await appointments.createAnnouncement(client, date, message, type);
    await audit.recordAudit(client, "appointment_announcement_created", actor.id, null, {
      announcement_id: announcement.id,
      date,
      type,
    });
    return announcement;
  });
}
