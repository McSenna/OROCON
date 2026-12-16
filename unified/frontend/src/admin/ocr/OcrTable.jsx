/**
 * OroConnect — OCR scan table (admin).
 *
 * Columns mirror the OCR Analytics target: # / Date & Time / ID Type /
 * Confidence / Processing Time / Status / Actions.
 *
 * Confidence is the real backend category (high/medium/low) — never a
 * fabricated numeric percentage.
 */
import { FiMoreVertical } from 'react-icons/fi'
import { useIdentityPolicyRestriction } from '../../components/IdentityPolicyContext.jsx'

function fmtWhen(iso) {
  if (!iso) return '—'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return '—'
  const date = d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
  const time = d.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' })
  return { date, time }
}

function confBadge(conf) {
  const c = String(conf || '').toLowerCase()
  if (c === 'high') return 'bg-green-100 text-green-700'
  if (c === 'medium') return 'bg-amber-100 text-amber-800'
  return 'bg-red-100 text-red-600'
}

function confLabel(conf) {
  const c = String(conf || '').toLowerCase()
  if (c === 'high') return 'High'
  if (c === 'medium') return 'Medium'
  return 'Low'
}

function statusBadge(status) {
  const s = String(status || '').toLowerCase()
  if (s === 'success') return 'bg-green-100 text-green-700'
  if (s === 'failed') return 'bg-red-100 text-red-600'
  return 'bg-blue-100 text-blue-700'
}

export default function OcrTable({ rows, loading, emptyText = 'No OCR scan data for this period.', onRowClick }) {
  const restricted = useIdentityPolicyRestriction()
  const safeRows = restricted || !Array.isArray(rows) ? [] : rows
  if (loading) {
    return (
      <div className="space-y-2 py-2" aria-label="Loading scans">
        {Array.from({ length: 4 }).map((_, i) => (
          <div key={i} className="h-10 animate-pulse rounded-lg bg-slate-100" />
        ))}
      </div>
    )
  }



  const clickable = typeof onRowClick === 'function'

  return (
    <div className="-mx-1 overflow-x-auto px-1">
      <table className="w-full min-w-[760px] border-collapse text-left text-sm">
        <thead>
          <tr className="text-xs text-slate-500">
            <th className="rounded-l-lg bg-slate-50 px-3 py-2.5 font-semibold">#</th>
            <th className="bg-slate-50 px-3 py-2.5 font-semibold">Date &amp; Time</th>
            <th className="bg-slate-50 px-3 py-2.5 font-semibold">ID Type</th>
            <th className="bg-slate-50 px-3 py-2.5 font-semibold">Confidence</th>
            <th className="bg-slate-50 px-3 py-2.5 font-semibold">Processing Time</th>
            <th className="bg-slate-50 px-3 py-2.5 font-semibold">Status</th>
            <th className="rounded-r-lg bg-slate-50 px-3 py-2.5 font-semibold">Actions</th>
          </tr>
        </thead>
        <tbody>
          {!safeRows.length && <tr><td colSpan={7} className="py-8 text-center text-slate-500">{restricted ? 'Extraction history is restricted; no records were queried.' : emptyText}</td></tr>}
          {safeRows.map((r, i) => {
            const when = fmtWhen(r.created_at)
            return (
              <tr
                key={r.id ?? i}
                onClick={() => clickable && onRowClick(r.id)}
                className={`border-b border-slate-100 text-navy-800 last:border-0 ${
                  clickable ? 'cursor-pointer hover:bg-slate-50' : ''
                }`}
              >
                <td className="px-3 py-3 text-slate-500">{i + 1}</td>
                <td className="whitespace-nowrap px-3 py-3">
                  {when === '—' ? (
                    <span className="text-slate-400">—</span>
                  ) : (
                    <span>
                      <span className="block text-[13px] text-navy-800">{when.date}</span>
                      <span className="block text-xs text-slate-500">{when.time}</span>
                    </span>
                  )}
                </td>
                <td className="whitespace-nowrap px-3 py-3 text-[13px] text-slate-600">{r.id_type || '—'}</td>
                <td className="whitespace-nowrap px-3 py-3">
                  <span className={`inline-flex rounded-md px-2.5 py-1 text-xs font-semibold ${confBadge(r.confidence)}`}>
                    {confLabel(r.confidence)}
                  </span>
                </td>
                <td className="whitespace-nowrap px-3 py-3 text-[13px] tabular-nums text-slate-600">
                  {r.processing_time_ms != null ? `${r.processing_time_ms} ms` : '—'}
                </td>
                <td className="whitespace-nowrap px-3 py-3">
                  <span className={`inline-flex rounded-md px-2.5 py-1 text-xs font-semibold capitalize ${statusBadge(r.status)}`}>
                    {r.status || '—'}
                  </span>
                </td>
                <td className="whitespace-nowrap px-3 py-3" onClick={(e) => e.stopPropagation()}>
                  <span className="inline-flex items-center gap-1">
                    <button
                      type="button"
                      onClick={() => clickable && onRowClick(r.id)}
                      className="rounded-md border border-blue-200 px-3 py-1 text-xs font-semibold text-blue-600 transition hover:bg-blue-50"
                    >
                      View
                    </button>
                    <button
                      type="button"
                      onClick={() => clickable && onRowClick(r.id)}
                      aria-label="More actions"
                      title="Open scan detail"
                      className="rounded-md p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                    >
                      <FiMoreVertical className="h-4 w-4" aria-hidden />
                    </button>
                  </span>
                </td>
              </tr>
            )
          })}
        </tbody>
      </table>
    </div>
  )
}
