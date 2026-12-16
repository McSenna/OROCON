export type ResidentProfileBundle = {
  user: Record<string, unknown>;
  resident?: Record<string, unknown> | null;
  latest_ocr?: Record<string, unknown> | null;
  latest_face?: Record<string, unknown> | null;
  identity_assurance?: string | null;
  resident_access_restricted?: boolean;
  timeline?: { event_title?: string; event_description?: string; created_at?: string }[];
};

const isRecord = (value: unknown): value is Record<string, unknown> =>
  value !== null && typeof value === 'object' && !Array.isArray(value);

/** Apply the PHP profile ownership contract to online responses and cached bundles. */
export function ownedProfileBundle(value: unknown, userId: number): ResidentProfileBundle | null {
  if (!isRecord(value) || !isRecord(value.user) || !Number.isSafeInteger(userId) || userId < 1
    || Number(value.user.id) !== userId) return null;
  for (const key of ['resident', 'latest_ocr', 'latest_face']) {
    if (value[key] != null && !isRecord(value[key])) return null;
  }
  if (value.timeline !== undefined && (!Array.isArray(value.timeline) || !value.timeline.every((event) =>
    isRecord(event) && ['event_title', 'event_description', 'created_at'].every((key) => event[key] == null || typeof event[key] === 'string')))) return null;
  return value as ResidentProfileBundle;
}
