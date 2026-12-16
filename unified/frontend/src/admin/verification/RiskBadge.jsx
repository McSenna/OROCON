/**
 * Operational risk indicator for the verification review queue.
 * Light soft-pill style matching StatusBadge (dot + tint).
 */
const CFG = {
  low_risk: { label: 'Low', className: 'bg-green-50 text-green-700 ring-green-200', dot: 'bg-green-500' },
  medium_risk: { label: 'Medium', className: 'bg-amber-50 text-amber-800 ring-amber-200', dot: 'bg-amber-500' },
  high_risk: { label: 'High', className: 'bg-red-50 text-red-700 ring-red-200', dot: 'bg-red-500' },
}

export default function RiskBadge({ level }) {
  const key = String(level ?? 'medium_risk').toLowerCase()
  const cfg = CFG[key] ?? CFG.medium_risk

  return (
    <span
      className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${cfg.className}`}
    >
      <span className={`h-1.5 w-1.5 rounded-full ${cfg.dot}`} aria-hidden />
      {cfg.label}
    </span>
  )
}
