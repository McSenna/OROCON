/**
 * OroConnect — identity verification submissions (admin table + operational actions).
 */
import { useMemo, useState } from 'react'
import api from '../../api/axios.js'
import StatusBadge from '../../components/StatusBadge.jsx'
import RiskBadge from './RiskBadge.jsx'
import { VerificationReviewDialogs } from './VerificationReviewDialogs.jsx'

function fmtWhen(iso) {
  if (!iso) return '—'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return '—'
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(d)
}

function residentLabel(row) {
  const name = row?.user_name || row?.user_email
  if (name) return name
  if (row?.user_id) return `User #${row.user_id}`
  return '—'
}

function canManualReview(status) {
  const s = String(status ?? '').toLowerCase()
  return ['pending', 'under_review', 'failed'].includes(s)
}

function canBeginReview(status) {
  return String(status ?? '').toLowerCase() === 'pending'
}

function canApproveMasterlist(row) {
  return ['no_match', 'possible_match'].includes(String(row?.masterlist_match_status || 'no_match').toLowerCase())
}

function ConfidenceBar({ value }) {
  const v = Math.max(0, Math.min(100, Number(value ?? 0)))
  const color = v >= 90 ? 'bg-emerald-500' : v >= 80 ? 'bg-amber-500' : 'bg-red-500'
  return (
    <div className="w-28">
      <div className="h-2 w-full overflow-hidden rounded-full bg-[#0A1628]">
        <div className={`h-2 rounded-full ${color}`} style={{ width: `${v}%` }} />
      </div>
      <p className="mt-1 text-xs tabular-nums text-[#8A9BB5]">{v > 0 ? `${v}%` : 'Not assessed'}</p>
    </div>
  )
}

