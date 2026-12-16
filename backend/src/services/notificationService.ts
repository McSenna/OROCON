/**
 * Notifications.
 *
 * Coordination rule between the database and the mail provider: an in-app
 * notice is written inside the same transaction as the change it announces, and
 * an email is *queued* in that transaction, never sent from it. Sending happens
 * afterwards, through the queue, so a rolled-back transaction can never leave a
 * resident with an email about something that did not happen — and a provider
 * outage can never roll back the resident's appointment.
 */
import { pool } from "../database/pool.ts";
import type { Queryable } from "../database/pool.ts";
import { withTransaction } from "../database/transaction.ts";
import { conflict, notFound, validationFailed } from "../errors/AppError.ts";
import * as notifications from "../repositories/notificationRepository.ts";
import * as users from "../repositories/userRepository.ts";
import * as audit from "../repositories/auditRepository.ts";
import type { AuthenticatedUser, NotificationLogRow, ScheduledNotificationRow } from "../types/models.ts";
import { plainEmail, sendEmail } from "./mailService.ts";

/** Writes an in-app notice. Call inside the transaction that caused it. */
export async function notifyUser(
  client: Queryable,
  userId: number,
  title: string,
  message: string,
): Promise<void> {
  await notifications.insertUserNotification(client, userId, title, message);
}

/**
 * Queues an email for delivery. Also inside the causing transaction: the row is
 * the outbox entry, and nothing is sent until it commits.
 */
export async function queueEmail(
  client: Queryable,
  input: {
    userId: number | null;
    recipient: string;
    subject: string;
    body: string;
    templateType: string;
    sendAt?: Date;
  },
): Promise<ScheduledNotificationRow> {
  return notifications.insertScheduledNotification(client, {
    userId: input.userId,
    type: "email",
    recipient: input.recipient,
    payload: { subject: input.subject, body: input.body },
    templateType: input.templateType,
    scheduledFor: input.sendAt ?? new Date(),
  });
}

/** Writes the in-app notice and queues the matching email together. */
export async function notifyAndEmail(
  client: Queryable,
  input: { userId: number; recipient: string; title: string; message: string; templateType: string },
): Promise<void> {
  await notifyUser(client, input.userId, input.title, input.message);
  await queueEmail(client, {
    userId: input.userId,
    recipient: input.recipient,
    subject: input.title,
    body: input.message,
    templateType: input.templateType,
  });
}

export function getUserNotifications(userId: number, limit = 50) {
  return notifications.listUserNotifications(userId, limit);
}

/**
 * Sends one immediate email and records the attempt.
 *
 * Used for time-critical messages such as a login OTP, where queueing would
 * make the code arrive too late to be useful. The log records the real
 * provider outcome, including `unknown`.
 */
export async function sendEmailNotification(input: {
  userId: number | null;
  recipient: string;
  subject: string;
  body: string;
  templateType: string;
}): Promise<{ delivered: boolean; outcome: string }> {
  const outcome = await sendEmail({ to: input.recipient, ...plainEmail(input.subject, input.body) });

  await notifications.recordNotificationLog(pool, {
    userId: input.userId,
    type: "email",
    recipient: input.recipient,
    message: input.subject,
    // Only a provider acceptance counts as success. 'unknown' is recorded as
    // failed-with-evidence so it is visible for review rather than assumed sent.
    status: outcome.state === "accepted" ? "success" : "failed",
    providerResponse: outcome.providerResponse,
    payload: { subject: input.subject, state: outcome.state },
    templateType: input.templateType,
  });

  return { delivered: outcome.state === "accepted", outcome: outcome.state };
}

/**
 * Drains the due scheduled notifications.
 *
 * Each message is claimed in its own transaction with FOR UPDATE SKIP LOCKED,
 * so concurrent workers never claim the same row and a message is sent at most
 * once per claim. Called by scripts/process-notifications.ts, which a scheduled
 * Neon Function Trigger or an external cron invokes.
 */
