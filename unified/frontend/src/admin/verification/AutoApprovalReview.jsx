/**
 * OroConnect — disputed automatic-approval review (minimal admin controls).
 *
 * Lists masterlist-based automatic approvals with account suspension state.
 * Suspension freezes the account immediately but never unlinks the resident;
 * reinstatement requires an explicit authorized action with a reason.
 * Read-only list + two reason-gated actions; manual review flows untouched.
 */
import { useCallback, useEffect, useRef, useState } from 'react'
import api from '../../api/axios.js'
import { useIdentityPolicyRestriction } from '../../components/IdentityPolicyContext.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import VerificationDetailModal from './VerificationDetailModal.jsx'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function residentName(row) {
  return [row?.first_name, row?.middle_name, row?.last_name, row?.suffix].filter(Boolean).join(' ') || '—'
}

export default function AutoApprovalReview() {
  const identityRestricted = useIdentityPolicyRestriction()
  const [rows, setRows] = useState([])
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [actionId, setActionId] = useState(null)
  const [actionKind, setActionKind] = useState(null)
  const [actionResidentId, setActionResidentId] = useState(null)
  const [reason, setReason] = useState('')
  const [actionError, setActionError] = useState('')
  const [busy, setBusy] = useState(false)
  const [detailLogId, setDetailLogId] = useState(null)
  const active = useRef(false)
  const actionGeneration = useRef(0)
  const loadGeneration = useRef(0)
  const pending = useRef(new Set())

  const load = useCallback(async () => {
    if (identityRestricted) { setLoading(false); setRows([]); return }
    const generation = ++loadGeneration.current
    const current = () => active.current && generation === loadGeneration.current
    setLoading(true)
    setError('')
    try {
      const res = await api.get('/admin/auto-approvals')
      if (!current()) return
      if (!res.data?.success) throw new Error(res.data?.message || 'Could not load automatic approvals.')
      if (!Array.isArray(res.data?.data?.approvals)) throw new Error('Could not load automatic approvals. Invalid response.')
      setRows(res.data.data.approvals)
    } catch (e) {
      if (!current()) return
      setError(errMsg(e))
      setRows([])
    } finally {
      if (current()) setLoading(false)
    }
  }, [identityRestricted])

  useEffect(() => {
    active.current = true
    load()
    return () => {
      active.current = false
      loadGeneration.current += 1
      actionGeneration.current += 1
    }
  }, [load])

  const openAction = (userId, kind, residentId = null) => {
    actionGeneration.current += 1
    setBusy(false)
    setActionId(userId)
    setActionKind(kind)
    setActionResidentId(residentId)
    setReason('')
    setActionError('')
  }

  const submitAction = async () => {
    if (!active.current || !actionId || !actionKind || pending.current.has(String(actionId))) return
    if (!reason.trim()) {
      setActionError('A reason is required.')
      return
    }
    const originId = actionId
    const generation = actionGeneration.current
    const current = () => active.current && generation === actionGeneration.current
    pending.current.add(String(originId))
    setBusy(true)
    setActionError('')
    try {
      const path =
        actionKind === 'suspend'
          ? '/admin/auto-approval/suspend'
          : actionKind === 'reinstate'
            ? '/admin/auto-approval/reinstate'
            : '/admin/auto-approval/release'
      const payload =
        actionKind === 'release'
          ? { user_id: actionId, resident_id: actionResidentId, reason: reason.trim() }
          : { user_id: actionId, reason: reason.trim() }
      const res = await api.post(path, payload)
      if (!current()) return
      if (!res.data?.success) throw new Error(res.data?.message || 'Action failed.')
      setActionId(null)
      setActionKind(null)
      setActionResidentId(null)
      setReason('')
      await load()
    } catch (e) {
      if (current()) setActionError(errMsg(e))
    } finally {
      pending.current.delete(String(originId))
      if (current()) setBusy(false)
    }
  }

  return (
    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <div className="flex items-center justify-between">
        <div>
          <h2 className="text-lg font-semibold text-slate-900">Automatic masterlist approvals</h2>
          <p className="mt-1 text-sm text-slate-500">
            Name-match approvals only — never ID, biometric, or liveness proof. Suspension freezes the
            account; the resident link and history stay intact for review.
          </p>
        </div>
        <button
          type="button"
          onClick={load}
          disabled={loading}
          className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50 disabled:opacity-60"
        >
          Refresh
        </button>
      </div>

      {loading ? (
        <p className="mt-4 text-sm text-slate-500">Loading…</p>
      ) : error ? (
        <p className="mt-4 text-sm text-red-600">{error}</p>
      ) : rows.length === 0 ? (
        <p className="mt-4 text-sm text-slate-500">{identityRestricted ? 'Review records are restricted; no records were queried.' : 'No automatic approvals on file.'}</p>
      ) : (
        <ul className="mt-4 space-y-3">
          {rows.map((row) => {
            const suspended = String(row?.account_status || '').toLowerCase() === 'suspended'
            const open = actionId === row?.user_id
            return (
              <li key={row?.verification_log_id ?? row?.user_id} className="rounded-xl border border-slate-200 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p className="text-sm font-semibold text-slate-900">{row?.user_name || '—'}</p>
                    <p className="text-xs text-slate-500">{row?.user_email || '—'}</p>
                    <p className="mt-1 text-xs text-slate-500">
                      Linked resident: {residentName(row)}
                      {row?.resident_purok ? ` · ${row.resident_purok}` : ''}
                    </p>
                  </div>
                  <div className="flex items-center gap-2">
                    <StatusBadge status="auto_approved" />
                    <StatusBadge status={row?.account_status} />
                  </div>
                </div>
                <div className="mt-3 flex flex-wrap gap-2">
                  <button
                    type="button"
                    onClick={() => setDetailLogId(row?.verification_log_id)}
                    className="rounded-lg border border-slate-200 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-50"
                  >
                    View method &amp; history
                  </button>
                  {suspended ? (
                    <button
                      type="button"
                      onClick={() => openAction(row?.user_id, 'reinstate')}
                      className="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"
                    >
                      Reinstate…
                    </button>
                  ) : (
                    <button
                      type="button"
                      onClick={() => openAction(row?.user_id, 'suspend')}
                      className="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-700"
                    >
                      Suspend…
                    </button>
                  )}
                  {suspended && row?.resident_id ? (
                    <button
                      type="button"
                      onClick={() => openAction(row?.user_id, 'release', row?.resident_id)}
                      className="rounded-lg border border-red-300 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50"
                    >
                      Release disputed link…
                    </button>
                  ) : null}
                </div>
                {open ? (
                  <div className="mt-3 rounded-lg bg-slate-50 p-3">
                    <label className="text-xs font-medium text-slate-700" htmlFor={`auto-reason-${row?.user_id}`}>
                      {actionKind === 'suspend'
                        ? 'Suspension reason (required)'
                        : actionKind === 'release'
                          ? 'Release reason (required)'
                          : 'Reinstatement reason (required)'}
                    </label>
                    <textarea
                      id={`auto-reason-${row?.user_id}`}
                      value={reason}
                      onChange={(e) => setReason(e.target.value)}
                      rows={2}
                      className="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm"
                      placeholder={actionKind === 'suspend' ? 'Why is this claim disputed?' : 'What did the review confirm?'}
                    />
                    {actionKind === 'release' ? (
                      <p className="mt-1 rounded-lg border border-amber-500/40 bg-amber-50 px-2 py-1.5 text-xs text-amber-800">
                        Releases resident #{actionResidentId} from this suspended account. The account stays
                        suspended and this does not approve any other resident.
                      </p>
                    ) : null}
                    {actionError ? <p className="mt-1 text-xs text-red-600">{actionError}</p> : null}
                    <div className="mt-2 flex gap-2">
                      <button
                        type="button"
                        onClick={submitAction}
                        disabled={busy}
                        className="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-700 disabled:opacity-60"
                      >
                        {busy ? 'Working…' : actionKind === 'suspend' ? 'Confirm suspension' : actionKind === 'release' ? 'Confirm release' : 'Confirm reinstatement'}
                      </button>
                      <button
                        type="button"
                        onClick={() => {
                          actionGeneration.current += 1
                          setBusy(false)
                          setActionId(null)
                          setActionKind(null)
                          setActionResidentId(null)
                          setReason('')
                          setActionError('')
                        }}
                        className="rounded-lg border border-slate-200 px-3 py-1.5 text-xs text-slate-600 hover:bg-white"
                      >
                        Cancel
                      </button>
                    </div>
                  </div>
                ) : null}
              </li>
            )
          })}
        </ul>
      )}

      <VerificationDetailModal logId={detailLogId} open={detailLogId != null} onClose={() => setDetailLogId(null)} />
    </div>
  )
}
