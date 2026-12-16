/**
 * OroConnect — masterlist enrichment proposal review (minimal admin controls).
 *
 * Lists pending/conflict proposals with existing vs proposed values.
 * Approving applies one update after the backend re-reads the live value;
 * a value changed since the proposal is marked superseded, never overwritten.
 * Manual-approval fills and automatic-approval proposals share this queue.
 */
import { useCallback, useEffect, useRef, useState } from 'react'
import api from '../../api/axios.js'
import { useIdentityPolicyRestriction } from '../../components/IdentityPolicyContext.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function residentName(row) {
  return [row?.first_name, row?.middle_name, row?.last_name, row?.suffix].filter(Boolean).join(' ') || '—'
}

function fieldLabel(field) {
  return String(field || '').replaceAll('_', ' ')
}

export default function EnrichmentReview() {
  const identityRestricted = useIdentityPolicyRestriction()
  const [rows, setRows] = useState([])
  const [filter, setFilter] = useState('pending')
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [actionId, setActionId] = useState(null)
  const [approve, setApprove] = useState(true)
  const [reason, setReason] = useState('')
  const [actionError, setActionError] = useState('')
  const [busy, setBusy] = useState(false)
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
      const res = await api.get('/admin/enrichment-proposals', { params: filter ? { status: filter } : {} })
      if (!current()) return
      if (!res.data?.success) throw new Error(res.data?.message || 'Could not load proposals.')
      if (!Array.isArray(res.data?.data?.proposals)) throw new Error('Could not load proposals. Invalid response.')
      setRows(res.data.data.proposals)
    } catch (e) {
      if (!current()) return
      setError(errMsg(e))
      setRows([])
    } finally {
      if (current()) setLoading(false)
    }
  }, [filter, identityRestricted])

  useEffect(() => {
    active.current = true
    load()
    return () => {
      active.current = false
      loadGeneration.current += 1
      actionGeneration.current += 1
    }
  }, [load])

  const openAction = (id, isApprove) => {
    actionGeneration.current += 1
    setBusy(false)
    setActionId(id)
    setApprove(isApprove)
    setReason('')
    setActionError('')
  }

  const submitAction = async () => {
    if (!active.current || !actionId || pending.current.has(String(actionId))) return
    if (!reason.trim()) {
      setActionError('A decision reason is required.')
      return
    }
    const originId = actionId
    const generation = actionGeneration.current
    const current = () => active.current && generation === actionGeneration.current
    pending.current.add(String(originId))
    setBusy(true)
    setActionError('')
    try {
      const path = approve ? '/admin/enrichment/approve' : '/admin/enrichment/reject'
      const res = await api.post(path, { history_id: actionId, reason: reason.trim() })
      if (!current()) return
      if (!res.data?.success) throw new Error(res.data?.message || 'Action failed.')
      setActionId(null)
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
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold text-slate-900">Enrichment proposals</h2>
          <p className="mt-1 text-sm text-slate-500">
            Fill-if-blank updates from registration snapshots. Official names and Purok are never proposed.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <select
            aria-label="Proposal status filter"
            value={filter}
            onChange={(e) => {
              openAction(null, true)
              setFilter(e.target.value)
            }}
            className="rounded-lg border border-slate-200 px-2 py-1.5 text-sm"
          >
            {['pending', 'conflict', 'applied', 'rejected', 'superseded', ''].map((s) => (
              <option key={s || 'all'} value={s}>
                {s || 'All states'}
              </option>
            ))}
          </select>
          <button
            type="button"
            onClick={load}
            disabled={loading}
            className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50 disabled:opacity-60"
          >
            Refresh
          </button>
        </div>
      </div>

      {loading ? (
        <p className="mt-4 text-sm text-slate-500">Loading…</p>
      ) : error ? (
        <p className="mt-4 text-sm text-red-600">{error}</p>
      ) : rows.length === 0 ? (
        <p className="mt-4 text-sm text-slate-500">{identityRestricted ? 'Review records are restricted; no records were queried.' : 'No proposals in this state.'}</p>
      ) : (
        <ul className="mt-4 space-y-3">
          {rows.map((row) => {
            const open = actionId === row?.id
            return (
              <li key={row?.id} className="rounded-xl border border-slate-200 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p className="text-sm font-semibold text-slate-900">
                      {fieldLabel(row?.field_name)} <span className="font-normal text-slate-500">for {residentName(row)}</span>
                    </p>
                    <p className="text-xs text-slate-500">
                      {row?.user_email || '—'}
                      {row?.approval_method ? ` · ${row.approval_method} approval` : ''}
                    </p>
                    <p className="mt-1 text-sm text-slate-700">
                      <span className="text-slate-500">Existing: </span>{row?.previous_value ?? '—'}
                      <span className="text-slate-500"> → Proposed: </span>{row?.proposed_value ?? '—'}
                    </p>
                  </div>
                  <StatusBadge status={row?.status} />
                </div>
                {row?.status === 'conflict' ? <p className="mt-2 text-sm text-amber-800">The official value is preserved. Fill-if-blank enrichment cannot replace it.</p> : null}
                {['pending', 'conflict'].includes(String(row?.status || '')) ? (
                  <div className="mt-3 flex flex-wrap gap-2">
                    <button
                      type="button"
                      disabled={row?.status === 'conflict'}
                      title={row?.status === 'conflict' ? 'Enrichment cannot replace a nonblank official value.' : undefined}
                      onClick={() => openAction(row?.id, true)}
                      className="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                      Approve…
                    </button>
                    <button
                      type="button"
                      onClick={() => openAction(row?.id, false)}
                      className="rounded-lg border border-slate-200 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-50"
                    >
                      Reject…
                    </button>
                  </div>
                ) : null}
                {open ? (
                  <div className="mt-3 rounded-lg bg-slate-50 p-3">
                    <label className="text-xs font-medium text-slate-700" htmlFor={`enrich-reason-${row?.id}`}>
                      Decision reason (required)
                    </label>
                    <textarea
                      id={`enrich-reason-${row?.id}`}
                      value={reason}
                      onChange={(e) => setReason(e.target.value)}
                      rows={2}
                      className="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm"
                    />
                    {actionError ? <p className="mt-1 text-xs text-red-600">{actionError}</p> : null}
                    <div className="mt-2 flex gap-2">
                      <button
                        type="button"
                        onClick={submitAction}
                        disabled={busy}
                        className="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-700 disabled:opacity-60"
                      >
                        {busy ? 'Working…' : approve ? 'Confirm apply' : 'Confirm reject'}
                      </button>
                      <button
                        type="button"
                        onClick={() => {
                          actionGeneration.current += 1
                          setBusy(false)
                          setActionId(null)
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
    </div>
  )
}
