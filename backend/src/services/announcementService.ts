/**
 * Barangay announcements shown to every resident.
 *
 * Publishing is deliberately simple, but two things are not: residents only
 * ever see active announcements, and every publish or withdrawal is audited,
 * because an announcement carries the barangay's voice.
 */
import { withTransaction } from "../database/transaction.ts";
import { notFound, validationFailed } from "../errors/AppError.ts";
import * as audit from "../repositories/auditRepository.ts";
import * as notifications from "../repositories/notificationRepository.ts";
import type { AnnouncementRow, AuthenticatedUser } from "../types/models.ts";

const MAX_TITLE = 160;
const MAX_MESSAGE = 5000;
const CONTROL_CHARS = /[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/;

/** Title and message, trimmed and length-checked, as the legacy rules had them. */
function validateContent(payload: Record<string, unknown>): { title: string; message: string } {
  const title = typeof payload.title === "string" ? payload.title.trim() : "";
  const message = typeof payload.message === "string" ? payload.message.trim() : "";
  const errors: Record<string, string> = {};

  if (title === "" || [...title].length > MAX_TITLE || CONTROL_CHARS.test(title)) {
    errors.title = `Enter a title of at most ${MAX_TITLE} characters.`;
  }
  if (message === "" || [...message].length > MAX_MESSAGE) {
    errors.message = `Enter a message of at most ${MAX_MESSAGE} characters.`;
  }
  if (Object.keys(errors).length > 0) {
    throw validationFailed(
      "Title and message are required. Title must be 160 characters or fewer.",
      errors,
    );
  }
  return { title, message };
}

/** What residents see: active announcements only. */
export async function listPublishedAnnouncements(limit = 50) {
  const rows = await notifications.listActiveAnnouncements(limit);
  return {
    announcements: rows.map((row) => ({
      id: row.id,
      title: row.title,
      message: row.message,
      created_at: row.created_at,
      updated_at: row.updated_at,
    })),
  };
}

/** The full list, including withdrawn announcements, for administrators. */
export async function listAllAnnouncements(limit = 200) {
  return { announcements: await notifications.listAllAnnouncements(limit) };
}

export async function createAnnouncement(input: {
  actor: AuthenticatedUser;
  payload: Record<string, unknown>;
}): Promise<AnnouncementRow> {
  const { title, message } = validateContent(input.payload);

  return withTransaction(async (client) => {
    const row = await notifications.createAnnouncement(client, title, message, true);
    await audit.recordAudit(client, "announcement_created", input.actor.id, null, {
      announcement_id: row.id,
      title: row.title,
    });
    return row;
  });
}

export async function updateAnnouncement(input: {
  actor: AuthenticatedUser;
  announcementId: number;
  payload: Record<string, unknown>;
}): Promise<AnnouncementRow> {
  const { title, message } = validateContent(input.payload);

  return withTransaction(async (client) => {
    const before = await notifications.findAnnouncement(input.announcementId);
    if (!before) throw notFound("Announcement not found.");

    const row = await notifications.updateAnnouncement(client, input.announcementId, {
      title,
      message,
    });
    if (!row) throw notFound("Announcement not found.");

    await audit.recordAudit(client, "announcement_updated", input.actor.id, null, {
      announcement_id: row.id,
      before: { title: before.title, message: before.message },
      after: { title: row.title, message: row.message },
    });
    return row;
  });
}

/**
 * Publishes or withdraws an announcement.
 *
 * Withdrawing hides it from residents without deleting it, so what was once
 * published stays on record.
 */
export async function setAnnouncementStatus(input: {
  actor: AuthenticatedUser;
  announcementId: number;
  isActive: boolean;
}): Promise<AnnouncementRow> {
  if (typeof input.isActive !== "boolean") {
    throw validationFailed("Valid id and is_active are required.", {
      is_active: "Choose whether this announcement is published.",
    });
  }

  return withTransaction(async (client) => {
    const row = await notifications.updateAnnouncement(client, input.announcementId, {
      isActive: input.isActive,
    });
    if (!row) throw notFound("Announcement not found.");

    await audit.recordAudit(
      client,
      input.isActive ? "announcement_published" : "announcement_withdrawn",
      input.actor.id,
      null,
      { announcement_id: row.id, title: row.title },
    );
    return row;
  });
}
