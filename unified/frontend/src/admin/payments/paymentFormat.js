/**
 * Display helpers for the Fees & Payment Records overview. Amounts arrive as
 * integer centavos from the server; they are only formatted here, never
 * computed into a payment amount.
 */
const peso = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2 })

/** Server payment states (AdministrativeAnalytics::paymentStateSql). */
export const PAYMENT_STATUSES = [
  { value: 'paid', label: 'Paid', tone: 'green' },
  { value: 'unpaid', label: 'Unpaid', tone: 'red' },
  { value: 'free', label: 'Not Required', tone: 'blue' },
  { value: 'refunded', label: 'Refunded', tone: 'amber' },
  { value: 'voided', label: 'Voided', tone: 'slate' },
  { value: 'unknown', label: 'Fee not configured', tone: 'slate' },
  { value: 'not_due', label: 'Not due (rejected)', tone: 'slate' },
]

export const DATE_PRESETS = [
  { value: 'today', label: 'Today' },
  { value: 'week', label: 'This Week' },
  { value: 'month', label: 'This Month' },
  { value: 'year', label: 'This Year' },
]

export const PAGE_SIZES = [10, 25, 50, 100]

export function formatCentavos(centavos) {
  return Number.isSafeInteger(centavos) ? peso.format(centavos / 100) : '—'
}

/** Official fee display: null = not configured (never implied free). */
export function formatFee(centavos) {
  if (centavos == null) return 'Not configured'
  return centavos === 0 ? 'FREE' : formatCentavos(centavos)
}

/** Stored timestamps are UTC (gmdate); show them in Asia/Manila. */
export function formatWhen(value) {
  if (!value) return '—'
  const raw = String(value)
  const date = new Date(/[zZ]|[+-]\d\d:?\d\d$/.test(raw) ? raw : `${raw.replace(' ', 'T')}Z`)
  if (Number.isNaN(date.getTime())) return raw
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Manila' }).format(date)
}

export function statusInfo(status) {
  return PAYMENT_STATUSES.find((s) => s.value === status) ?? { value: status, label: String(status || 'Unknown'), tone: 'slate' }
}

export function methodFor(row) {
  if (row.payment_status === 'free') return 'N/A'
  if (row.receipt_number) return 'Recorded payment'
  return row.payment_status === 'unpaid' ? 'Pay upon pickup' : '—'
}

function manilaDate(date) {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).format(date)
}

/** Inclusive range for a preset in Asia/Manila (server requires a bounded range). */
export function presetRange(preset, now = new Date()) {
  const today = manilaDate(now)
  const [y, m, d] = today.split('-').map(Number)
  if (preset === 'today') return { from: today, through: today }
  if (preset === 'month') return { from: `${today.slice(0, 7)}-01`, through: today }
  if (preset === 'year') return { from: `${y}-01-01`, through: today }
  const local = new Date(Date.UTC(y, m - 1, d))
  local.setUTCDate(local.getUTCDate() - ((local.getUTCDay() + 6) % 7)) // Monday-start week
  return { from: local.toISOString().slice(0, 10), through: today }
}

export function apiError(error, fallback) {
  return error?.response?.data?.message || error?.message || fallback
}
