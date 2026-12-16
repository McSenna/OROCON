/**
 * Notifications, announcements, OCR, dashboards, activity logs and the
 * resident's own profile — the routes that do not belong to one service
 * domain.
 */
import type { Context } from "hono";
import { notFound } from "../../errors/AppError.ts";
import { assertCanAccessUser, type AppEnv } from "../../middleware/auth.ts";
import {
  emailSchema,
  paginationSchema,
  parseBody,
  parseIdParam,
  parseQuery,
  toLimitOffset,
  z,
} from "../../middleware/validate.ts";
import * as audit from "../../repositories/auditRepository.ts";
import * as notificationRepo from "../../repositories/notificationRepository.ts";
import * as analytics from "../../services/analyticsService.ts";
import * as announcements from "../../services/announcementService.ts";
import * as notifications from "../../services/notificationService.ts";
import * as ocr from "../../services/ocrService.ts";
import * as profiles from "../../services/profileService.ts";
import * as storage from "../../services/storageService.ts";
import { created, legacyPagination, ok } from "../respond.ts";
import { env } from "../../config/env.ts";
import { badRequest } from "../../errors/AppError.ts";

const daysSchema = z.object({ days: z.coerce.number().int().min(1).max(365).optional() });

// -- Profile ---------------------------------------------------------------------

export async function getOwnProfile(c: Context<AppEnv>) {
  return ok(c, await profiles.getProfile(c.get("user")), "Profile loaded.");
}

export async function updateOwnProfile(c: Context<AppEnv>) {
  const body = await parseBody(
    c,
    z.object({
      name: z.string().trim().max(120).optional(),
      phone_number: z.string().trim().max(40).optional(),
    }),
  );
  const result = await profiles.updateProfile({ actor: c.get("user"), payload: body });
  return ok(c, result, "Profile updated.");
}

export async function uploadPhoto(c: Context<AppEnv>) {
  const form = await c.req.formData();
  const file = form.get("photo") ?? form.get("image");
  if (!(file instanceof File) || file.size === 0) throw badRequest("Attach a photo.");
  if (file.size > env.maxUploadBytes) {
    throw badRequest(`Attach a photo of at most ${Math.floor(env.maxUploadBytes / 1_000_000)} MB.`);
  }

  const result = await profiles.setProfilePhoto({
    actor: c.get("user"),
    bytes: new Uint8Array(await file.arrayBuffer()),
  });
  return ok(c, result, "Profile photo updated.");
}

export async function removePhoto(c: Context<AppEnv>) {
  return ok(c, await profiles.removeProfilePhoto(c.get("user")), "Profile photo removed.");
}

/**
 * Streams a profile photo.
 *
 * A resident reads their own; an administrator may read any, because the photo
 * is part of the record they review.
 */
export async function servePhoto(c: Context<AppEnv>) {
  const user = c.get("user");
  const requested = parseQuery(c, z.object({ user_id: z.coerce.number().int().positive().optional() }));
  const targetId = requested.user_id ?? user.id;
  if (targetId !== user.id) assertCanAccessUser(user, targetId);

  const file = await profiles.readProfilePhoto(targetId);
  return c.body(
    file.body as unknown as ArrayBuffer,
    200,
    storage.privateFileHeaders(file.contentType, file.sizeBytes),
  );
}

// -- Notifications ------------------------------------------------------------------

export async function listNotifications(c: Context<AppEnv>) {
  const query = parseQuery(
    c,
    paginationSchema.extend({
      status: z.enum(["success", "failed", "pending"]).optional(),
      type: z.enum(["email", "sms", "in_app"]).optional(),
    }),
  );
  const { limit, offset } = toLimitOffset(query);
  const logs = await notificationRepo.listNotificationLogs({
    status: query.status,
    type: query.type,
    limit,
    offset,
  });
  return ok(
    c,
    {
      notifications: logs.items,
      pagination: legacyPagination(query.page, query.page_size, logs.total),
    },
    "Notifications loaded.",
  );
}

export async function myNotifications(c: Context<AppEnv>) {
  const rows = await notifications.getUserNotifications(c.get("user").id, 50);
  return ok(c, { notifications: rows }, "Notifications loaded.");
}

export async function notificationAnalytics(c: Context<AppEnv>) {
  const query = parseQuery(c, daysSchema);
  return ok(
    c,
    { analytics: await analytics.getNotificationStatistics(query.days ?? 30) },
    "Notification analytics loaded.",
  );
}

export async function recentNotifications(c: Context<AppEnv>) {
  const logs = await notificationRepo.listNotificationLogs({ limit: 50, offset: 0 });
  return ok(c, { notifications: logs.items, total: logs.total }, "Recent notifications loaded.");
}

