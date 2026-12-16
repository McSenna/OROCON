export type ResidentBadges = {
  docsPending: number
  complaintsUpdates: number
  verificationAlerts: number
}

type BadgeRow = { status?: unknown; response?: unknown; user_id?: number }

export function emptyResidentBadges(): ResidentBadges {
  return { docsPending: 0, complaintsUpdates: 0, verificationAlerts: 0 }
}

export function countResidentBadges(
  documents: BadgeRow[],
  complaints: BadgeRow[],
  verificationStatus?: string
): ResidentBadges {
  return {
    docsPending: documents.filter(row => row.status === 'pending' || row.status === 'in_progress').length,
    // Existing policy counts administrator replies, including terminal complaints.
    // This value is currently not rendered as a complaint tab badge.
    complaintsUpdates: complaints.filter(row =>
      ['received','under_review','closed','pending', 'in_progress', 'resolved', 'rejected'].includes(String(row.status)) && Boolean(row.response)
    ).length,
    verificationAlerts: verificationStatus === 'verified' ? 0 : 1,
  }
}

type BadgeSource = {
  documents: BadgeRow[]
  complaints: BadgeRow[]
}

/** One controller belongs to exactly one mounted account/session scope. */
export function createResidentBadgeController(
  scope: { userId?: number; sessionEpoch: number },
  load: () => Promise<BadgeSource>,
  verificationStatus?: string
) {
  let badges = emptyResidentBadges()
  let active = false
  let generation = 0
  const listeners = new Set<(value: ResidentBadges) => void>()
  const publish = (value: ResidentBadges) => {
    badges = value
    listeners.forEach(listener => listener(value))
  }
  const refresh = async () => {
    if (!active) return
    const request = ++generation
    try {
      const source = await load()
      if (active && request === generation) {
        publish(countResidentBadges(source.documents, source.complaints, verificationStatus))
      }
    } catch {
      if (active && request === generation) publish(emptyResidentBadges())
    }
  }
  return {
    scope,
    snapshot: () => badges,
    subscribe(listener: (value: ResidentBadges) => void) {
      listeners.add(listener)
      return () => { listeners.delete(listener) }
    },
    refresh,
    focus() { active = true; void refresh() },
    blur() { active = false; generation++ },
  }
}
