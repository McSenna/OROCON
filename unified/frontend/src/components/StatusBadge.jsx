/**
 * Light status badge — dot + tinted pill.
 * Green success, red error, amber pending, blue info, slate neutral.
 */
function normalizeStatus(status) {
  return String(status ?? '').toLowerCase().trim()
}

function palette(status) {
  const s = normalizeStatus(status)
  if (['pending', 'received', 'under_review'].includes(s)) return 'bg-amber-50 text-amber-800 ring-amber-200 dot:bg-amber-500'
  if (['processing', 'in_progress', 'auto_approved'].includes(s)) return 'bg-blue-50 text-blue-700 ring-blue-200 dot:bg-blue-500'
  if (['ready', 'completed', 'resolved', 'verified', 'manually_approved', 'ready_for_release', 'ready_for_pickup', 'released', 'active', 'approved'].includes(s))
    return 'bg-green-50 text-green-700 ring-green-200 dot:bg-green-500'
  if (['cancelled', 'rejected', 'failed', 'manually_rejected', 'inactive', 'suspended'].includes(s))
    return 'bg-red-50 text-red-700 ring-red-200 dot:bg-red-500'
  return 'bg-slate-100 text-slate-600 ring-slate-200 dot:bg-slate-400'
}

const TONE_CLASSES = {
  amber: 'bg-amber-50 text-amber-800 ring-amber-200 dot:bg-amber-500',
  blue: 'bg-blue-50 text-blue-700 ring-blue-200 dot:bg-blue-500',
  green: 'bg-green-50 text-green-700 ring-green-200 dot:bg-green-500',
  red: 'bg-red-50 text-red-700 ring-red-200 dot:bg-red-500',
  slate: 'bg-slate-100 text-slate-600 ring-slate-200 dot:bg-slate-400',
}

export default function StatusBadge({ status, className = '', tone }) {
  const labels = { ready_for_pickup: 'Ready for Pickup', released: 'Released', ready_for_release: 'Ready for Release', auto_approved: 'Auto Approved', suspended: 'Suspended' }
  const normalized = normalizeStatus(status)
  const label = labels[normalized] || String(status ?? 'unknown').replaceAll('_', ' ')
  const resolved = (tone && TONE_CLASSES[tone]) || palette(status)
  const dotColor = (resolved.match(/dot:bg-\S+/)?.[0] ?? 'dot:bg-slate-400').replace('dot:', '')
  return (
    <span
      className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold capitalize ring-1 ring-inset ${resolved} ${className}`.trim()}
    >
      <span className={`h-1.5 w-1.5 rounded-full ${dotColor}`} aria-hidden />
      {label}
    </span>
  )
}