export async function scheduledNotifications(c: Context<AppEnv>) {
  const query = parseQuery(
    c,
    z.object({ status: z.enum(["pending", "sent", "failed", "cancelled"]).optional() }),
  );
  const rows = await notificationRepo.listScheduledNotifications({
    status: query.status,
    limit: 200,
    offset: 0,
  });
  return ok(c, { notifications: rows.items, total: rows.total }, "Scheduled notifications loaded.");
}

export async function notificationDetail(c: Context<AppEnv>) {
  const row = await notificationRepo.findNotificationLog(parseIdParam(c));
  if (!row) throw notFound("Notification log entry not found.");
  return ok(c, { notification: row }, "Notification loaded.");
}

const retrySchema = z.object({ notification_log_id: z.coerce.number().int().positive() });

export async function retryNotification(c: Context<AppEnv>) {
  const body = await parseBody(c, retrySchema);
  const result = await notifications.retryFailedNotification(
    c.get("user"),
    body.notification_log_id,
  );
  // The result reports what the provider actually said; a retry that was not
  // accepted is recorded as failed, not as sent.
  return ok(
    c,
    { notification: result },
    result.status === "success" ? "The notification was delivered." : "The retry was not accepted.",
  );
}

const scheduleSchema = z.object({
  user_id: z.coerce.number().int().positive().nullable().optional(),
  recipient: emailSchema,
  subject: z.string().trim().min(1).max(200),
  body: z.string().trim().min(1).max(10_000),
  send_at: z.string().datetime({ offset: true }),
  template_type: z.string().trim().max(60).optional(),
});

export async function scheduleNotification(c: Context<AppEnv>) {
  const body = await parseBody(c, scheduleSchema);
  const scheduled = await notifications.scheduleNotification({
    actor: c.get("user"),
    userId: body.user_id ?? null,
    recipient: body.recipient,
    subject: body.subject,
    body: body.body,
    sendAt: new Date(body.send_at),
    templateType: body.template_type,
  });
  return created(c, { scheduled_notification: scheduled }, "Notification scheduled.");
}

// -- Administrator alerts -------------------------------------------------------------

export async function listAlerts(c: Context<AppEnv>) {
  const alerts = await notifications.getAdminAlerts(c.get("user").id, 100);
  return ok(c, { alerts }, "Alerts loaded.");
}

const alertReadSchema = z.object({
  source_type: z.enum(["appointment", "document", "complaint", "verification"]),
  source_id: z.coerce.number().int().positive(),
});

export async function markAlertRead(c: Context<AppEnv>) {
  const body = await parseBody(c, alertReadSchema);
  await notifications.markAdminAlertAsRead(c.get("user").id, body.source_type, body.source_id);
  return ok(c, { read: true }, "Alert marked as read.");
}

// -- Announcements -----------------------------------------------------------------------

export async function listPublishedAnnouncements(c: Context<AppEnv>) {
  return ok(c, await announcements.listPublishedAnnouncements(), "Announcements loaded.");
}

export async function listAllAnnouncements(c: Context<AppEnv>) {
  return ok(c, await announcements.listAllAnnouncements(), "Announcements loaded.");
}

const announcementSchema = z.object({
  title: z.string().trim().min(1).max(160),
  message: z.string().trim().min(1).max(5000),
});

export async function createAnnouncement(c: Context<AppEnv>) {
  const body = await parseBody(c, announcementSchema);
  const announcement = await announcements.createAnnouncement({
    actor: c.get("user"),
    payload: body,
  });
  return created(c, { announcement }, "Announcement published.");
}

export async function updateAnnouncement(c: Context<AppEnv>) {
  const body = await parseBody(
    c,
    announcementSchema.extend({ id: z.coerce.number().int().positive() }),
  );
  const announcement = await announcements.updateAnnouncement({
    actor: c.get("user"),
    announcementId: body.id,
    payload: body,
  });
  return ok(c, { announcement }, "Announcement updated.");
}

export async function updateAnnouncementStatus(c: Context<AppEnv>) {
  const body = await parseBody(
    c,
    z.object({ id: z.coerce.number().int().positive(), is_active: z.boolean() }),
  );
  const announcement = await announcements.setAnnouncementStatus({
    actor: c.get("user"),
    announcementId: body.id,
    isActive: body.is_active,
  });
  return ok(
    c,
    { announcement },
    body.is_active ? "Announcement published." : "Announcement withdrawn.",
  );
}

// -- OCR -------------------------------------------------------------------------------------

const ID_TYPE_FIELD = "id_type";

/**
 * Reads an uploaded ID photo.
 *
 * The response keeps the legacy OCR envelope, including
 * `document_validation.authenticity_verified`, which is always false: this
 * system reads text, it does not authenticate documents.
 */
