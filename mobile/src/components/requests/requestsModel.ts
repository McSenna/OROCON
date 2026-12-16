import type { ComponentProps } from 'react'
import type { Ionicons } from '@expo/vector-icons'

import type { Appointment } from '@/src/types/appointment'
import type { Complaint } from '@/src/types/complaint'
import type { DocumentRequest } from '@/src/types/document'

export type RequestKind = 'documents' | 'appointments' | 'complaints'
export type RequestFilter = 'all' | RequestKind
export type IonIconName = ComponentProps<typeof Ionicons>['name']

export type UnifiedRequest =
  | { kind: 'documents'; id: number; title: string; status: string; dateLabel: string; sortKey: number; icon: IonIconName; ref: DocumentRequest }
  | { kind: 'appointments'; id: number; title: string; status: string; dateLabel: string; sortKey: number; icon: IonIconName; ref: Appointment }
  | { kind: 'complaints'; id: number; title: string; status: string; dateLabel: string; sortKey: number; icon: IonIconName; ref: Complaint }

const MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

/** "2026-09-18" -> "Sep 18, 2026". Passes through values it cannot parse. */
export function formatShortDate(value?: string | null): string | null {
  if (!value) return null
  const trimmed = String(value).trim()
  const ymd = /^(\d{4})-(\d{2})-(\d{2})/.exec(trimmed)
  if (ymd) {
    const m = parseInt(ymd[2], 10)
    const d = parseInt(ymd[3], 10)
    if (m >= 1 && m <= 12 && d >= 1 && d <= 31) {
      return `${MONTHS_SHORT[m - 1]} ${d}, ${ymd[1]}`
    }
    return null
  }
  const d = new Date(trimmed)
  if (!Number.isNaN(d.getTime())) {
    return `${MONTHS_SHORT[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}`
  }
  return null
}

/** "08:00" / "08:00:00" -> "8:00 AM". Passes through values it cannot parse. */
export function formatTime12h(value?: string | null): string | null {
  if (!value) return null
  const match = /^(\d{1,2}):(\d{2})/.exec(String(value).trim())
  if (!match) return null
  let h = parseInt(match[1], 10)
  const min = match[2]
  if (h < 0 || h > 23) return null
  const suffix = h < 12 ? 'AM' : 'PM'
  h = h % 12
  if (h === 0) h = 12
  return `${h}:${min} ${suffix}`
}

function sortKeyOf(iso?: string): number {
  if (!iso) return Number.NEGATIVE_INFINITY
  const t = new Date(String(iso)).getTime()
  return Number.isNaN(t) ? Number.NEGATIVE_INFINITY : t
}

function statusOf(status: unknown): string {
  return String(status ?? '').toLowerCase().trim()
}

const PENDING_STATUSES = new Set(['pending', 'processing', 'in_progress'])
// Successful/processed bucket (matches existing product semantics: admin dashboard
// APPROVED set + mobile success badge variant). `approved` and `ready_for_release`
// still require a visit/pickup, so the resident-facing label is "Processed", not "Completed".
const PROCESSED_STATUSES = new Set(['approved', 'completed', 'resolved', 'ready', 'ready_for_release', 'ready_for_pickup', 'released'])

export function isPendingStatus(status: unknown): boolean {
  return PENDING_STATUSES.has(statusOf(status))
}

export function isProcessedStatus(status: unknown): boolean {
  return PROCESSED_STATUSES.has(statusOf(status))
}

export function buildUnifiedRequests(
  docs: DocumentRequest[],
  appointments: Appointment[],
  complaints: Complaint[]
): UnifiedRequest[] {
  const items: UnifiedRequest[] = [
    ...docs.map((item): UnifiedRequest => ({
      kind: 'documents',
      id: item.id,
      title: item.document_type,
      status: String(item.status ?? ''),
      dateLabel: formatShortDate(item.created_at) ?? 'Date unavailable',
      sortKey: sortKeyOf(item.created_at),
      icon: 'document-text-outline',
      ref: item,
    })),
    ...appointments.map((item): UnifiedRequest => {
      const date = formatShortDate(item.appointment_date)
      const start = formatTime12h(item.start_time)
      const end = formatTime12h(item.end_time)
      const time = start && end ? `${start} – ${end}` : start ?? 'Time to be assigned'
      return {
        kind: 'appointments',
        id: item.id,
        title: 'Barangay Appointment',
        status: String(item.status ?? ''),
        dateLabel: date ? `${date} • ${time}` : time,
        sortKey: sortKeyOf(item.created_at),
        icon: 'calendar-outline',
        ref: item,
      }
    }),
    ...complaints.map((item): UnifiedRequest => ({
      kind: 'complaints',
      id: item.id,
      title: item.category || 'Complaint',
      status: String(item.status ?? ''),
      dateLabel: formatShortDate(item.created_at) ? `Complaint • ${formatShortDate(item.created_at)}` : 'Complaint',
      sortKey: sortKeyOf(item.created_at),
      icon: 'alert-circle-outline',
      ref: item,
    })),
  ]
  // Newest first by real created timestamps; items without usable dates keep fetch order at the end.
  return items.sort((a, b) => b.sortKey - a.sortKey)
}

export function summarizeRequests(items: UnifiedRequest[]): { total: number; pending: number; processed: number } {
  return {
    total: items.length,
    pending: items.filter((item) => isPendingStatus(item.status)).length,
    // rejected/cancelled stay in Total only — never counted as processed.
    processed: items.filter((item) => isProcessedStatus(item.status)).length,
  }
}
