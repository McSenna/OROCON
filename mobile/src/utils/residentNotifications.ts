/** Contract of GET /notifications/my: session-owned messages, at most 50.
 * Read state and request destinations are not part of this API.
 */
export type ResidentNotification = {
  id: number;
  title: string;
  message: string;
  created_at: string;
};

export const RESIDENT_NOTIFICATION_LIMIT = 50;

function timestamp(value: string): number {
  // MariaDB's timezone-less datetime format is also understood on Hermes.
  const parsed = Date.parse(value.trim().replace(' ', 'T'));
  return Number.isFinite(parsed) ? parsed : 0;
}

/** Copy only supported display fields; never infer routes from message text. */
export function residentNotificationRows(response: unknown): ResidentNotification[] {
  const body = response as { success?: unknown; data?: { notifications?: unknown } } | null;
  const rows = body?.data?.notifications;
  if (body?.success !== true || !Array.isArray(rows) || rows.length > RESIDENT_NOTIFICATION_LIMIT) {
    throw new Error('Notifications could not be loaded.');
  }
  const seen = new Set<number>();
  return rows.map((value: unknown) => {
    if (value === null || typeof value !== 'object') throw new Error('Invalid notification.');
    const row = value as Record<string, unknown>;
    const id = typeof row.id === 'number' ? row.id
      : typeof row.id === 'string' && /^\d+$/.test(row.id) ? Number(row.id) : NaN;
    if (!Number.isSafeInteger(id) || id < 1 || seen.has(id)
      || typeof row.title !== 'string' || typeof row.message !== 'string' || typeof row.created_at !== 'string') {
      throw new Error('Invalid notification.');
    }
    seen.add(id);
    return { id, title: row.title, message: row.message, created_at: row.created_at };
  }).sort((a, b) => timestamp(b.created_at) - timestamp(a.created_at) || b.id - a.id);
}

export function notificationWhen(value: string): string {
  if (!value.trim() || !Number.isFinite(Date.parse(value.trim().replace(' ', 'T')))) return 'Date unavailable';
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' })
    .format(new Date(value.trim().replace(' ', 'T')));
}