async function runExtraction(c: Context<AppEnv>, userId: number | null, subjectKey: string) {
  const form = await c.req.formData();
  const image = form.get("image");
  const idType = String(form.get(ID_TYPE_FIELD) ?? "").trim();
  if (!(image instanceof File) || image.size === 0) throw badRequest("Attach a photo of your ID.");

  const result = await ocr.extractIdentityDocument({
    bytes: new Uint8Array(await image.arrayBuffer()),
    idType,
    userId,
    subjectKey,
  });

  return c.json(
    {
      success: result.success,
      message: result.message,
      data: result.data,
      confidence: result.confidence,
      raw_text: result.raw_text,
      processing_time_ms: result.processing_time_ms,
      document_validation: result.document_validation,
    },
    result.success ? 200 : 422,
  );
}

export async function extractId(c: Context<AppEnv>) {
  const user = c.get("user");
  return runExtraction(c, user.id, `user:${user.id}`);
}

/**
 * The registration path, used before an account exists.
 *
 * It never accepts an account id: a guest cannot attribute an extraction to
 * somebody else's account. The rate limit is keyed on the caller's network
 * address instead.
 */
export async function registerExtractId(c: Context<AppEnv>) {
  const caller =
    c.req.header("x-forwarded-for")?.split(",")[0]?.trim() ||
    c.req.header("x-real-ip") ||
    "unknown";
  return runExtraction(c, null, `guest:${caller}`);
}

export async function ocrAnalytics(c: Context<AppEnv>) {
  const query = parseQuery(c, daysSchema);
  return ok(c, await ocr.getOcrAnalytics(query.days ?? 30), "OCR analytics loaded.");
}

export async function ocrRecent(c: Context<AppEnv>) {
  const recent = await ocr.getRecentOcrLogs(50);
  return ok(c, { scans: recent.logs }, "Recent OCR records loaded.");
}

export async function ocrDetail(c: Context<AppEnv>) {
  return ok(c, await ocr.getOcrLogDetail(parseIdParam(c)), "OCR record loaded.");
}

// -- Dashboards and reports ----------------------------------------------------------------

export async function dashboard(c: Context<AppEnv>) {
  return ok(c, await analytics.getDashboardStatistics(), "Dashboard statistics loaded.");
}

export async function appointmentStatistics(c: Context<AppEnv>) {
  const query = parseQuery(c, daysSchema);
  return ok(
    c,
    await analytics.getAppointmentStatistics(query.days ?? 30),
    "Appointment statistics loaded.",
  );
}

export async function documentStatistics(c: Context<AppEnv>) {
  const query = parseQuery(c, daysSchema);
  return ok(
    c,
    await analytics.getDocumentStatistics(query.days ?? 30),
    "Document statistics loaded.",
  );
}

export async function financialStatistics(c: Context<AppEnv>) {
  const query = parseQuery(c, daysSchema);
  return ok(
    c,
    await analytics.getFinancialStatistics(query.days ?? 30),
    "Financial statistics loaded.",
  );
}

export async function systemReport(c: Context<AppEnv>) {
  const query = parseQuery(
    c,
    z.object({
      period: z.enum(["daily", "weekly", "monthly", "yearly"]).optional(),
      from: z.string().datetime({ offset: true }).optional(),
      to: z.string().datetime({ offset: true }).optional(),
    }),
  );
  return ok(
    c,
    await analytics.generateSystemReport({
      period: query.period ?? "monthly",
      from: query.from,
      to: query.to,
    }),
    "Report generated.",
  );
}

// -- Activity log ---------------------------------------------------------------------------

export async function activityLogs(c: Context<AppEnv>) {
  const query = parseQuery(
    c,
    paginationSchema.extend({
      action_type: z.string().trim().max(64).optional(),
      actor_user_id: z.coerce.number().int().positive().optional(),
    }),
  );
  const { limit, offset } = toLimitOffset(query);
  const result = await audit.listAuditLogs({
    actionType: query.action_type,
    actorUserId: query.actor_user_id,
    limit,
    offset,
  });
  return ok(
    c,
    {
      items: result.items,
      total: result.total,
      pagination: legacyPagination(query.page, query.page_size, result.total),
    },
    "Activity log loaded.",
  );
}

export async function activityLogSummary(c: Context<AppEnv>) {
  const query = parseQuery(c, daysSchema);
  const summary = await audit.auditSummary(query.days ?? 30);
  return ok(c, { summary, window_days: query.days ?? 30 }, "Activity summary loaded.");
}

export async function activityLogDetail(c: Context<AppEnv>) {
  const row = await audit.findAuditLog(String(parseIdParam(c)));
  if (!row) throw notFound("Activity log entry not found.");
  return ok(c, { entry: row }, "Activity log entry loaded.");
}

export async function recentActivity(c: Context<AppEnv>) {
  return ok(c, { activity: await analytics.getRecentActivity(20) }, "Recent activity loaded.");
}
