/**
 * Appointments: booking, availability, status changes, working hours and the
 * officials a resident can be booked with.
 */
import type { Context } from "hono";
import { APPOINTMENT_STATUSES } from "../../config/constants.ts";
import { assertCanAccessUser, type AppEnv } from "../../middleware/auth.ts";
import {
  isoDateSchema,
  paginationSchema,
  parseBody,
  parseIdParam,
  parseQuery,
  requestKeySchema,
  toLimitOffset,
  z,
} from "../../middleware/validate.ts";
import * as appointments from "../../services/appointmentService.ts";
import * as appointmentRepo from "../../repositories/appointmentRepository.ts";
import * as officials from "../../services/officialService.ts";
import * as residentService from "../../services/residentService.ts";
import { created, ok } from "../respond.ts";

const createSchema = z.object({
  user_id: z.coerce.number().int().positive(),
  date: isoDateSchema,
  reason: z.string().trim().min(1).max(500),
  official_id: z.coerce.number().int().positive(),
  /**
   * Optional idempotency key. A resubmitted booking with the same key returns
   * the original appointment rather than taking a second slot.
   */
  request_key: requestKeySchema.optional(),
});

export async function createAppointment(c: Context<AppEnv>) {
  const body = await parseBody(c, createSchema);
  const result = await appointments.createAppointment({
    actor: c.get("user"),
    userId: body.user_id,
    date: body.date,
    reason: body.reason,
    officialId: body.official_id,
    requestKey: body.request_key,
  });
  return created(
    c,
    result,
    result.replayed
      ? "This booking was already recorded."
      : result.appointment.appointment_date === result.requested_date
        ? "Your appointment is booked."
        : "The date you chose was full, so the next open slot was booked.",
  );
}

const cancelSchema = z.object({ id: z.coerce.number().int().positive() });

export async function cancelAppointment(c: Context<AppEnv>) {
  const body = await parseBody(c, cancelSchema);
  const appointment = await appointments.cancelAppointment(c.get("user"), body.id);
  return ok(c, { appointment }, "Appointment cancelled.");
}

const statusSchema = z.object({
  id: z.coerce.number().int().positive(),
  status: z.enum(APPOINTMENT_STATUSES),
  expected_status: z.enum(APPOINTMENT_STATUSES),
  rejection_reason: z.string().trim().max(1000).nullable().optional(),
});

export async function updateStatus(c: Context<AppEnv>) {
  const body = await parseBody(c, statusSchema);
  const result = await appointments.updateAppointmentStatus({
    actor: c.get("user"),
    appointmentId: body.id,
    nextStatus: body.status,
    expectedStatus: body.expected_status,
    rejectionReason: body.rejection_reason ?? null,
  });
  return ok(
    c,
    result,
    result.replayed ? "That appointment was already in this status." : "Appointment updated.",
  );
}

const walkInSchema = z.object({
  user_id: z.coerce.number().int().positive(),
  date: isoDateSchema,
  reason: z.string().trim().min(1).max(500),
  official_id: z.coerce.number().int().positive(),
});

export async function createWalkInAppointment(c: Context<AppEnv>) {
  const body = await parseBody(c, walkInSchema);
  const result = await appointments.createWalkInAppointment({
    actor: c.get("user"),
    userId: body.user_id,
    date: body.date,
    reason: body.reason,
    officialId: body.official_id,
  });
  return created(c, result, "Walk-in appointment recorded.");
}

// -- Reads --------------------------------------------------------------------

export async function getUserAppointments(c: Context<AppEnv>) {
  const user = c.get("user");
  const targetId = parseIdParam(c);
  assertCanAccessUser(user, targetId);
  const rows = await appointmentRepo.listByUser(targetId);
  return ok(c, { appointments: rows }, "Appointments loaded.");
}

const listQuerySchema = paginationSchema.extend({
  status: z.enum(APPOINTMENT_STATUSES).optional(),
  from: isoDateSchema.optional(),
  to: isoDateSchema.optional(),
  search: z.string().trim().max(120).optional(),
});