export async function processScheduledNotifications(
  actorUserId: number,
  maxMessages = 50,
): Promise<{ processed: number; accepted: number; failed: number; unknown: number }> {
  const summary = { processed: 0, accepted: 0, failed: 0, unknown: 0 };

  for (let i = 0; i < maxMessages; i += 1) {
    // Claim.
    const claimed = await withTransaction(async (client) =>
      notifications.claimDueNotification(client, actorUserId),
    );
    if (!claimed) break;

    summary.processed += 1;

    const payload = claimed.payload_json as { subject?: string; body?: string };
    const subject = typeof payload.subject === "string" ? payload.subject : "OroConnect notification";
    const body = typeof payload.body === "string" ? payload.body : "";

    // Deliver outside any transaction: an external call must not hold a
    // database connection or a lock while it waits on the network.
    const outcome =
      claimed.type === "email"
        ? await sendEmail({ to: claimed.recipient, ...plainEmail(subject, body) })
        : // SMS is deliberately not implemented. The legacy columns exist, but
          // no provider is approved, so such a row is recorded as rejected
          // rather than silently dropped or reported as delivered.
          ({ state: "rejected", providerResponse: "sms_not_implemented" } as const);

    // Settle.
    await withTransaction(async (client) => {
      await notifications.settleDispatch(
        client,
        claimed.id,
        outcome.state,
        outcome.state === "accepted" ? "sent" : "failed",
      );
      await notifications.recordNotificationLog(client, {
        userId: claimed.user_id,
        type: claimed.type,
        recipient: claimed.recipient,
        message: subject,
        status: outcome.state === "accepted" ? "success" : "failed",
        providerResponse: outcome.providerResponse,
        payload: { schedule_id: claimed.id, state: outcome.state },
        templateType: claimed.template_type,
      });
    });

    if (outcome.state === "accepted") summary.accepted += 1;
    else if (outcome.state === "unknown") summary.unknown += 1;
    else summary.failed += 1;
  }

  return summary;
}

/**
 * Retries a failed delivery.
 *
 * Refuses when the original succeeded, when its retry budget is spent, or when
 * a retry already exists — the last check is what stops a double click from
 * sending two copies.
 */
export async function retryFailedNotification(
  actor: AuthenticatedUser,
  logId: number,
): Promise<NotificationLogRow> {
  const prepared = await withTransaction(async (client) => {
    const original = await notifications.findNotificationLogForUpdate(client, logId);
    if (!original) throw notFound("Notification log entry not found.");
    if (original.status === "success") throw conflict("That notification was already delivered.");
    if (original.retry_count >= original.max_retries) {
      throw conflict(`That notification has already used all ${original.max_retries} retries.`);
    }
    if (await notifications.retryAlreadyRecorded(client, logId)) {
      throw conflict("A retry for that notification has already been recorded.");
    }
    if (original.type !== "email") throw validationFailed("Only email notifications can be retried.");

    await audit.recordAudit(client, "notification_retry_requested", actor.id, original.user_id, {
      notification_log_id: logId,
      recipient: original.recipient,
    });
    return original;
  });

  const payload = (prepared.payload_json ?? {}) as { subject?: string; body?: string };
  const subject = typeof payload.subject === "string" ? payload.subject : prepared.message;
  const body = typeof payload.body === "string" ? payload.body : prepared.message;

  const outcome = await sendEmail({ to: prepared.recipient, ...plainEmail(subject, body) });

  return withTransaction(async (client) =>
    notifications.recordNotificationLog(client, {
      userId: prepared.user_id,
      retryOfId: prepared.id,
      type: "email",
      recipient: prepared.recipient,
      message: subject,
      status: outcome.state === "accepted" ? "success" : "failed",
      providerResponse: outcome.providerResponse,
      payload: { retry_of: prepared.id, state: outcome.state },
      templateType: prepared.template_type,
      retryCount: prepared.retry_count + 1,
    }),
  );
}

/** Schedules an email for later delivery, on an administrator's instruction. */
export async function scheduleNotification(input: {
  actor: AuthenticatedUser;
  userId: number | null;
  recipient: string;
  subject: string;
  body: string;
  sendAt: Date;
  templateType?: string;
}): Promise<ScheduledNotificationRow> {
  if (input.sendAt.getTime() < Date.now() - 60_000) {
    throw validationFailed("Choose a send time that is not in the past.");
  }
  // A scheduled message to an account must reach that account's own address.
  if (input.userId !== null) {
    const user = await users.findById(input.userId);
    if (!user) throw notFound("That account no longer exists.");
    if (user.email.toLowerCase() !== input.recipient.toLowerCase()) {
      throw validationFailed("The recipient must match the selected account's email address.");
    }
  }

  return withTransaction(async (client) => {
    const scheduled = await queueEmail(client, {
      userId: input.userId,
      recipient: input.recipient,
      subject: input.subject,
      body: input.body,
      templateType: input.templateType ?? "admin_scheduled",
      sendAt: input.sendAt,
    });
    await audit.recordAudit(client, "notification_scheduled", input.actor.id, input.userId, {
      scheduled_notification_id: scheduled.id,
      scheduled_for: input.sendAt.toISOString(),
    });
    return scheduled;
  });
}

export function getAdminAlerts(adminId: number, limit = 100) {
  return notifications.listAdminAlerts(adminId, limit);
}

export async function markAdminAlertAsRead(
  adminId: number,
  sourceType: string,
  sourceId: number,
): Promise<void> {
  await withTransaction((client) => notifications.markAlertRead(client, adminId, sourceType, sourceId));
}
