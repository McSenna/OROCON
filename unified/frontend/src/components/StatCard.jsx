/**
 * Compact KPI card — horizontal icon tile + navy label + bold value.
 * Props preserved: label, value, subtle, icon, tone.
 */
import { useIdentityPolicyRestriction } from './IdentityPolicyContext.jsx'
const TONES = {
  blue: 'bg-blue-100 text-blue-700',
  gold: 'bg-amber-100 text-amber-700',
  red: 'bg-red-100 text-red-600',
  green: 'bg-green-100 text-green-700',
  navy: 'bg-navy-800 text-white',
  purple: 'bg-violet-100 text-violet-700',
  slate: 'bg-slate-100 text-navy-800',
}

export default function StatCard({ label, value, subtle, icon: Icon, tone = 'slate', subtleTone }) {
  const restricted = useIdentityPolicyRestriction()
  return (
    <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3.5 shadow-soft">
      {Icon ? (
        <span
          className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-lg ${TONES[tone] ?? TONES.slate}`}
          aria-hidden
        >
          <Icon className="h-5 w-5" />
        </span>
      ) : null}
      <div className="min-w-0">
        <p className="text-[13px] font-medium text-navy-800">{label}</p>
        <p className="text-[26px] font-bold leading-tight tracking-tight text-navy-900">{restricted ? '—' : value}</p>
        {restricted || subtle ? <p className={`text-xs ${subtleTone ?? 'text-slate-500'}`}>{restricted ? 'Unavailable pending authorization' : subtle}</p> : null}
      </div>
    </div>
  )
}