export async function getAllAppointments(c: Context<AppEnv>) {
  const query = parseQuery(c, listQuerySchema);
  const { limit, offset } = toLimitOffset(query);
  const result = await appointmentRepo.listAll({
    status: query.status,
    from: query.from,
    to: query.to,
    search: query.search,
    limit,
    offset,
  });
  return ok(c, result, "Appointments loaded.");
}

const dateQuerySchema = z.object({ date: isoDateSchema });

export async function getAvailability(c: Context<AppEnv>) {
  const query = parseQuery(c, dateQuerySchema);
  const availability = await appointments.getAppointmentAvailability(query.date);
  return ok(c, availability, "Availability loaded.");
}

export async function getSettings(c: Context<AppEnv>) {
  const query = parseQuery(c, dateQuerySchema);
  const settings = await appointments.getWorkingHours(query.date);
  return ok(c, { settings }, "Appointment settings loaded.");
}

const settingsSchema = z.object({
  date: isoDateSchema,
  start_working_time: z.string().regex(/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/, "Use HH:MM."),
  end_working_time: z.string().regex(/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/, "Use HH:MM."),
});

export async function updateSettings(c: Context<AppEnv>) {
  const body = await parseBody(c, settingsSchema);
  const settings = await appointments.saveWorkingHours({
    actor: c.get("user"),
    date: body.date,
    startWorkingTime: body.start_working_time,
    endWorkingTime: body.end_working_time,
  });
  return ok(c, { settings }, "Appointment settings updated.");
}

const announcementSchema = z.object({
  date: isoDateSchema,
  message: z.string().trim().min(1).max(1000),
  type: z.enum(["info", "warning", "unavailable"]),
});

export async function createAnnouncement(c: Context<AppEnv>) {
  const body = await parseBody(c, announcementSchema);
  const announcement = await appointments.createAppointmentAnnouncement({
    actor: c.get("user"),
    date: body.date,
    message: body.message,
    type: body.type,
  });
  return created(c, { announcement }, "Appointment notice published.");
}

const announcementRangeSchema = z.object({
  from: isoDateSchema.optional(),
  to: isoDateSchema.optional(),
});

export async function getAnnouncements(c: Context<AppEnv>) {
  const query = parseQuery(c, announcementRangeSchema);
  const rows = await appointmentRepo.listAnnouncements(query.from, query.to);
  return ok(c, { announcements: rows }, "Appointment notices loaded.");
}

// -- Officials -------------------------------------------------------------------

export async function getEligibleOfficials(c: Context<AppEnv>) {
  return ok(c, await officials.listEligibleOfficials(), "Appointment officials loaded.");
}

export async function getAdminOfficials(c: Context<AppEnv>) {
  return ok(c, await officials.listOfficialsForAdmin(), "Appointment officials loaded.");
}

const officialCreateSchema = z.object({
  full_name: z.string().trim().min(1).max(200),
  position: z.string().trim().min(1).max(100),
  is_active: z.union([z.boolean(), z.literal(0), z.literal(1)]),
  appointment_eligible: z.union([z.boolean(), z.literal(0), z.literal(1)]),
});

export async function createOfficial(c: Context<AppEnv>) {
  const body = await parseBody(c, officialCreateSchema);
  const result = await officials.createOfficial({ actor: c.get("user"), payload: body });
  return created(c, result, "Appointment official created.");
}

const officialUpdateSchema = officialCreateSchema.extend({
  id: z.coerce.number().int().positive(),
  expected_revision: z
    .string()
    .trim()
    .regex(/^[a-f0-9]{64}$/, "Reload this official and include its reviewed revision."),
});

export async function updateOfficial(c: Context<AppEnv>) {
  const body = await parseBody(c, officialUpdateSchema);
  const result = await officials.updateOfficial({
    actor: c.get("user"),
    officialId: body.id,
    payload: body,
    expectedRevision: body.expected_revision,
  });
  return ok(c, result, "Appointment official updated.");
}

// -- Resident-scoped administrative view ----------------------------------------------

export async function getResidentAppointments(c: Context<AppEnv>) {
  const result = await residentService.getResidentServiceHistory(parseIdParam(c), "appointments");
  return ok(c, result, "Resident appointments loaded.");
}