export default function VerificationTable({ rows, loading, onOpen, onRefresh }) {
  const [banner, setBanner] = useState('')
  const [dialog, setDialog] = useState({ open: false, mode: 'approve', id: null })

  const eligibleCount = useMemo(() => rows?.filter((r) => canManualReview(r.verification_status)).length ?? 0, [rows])

  async function beginReview(id) {
    setBanner('')
    try {
      const res = await api.post('/face/review/begin', { verification_id: id })
      if (!res.data?.success) throw new Error(res.data?.message || 'Could not update status.')
      setBanner('Marked as under review.')
      await onRefresh?.()
    } catch (e) {
      setBanner(e.response?.data?.message || e.message || 'Failed.')
    }
  }

  if (loading) {
    return (
      <div className="rounded-xl border border-[rgba(200,146,42,0.15)] bg-[#0A1628]/60 p-8 text-center text-sm text-[#8A9BB5]">
        Loading verification logs…
      </div>
    )
  }

  if (!rows?.length) {
    return (
      <div className="rounded-xl border border-[rgba(200,146,42,0.15)] bg-[#0A1628]/60 p-8 text-center text-sm text-[#8A9BB5]">
        No verification attempts yet.
      </div>
    )
  }

  return (
    <div className="space-y-3">
      {banner ? (
        <div className="rounded-xl border border-[rgba(200,146,42,0.25)] bg-[#0F2040] px-4 py-3 text-sm text-[#F0EAD6]">
          {banner}
        </div>
      ) : null}

      <div className="overflow-hidden rounded-xl border border-[rgba(200,146,42,0.15)] bg-[#0A1628]/40">
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[rgba(200,146,42,0.12)] px-4 py-2 text-xs text-[#8A9BB5]">
          <span>
            Queue-eligible rows (pending / under review / failed):{' '}
            <span className="font-semibold text-[#C8922A]">{eligibleCount}</span>
          </span>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full divide-y divide-[rgba(200,146,42,0.12)] text-left text-sm">
            <thead className="bg-[#0F2040]/80 text-xs uppercase tracking-wide text-[#8A9BB5]">
              <tr>
                <th className="px-4 py-3 font-medium">Resident</th>
                <th className="px-4 py-3 font-medium">Face assessment</th>
                <th className="px-4 py-3 font-medium">Risk</th>
                <th className="px-4 py-3 font-medium">Capture check</th>
                <th className="px-4 py-3 font-medium">Failure</th>
                <th className="px-4 py-3 font-medium">Status</th>
                <th className="px-4 py-3 font-medium">Timestamp</th>
                <th className="px-4 py-3 font-medium text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[rgba(200,146,42,0.08)] text-[#F0EAD6]">
              {rows.map((r) => (
                <tr key={r.id} className="hover:bg-[#0F2040]/40">
                  <td className="px-4 py-3">
                    <div className="font-medium">{residentLabel(r)}</div>
                    {r.user_email ? <div className="text-xs text-[#8A9BB5]">{r.user_email}</div> : null}
                    <div className="mt-1 text-[11px] font-semibold text-[#8A9BB5]">
                      Masterlist: {String(r.masterlist_match_status || 'no_match').replaceAll('_', ' ')}
                    </div>
                  </td>
                  <td className="px-4 py-3">
                    <ConfidenceBar value={r.match_confidence} />
                  </td>
                  <td className="px-4 py-3">
                    <RiskBadge level={r.risk_level} />
                  </td>
                  <td className="px-4 py-3">
                    {Number(r.liveness_passed) === 1 ? (
                      <span className="text-emerald-400">User completed</span>
                    ) : (
                      <span className="text-[#8A9BB5]">Not indicated</span>
                    )}
                  </td>
                  <td className="px-4 py-3 text-xs text-[#8A9BB5]">{r.failure_reason || '—'}</td>
                  <td className="px-4 py-3">
                    <StatusBadge status={r.verification_status} />
                  </td>
                  <td className="px-4 py-3 text-xs text-[#8A9BB5]">{fmtWhen(r.created_at)}</td>
                  <td className="px-4 py-3 text-right">
                    <div className="flex flex-wrap justify-end gap-2">
                      <button
                        type="button"
                        onClick={() => onOpen?.(r.id)}
                        className="rounded-lg border border-[rgba(200,146,42,0.35)] px-3 py-1.5 text-xs font-medium text-[#C8922A] transition hover:bg-[#C8922A]/10"
                      >
                        View
                      </button>
                      {canBeginReview(r.verification_status) ? (
                        <button
                          type="button"
                          onClick={() => void beginReview(r.id)}
                          className="rounded-lg border border-amber-500/40 px-3 py-1.5 text-xs font-medium text-amber-200 transition hover:bg-amber-500/10"
                        >
                          Begin review
                        </button>
                      ) : null}
                      {canManualReview(r.verification_status) ? (
                        <>
                          <button
                            type="button"
                            disabled={!canApproveMasterlist(r)}
                            onClick={() => setDialog({ open: true, mode: 'approve', id: r.id, blocked: !canApproveMasterlist(r) })}
                            title={!canApproveMasterlist(r) ? 'Resolve the masterlist identity before approval.' : undefined}
                            className="rounded-lg bg-emerald-600/90 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-600 disabled:cursor-not-allowed disabled:opacity-40"
                          >
                            {canApproveMasterlist(r) ? 'Approve' : 'Approval blocked'}
                          </button>
                          <button
                            type="button"
                            onClick={() => setDialog({ open: true, mode: 'reject', id: r.id })}
                            className="rounded-lg bg-red-600/90 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-600"
                          >
                            Reject
                          </button>
                        </>
                      ) : null}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      <VerificationReviewDialogs
        open={dialog.open}
        mode={dialog.mode}
        verificationId={dialog.id}
        approvalBlocked={dialog.blocked}
        onClose={() => setDialog({ open: false, mode: 'approve', id: null })}
        onSuccess={async () => {
          setBanner(dialog.mode === 'approve' ? 'Verification approved.' : 'Verification rejected.')
          await onRefresh?.()
        }}
      />
    </div>
  )
}
