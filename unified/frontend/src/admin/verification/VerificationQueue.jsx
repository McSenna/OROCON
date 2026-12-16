/**
 * OroConnect — operational verification queue (pending / under review / failed).
 *
 * Visual target: light-workspace screenshot (white cards, navy headings, slate text).
 * Workflow contract (real backend, unchanged):
 *   GET  /face/queue?page&limit&status&q&sort&risk&low_confidence_only
 *   POST /face/review/begin { verification_id }   (pending -> under_review)
 *   Approve / Reject via VerificationReviewDialogs (existing dialogs)
 *   View details and unresolved registration review via VerificationDetailModal
 *   Row images via blob endpoints /face/selfie/{id} and /face/id-image/{id}
 *
 * Honesty notes (frontend display only, no backend changes):
 * - Queue rows carry user_name + user_email only (search is name/email; the API
 *   has no contact number, so none is shown or searched).
 * - Queue rows carry no per-row ID type, so the Submitted ID cell shows the
 *   REAL government-ID image with a generic "Government ID" caption — never a
 *   fabricated type or "Front view" label.
 * - Confidence is the real match_confidence (0-100). Bar colors follow the
 *   established backend rule (VerificationService): >=90 green, 80-89 amber,
 *   <80 red; 0 means "Not assessed" (existing rule, preserved).
 * - Risk is the real backend-computed risk_level (low/medium/high_risk).
 * - Row actions preserve the real workflow: Pending -> Begin Review (POST begin);
 *   Under Review -> Continue and Failed -> Review both reopen the existing
 *   detail modal to resume inspection; Approve/Reject/View live in the row menu.
 * - KPI counts use the same /face/queue endpoint with existing status/risk
 *   params (limit=1, totals only). No new endpoints.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import {
  FiAlertTriangle,
  FiCheck,
  FiChevronDown,
  FiChevronLeft,
  FiChevronRight,
  FiClock,
  FiEdit2,
  FiEye,
  FiList,
  FiMoreVertical,
  FiRefreshCw,
  FiSearch,
  FiX,
  FiXCircle,
} from 'react-icons/fi'
import { HiOutlineIdentification } from 'react-icons/hi2'
import api from '../../api/axios.js'
import { useIdentityPolicyRestriction } from '../../components/IdentityPolicyContext.jsx'
import Card from '../../components/Card.jsx'
import StatCard from '../../components/StatCard.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import RiskBadge from './RiskBadge.jsx'
import { Alert } from '../../components/Alert.jsx'
import EmptyState from '../../components/EmptyState.jsx'
import VerificationDetailModal from './VerificationDetailModal.jsx'
import { VerificationReviewDialogs } from './VerificationReviewDialogs.jsx'

const STATUS_TONE = { pending: 'amber', under_review: 'blue', failed: 'red' }

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function initials(name, email) {
  const src = String(name || email || '?').trim()
  if (!src || src === '?') return '?'
  const parts = src.split(/\s+/).filter(Boolean)
  if (parts.length >= 2) return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
  return src.slice(0, 2).toUpperCase()
}

function masterlistStatusLabel(status) {
  return {
    possible_match: 'Possible Match',
    no_match: 'No Existing Match',
    ambiguous_match: 'Ambiguous Match',
    already_linked: 'Existing Account Conflict',
    conflicting_identity: 'Identity Conflict',
  }[String(status || 'no_match').toLowerCase()] || 'No Existing Match'
}

function canApproveMasterlist(row) {
  return ['no_match', 'possible_match'].includes(String(row?.masterlist_match_status || 'no_match').toLowerCase())
}

function fmtDate(iso) {
  if (!iso) return '—'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return '—'
  return d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
}

function fmtTime(iso) {
  if (!iso) return ''
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return ''
  return d.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' })
}

function confColor(c) {
  if (c >= 90) return '#22C55E'
  if (c >= 80) return '#F59E0B'
  return '#EF4444'
}

/** Real government-ID thumbnail via the existing blob endpoint; clean fallback. */
function IdThumb({ id }) {
  const [url, setUrl] = useState('')
  const [failed, setFailed] = useState(false)
  const blobUrlRef = useRef('')

  useEffect(() => {
    let mounted = true
    async function load() {
      try {
        const img = await api.get(`/face/id-image/${id}`, { responseType: 'blob' })
        if (!mounted) return
        if (blobUrlRef.current) URL.revokeObjectURL(blobUrlRef.current)
        const u = URL.createObjectURL(img.data)
        blobUrlRef.current = u
        setUrl(u)
      } catch {
        if (mounted) setFailed(true)
      }
    }
    void load()
    return () => {
      mounted = false
      if (blobUrlRef.current) {
        URL.revokeObjectURL(blobUrlRef.current)
        blobUrlRef.current = ''
      }
    }
  }, [id])

  if (!url || failed) {
    return (
      <span className="flex h-11 w-16 shrink-0 items-center justify-center rounded-md bg-slate-100 text-slate-400" aria-hidden>
        <HiOutlineIdentification className="h-5 w-5" />
      </span>
    )
  }
  return <img src={url} alt="" className="h-11 w-16 shrink-0 rounded-md border border-slate-200 object-cover" loading="lazy" />
}

function KpiSkeleton() {
  return (
    <div className="grid min-w-0 grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
      {Array.from({ length: 5 }).map((_, i) => (
        <div key={i} className="animate-pulse rounded-xl border border-slate-200 bg-white p-3.5 shadow-soft">
          <div className="h-3 w-24 rounded bg-slate-100" />
          <div className="mt-2 h-7 w-14 rounded bg-slate-100" />
          <div className="mt-2 h-3 w-28 rounded bg-slate-100" />
        </div>
      ))}
    </div>
  )
}

function TableSkeleton() {
  return (
    <div className="space-y-2" aria-label="Loading queue">
      {Array.from({ length: 6 }).map((_, i) => (
        <div key={i} className="h-16 animate-pulse rounded-lg bg-slate-100" />
      ))}
    </div>
  )
}

export default function VerificationQueue() {
  const identityRestricted = useIdentityPolicyRestriction()
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)
  const [error, setError] = useState('')
  const [banner, setBanner] = useState('')
  const [bannerTone, setBannerTone] = useState('info')
  const [items, setItems] = useState([])
  const [total, setTotal] = useState(0)
  const [counts, setCounts] = useState({ total: 0, pending: 0, underReview: 0, failed: 0, highRisk: 0 })
  const [countsLoading, setCountsLoading] = useState(true)
  const [page, setPage] = useState(1)
  const [limit] = useState(8)
  const [status, setStatus] = useState('all')
  const [q, setQ] = useState('')
  const [appliedQ, setAppliedQ] = useState('')
  const [sort, setSort] = useState('newest')
  const [risk, setRisk] = useState('')
  const [lowConfOnly, setLowConfOnly] = useState(false)
  const [detailId, setDetailId] = useState(null)
  const [dialog, setDialog] = useState({ open: false, mode: 'approve', id: null })
  const [menuId, setMenuId] = useState(null)

  const totalPages = useMemo(() => Math.max(1, Math.ceil(total / limit)), [total, limit])

  const loadCounts = useCallback(async () => {
    if (identityRestricted) { setCountsLoading(false); return }
    setCountsLoading(true)
    try {
      const base = { limit: 1 }
      const [all, pending, underReview, failed, highRisk] = await Promise.all([
        api.get('/face/queue', { params: { ...base, status: 'all' } }),
        api.get('/face/queue', { params: { ...base, status: 'pending' } }),
        api.get('/face/queue', { params: { ...base, status: 'under_review' } }),
        api.get('/face/queue', { params: { ...base, status: 'failed' } }),
        api.get('/face/queue', { params: { ...base, status: 'all', risk: 'high_risk' } }),
      ])
      const n = (r) => Number(r.data?.data?.total ?? 0)
      setCounts({ total: n(all), pending: n(pending), underReview: n(underReview), failed: n(failed), highRisk: n(highRisk) })
    } catch {
      // KPI counts are auxiliary; the main list error state covers failures.
    } finally {
      setCountsLoading(false)
    }
  }, [identityRestricted])

  const load = useCallback(
    async (isRefresh = false) => {
      if (identityRestricted) { setLoading(false); setRefreshing(false); setItems([]); return }
      if (isRefresh) setRefreshing(true)
      else setLoading(true)
      setError('')
      try {
        const res = await api.get('/face/queue', {
          params: {
            page,
            limit,
            status,
            q: appliedQ.trim() || undefined,
            sort,
            risk: risk || undefined,
            low_confidence_only: lowConfOnly ? '1' : undefined,
          },
        })
        if (!res.data?.success) throw new Error(res.data?.message || 'Queue failed.')
        setItems(Array.isArray(res.data?.data?.items) ? res.data.data.items : [])
        setTotal(Number(res.data?.data?.total ?? 0))
        if (isRefresh) void loadCounts()
      } catch (e) {
        setError(errMsg(e))
        setItems([])
        setTotal(0)
      } finally {
        setLoading(false)
        setRefreshing(false)
      }
    },
    [page, limit, status, appliedQ, sort, risk, lowConfOnly, loadCounts, identityRestricted],
  )

  useEffect(() => {
    void load(false)
  }, [load])

  useEffect(() => {
    void loadCounts()
  }, [loadCounts])

  // Close the row menu on Escape / outside click.
  useEffect(() => {
    if (menuId == null) return undefined
    const onKey = (e) => {
      if (e.key === 'Escape') setMenuId(null)
    }
    const onClick = () => setMenuId(null)
    document.addEventListener('keydown', onKey)
    document.addEventListener('click', onClick)
    return () => {
      document.removeEventListener('keydown', onKey)
      document.removeEventListener('click', onClick)
    }
  }, [menuId])

  async function beginReview(id) {
    setBanner('')
    try {
      const res = await api.post('/face/review/begin', { verification_id: id })
      if (!res.data?.success) throw new Error(res.data?.message || 'Could not update status.')
      setBannerTone('info')
      setBanner('Marked as under review.')
      await load(true)
    } catch (e) {
      setBannerTone('error')
      setBanner(errMsg(e))
    }
  }

  function applyFilters() {
    setPage(1)
    setAppliedQ(q)
  }

  // "Pending Review" = items needing attention (pending + failed), real counts.
  const needsAttention = counts.pending + counts.failed
  const busy = loading || refreshing
  const from = total === 0 ? 0 : (page - 1) * limit + 1
  const to = Math.min(page * limit, total)

  const pageNums = useMemo(() => {
    const maxButtons = 5
    let start = Math.max(1, Math.min(page - 2, totalPages - maxButtons + 1))
    const out = []
    for (let p = start; p <= Math.min(totalPages, start + maxButtons - 1); p += 1) out.push(p)
    return out
  }, [page, totalPages])

  function workflowAction(it) {
    const s = String(it.verification_status || '').toLowerCase()
    if (s === 'pending') return { label: 'Begin Review', run: () => void beginReview(it.id) }
    if (s === 'under_review') return { label: 'Continue', run: () => setDetailId(it.id) }
    return { label: 'Review', run: () => setDetailId(it.id) }
  }

  return (
    <div className="min-w-0 space-y-4">
      {/* Breadcrumb */}
      <p className="text-[13px] text-slate-500">
        Home <span className="mx-1 text-slate-300">›</span> <span className="font-medium text-navy-800">Verification Queue</span>
      </p>

      {/* Page header */}
      <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div className="flex min-w-0 items-start gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900">
            <HiOutlineIdentification className="h-6 w-6" aria-hidden />
          </span>
          <div className="min-w-0">
            <h1 className="text-2xl font-bold tracking-tight text-navy-900">Verification Queue</h1>
            <p className="mt-0.5 text-sm text-slate-500">
              Review and verify resident identity submissions. Focus on pending, active review, and failed attempts.
            </p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <span className="inline-flex items-center gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 shadow-soft">
            <FiClock className="h-6 w-6 text-amber-600" aria-hidden />
            <span>
              <span className="block text-xs font-medium text-navy-800">Pending Review</span>
              <span className="block text-xl font-bold leading-tight tabular-nums text-navy-900">
                {identityRestricted ? '—' : countsLoading ? '…' : needsAttention}
              </span>
              <span className="block text-[11px] text-slate-500">{identityRestricted ? 'Unavailable pending authorization' : 'Needs your attention'}</span>
            </span>
          </span>
          <button
            type="button"
            onClick={() => void load(true)}
            disabled={busy}
            className="inline-flex items-center gap-2 rounded-lg bg-gold-500 px-4 py-2.5 text-sm font-semibold text-navy-900 transition hover:bg-gold-400 disabled:opacity-60"
          >
            <FiRefreshCw className={`h-4 w-4 ${refreshing ? 'animate-spin' : ''}`} aria-hidden />
            {busy ? 'Refreshing…' : 'Refresh'}
          </button>
        </div>
      </div>

      {banner ? <Alert tone={bannerTone === 'error' ? 'error' : 'info'}>{banner}</Alert> : null}
      {error ? (
        <Alert tone="error">
          <span className="font-semibold">Failed to load verification queue. </span>
          {error}{' '}
          <button type="button" onClick={() => void load(true)} className="ml-1 font-semibold underline">
            Retry
          </button>
        </Alert>
      ) : null}

      {/* KPI row */}
      {countsLoading && total === 0 ? (
        <KpiSkeleton />
      ) : (
        <div className="grid min-w-0 grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
          <StatCard label="Total in Queue" value={String(counts.total)} subtle="All submissions" icon={FiList} tone="blue" />
          <StatCard label="Pending" value={String(counts.pending)} subtle="Awaiting review" icon={FiClock} tone="gold" />
          <StatCard label="Under Review" value={String(counts.underReview)} subtle="Being validated" icon={FiRefreshCw} tone="blue" />
          <StatCard label="Failed Attempts" value={String(counts.failed)} subtle="Requires action" icon={FiXCircle} tone="red" />
          <StatCard label="High Risk" value={String(counts.highRisk)} subtle="Needs careful review" icon={FiAlertTriangle} tone="red" />
        </div>
      )}

      {/* Filter toolbar */}
      <Card className="min-w-0 p-4">
        <div className="flex flex-wrap items-end gap-3">
          <label className="min-w-[220px] flex-1 text-xs font-medium text-navy-800">
            Search resident
            <span className="relative mt-1.5 block">
              <FiSearch className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden />
              <input
                value={q}
                onChange={(e) => setQ(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') applyFilters()
                }}
                placeholder="Name or email…"
                className="oc-input pl-9"
              />
            </span>
          </label>
          <label className="w-44 text-xs font-medium text-navy-800">
            Queue status
            <span className="relative mt-1.5 block">
              <select
                value={status}
                onChange={(e) => {
                  setPage(1)
                  setStatus(e.target.value)
                }}
                className="oc-input appearance-none pr-8"
              >
                <option value="all">All queue states</option>
                <option value="pending">Pending</option>
                <option value="under_review">Under Review</option>
                <option value="failed">Failed</option>
              </select>
              <FiChevronDown className="pointer-events-none absolute right-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden />
            </span>
          </label>
          <label className="w-44 text-xs font-medium text-navy-800">
            Risk level
            <span className="relative mt-1.5 block">
              <select
                value={risk}
                onChange={(e) => {
                  setPage(1)
                  setRisk(e.target.value)
                }}
                className="oc-input appearance-none pr-8"
              >
                <option value="">All risk levels</option>
                <option value="high_risk">High risk only</option>
                <option value="low_risk">Low risk only</option>
              </select>
              <FiChevronDown className="pointer-events-none absolute right-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden />
            </span>
          </label>
          <label className="w-44 text-xs font-medium text-navy-800">
            Sort by
            <span className="relative mt-1.5 block">
              <select
                value={sort}
                onChange={(e) => {
                  setPage(1)
                  setSort(e.target.value)
                }}
                className="oc-input appearance-none pr-8"
              >
                <option value="newest">Newest first</option>
                <option value="oldest_pending">Oldest pending first</option>
                <option value="lowest_confidence">Lowest confidence</option>
                <option value="highest_risk">Highest risk first</option>
                <option value="highest_priority">Highest priority first</option>
              </select>
              <FiChevronDown className="pointer-events-none absolute right-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden />
            </span>
          </label>
          <label className="inline-flex cursor-pointer items-center gap-2 pb-2.5 text-[13px] text-navy-800">
            <input
              type="checkbox"
              checked={lowConfOnly}
              onChange={(e) => {
                setPage(1)
                setLowConfOnly(e.target.checked)
              }}
              className="h-4 w-4 rounded border-slate-300 accent-amber-600"
            />
            Low confidence only (&lt; 80%)
          </label>
          <button
            type="button"
            onClick={applyFilters}
            className="rounded-lg bg-gold-500 px-5 py-2.5 text-sm font-semibold text-navy-900 transition hover:bg-gold-400"
          >
            Apply filters
          </button>
        </div>
      </Card>

      {/* Queue table */}
      <Card className="min-w-0 p-0">
        <div className="overflow-x-auto">
          <table className="w-full min-w-[1080px] border-collapse text-left text-sm">
            <thead>
              <tr className="border-b border-slate-100 text-xs text-slate-500">
                <th className="px-4 py-3 font-semibold">#</th>
                <th className="px-3 py-3 font-semibold">Resident</th>
                <th className="px-3 py-3 font-semibold">Submitted ID</th>
                <th className="px-3 py-3 font-semibold">Confidence</th>
                <th className="px-3 py-3 font-semibold">Queue Status</th>
                <th className="px-3 py-3 font-semibold">Risk Level</th>
                <th className="px-3 py-3 font-semibold">Submitted At</th>
                <th className="px-4 py-3 font-semibold">Actions</th>
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr>
                  <td colSpan={8} className="px-4 py-4">
                    <TableSkeleton />
                  </td>
                </tr>
              ) : items.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-4 py-4">
                    <EmptyState
                      title="No verification submissions match the current filters."
                      description="Try clearing the search or choosing a different queue state."
                    />
                  </td>
                </tr>
              ) : (
                items.map((it, i) => {
                  const conf = Number(it.match_confidence ?? 0)
                  const assessed = conf > 0
                  const wa = workflowAction(it)
                  const rowNum = (page - 1) * limit + i + 1
                  return (
                    <tr key={it.id} className="border-b border-slate-100 last:border-0 hover:bg-slate-50/60">
                      <td className="whitespace-nowrap px-4 py-3 tabular-nums text-slate-500">{rowNum}</td>
                      <td className="px-3 py-3">
                        <span className="flex items-center gap-2.5">
                          <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-navy-800 text-xs font-bold text-white" aria-hidden>
                            {initials(it.user_name, it.user_email)}
                          </span>
                          <span className="min-w-0">
                            <span className="block max-w-[180px] truncate text-[13px] font-semibold text-navy-900" title={it.user_name || ''}>
                              {it.user_name || '—'}
                            </span>
                            <span className="block max-w-[180px] truncate text-xs text-slate-500" title={it.user_email || ''}>
                              {it.user_email || '—'}
                            </span>
                            <span className="mt-1 block text-[11px] font-semibold text-slate-500">
                              Masterlist: {masterlistStatusLabel(it.masterlist_match_status)}
                            </span>
                          </span>
                        </span>
                      </td>
                      <td className="px-3 py-3">
                        <span className="flex items-center gap-2.5">
                          <IdThumb key={it.id} id={it.id} />
                          <span className="min-w-0">
                            <span className="block text-[13px] font-medium text-navy-800">Government ID</span>
                            <span className="block text-xs text-slate-400">ID on file</span>
                          </span>
                        </span>
                      </td>
                      <td className="whitespace-nowrap px-3 py-3">
                        {assessed ? (
                          <span>
                            <span className="block text-[13px] font-bold tabular-nums" style={{ color: confColor(conf) }}>
                              {conf}%
                            </span>
                            <span className="mt-1 block h-1.5 w-20 overflow-hidden rounded-full bg-slate-100">
                              <span className="block h-full rounded-full" style={{ width: `${Math.min(100, conf)}%`, background: confColor(conf) }} />
                            </span>
                          </span>
                        ) : (
                          <span className="text-xs text-slate-400">Not assessed</span>
                        )}
                      </td>
                      <td className="whitespace-nowrap px-3 py-3">
                        <StatusBadge status={it.verification_status} tone={STATUS_TONE[String(it.verification_status || '').toLowerCase()]} />
                      </td>
                      <td className="whitespace-nowrap px-3 py-3">
                        <RiskBadge level={it.risk_level} />
                      </td>
                      <td className="whitespace-nowrap px-3 py-3">
                        <span className="block text-[13px] text-navy-800">{fmtDate(it.created_at)}</span>
                        <span className="block text-xs tabular-nums text-slate-500">{fmtTime(it.created_at)}</span>
                      </td>
                      <td className="whitespace-nowrap px-4 py-3" onClick={(e) => e.stopPropagation()}>
                        <span className="inline-flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => setDetailId(it.id)}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-navy-800 transition hover:bg-slate-50"
                          >
                            <FiEye className="h-3.5 w-3.5" aria-hidden /> View
                          </button>
                          <button
                            type="button"
                            onClick={wa.run}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-navy-800 transition hover:bg-slate-50"
                          >
                            <FiEdit2 className="h-3.5 w-3.5" aria-hidden /> {wa.label}
                          </button>
                          <span className="relative">
                            <button
                              type="button"
                              onClick={(e) => {
                                e.stopPropagation()
                                setMenuId(menuId === it.id ? null : it.id)
                              }}
                              aria-label="More actions"
                              aria-expanded={menuId === it.id}
                              className="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                            >
                              <FiMoreVertical className="h-4 w-4" aria-hidden />
                            </button>
                            {menuId === it.id ? (
                              <span
                                className="absolute right-0 top-full z-20 mt-1 w-44 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg"
                                onClick={(e) => e.stopPropagation()}
                              >
                                <button
                                  type="button"
                                  onClick={() => {
                                    setMenuId(null)
                                    setDetailId(it.id)
                                  }}
                                  className="flex w-full items-center gap-2 px-3 py-2 text-left text-[13px] text-navy-800 hover:bg-slate-50"
                                >
                                  <FiEye className="h-3.5 w-3.5 text-slate-400" aria-hidden /> View details
                                </button>
                                <button
                                  type="button"
                                  disabled={!canApproveMasterlist(it)}
                                  onClick={() => {
                                    setMenuId(null)
                                    setDialog({ open: true, mode: 'approve', id: it.id, blocked: !canApproveMasterlist(it) })
                                  }}
                                  title={!canApproveMasterlist(it) ? 'Resolve the masterlist identity before approval.' : undefined}
                                  className="flex w-full items-center gap-2 px-3 py-2 text-left text-[13px] text-green-700 hover:bg-green-50 disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                  <FiCheck className="h-3.5 w-3.5" aria-hidden /> {canApproveMasterlist(it) ? 'Approve' : 'Approval blocked'}
                                </button>
                                <button
                                  type="button"
                                  onClick={() => {
                                    setMenuId(null)
                                    if (canApproveMasterlist(it)) setDialog({ open: true, mode: 'reject', id: it.id })
                                    else setDetailId(it.id)
                                  }}
                                  className="flex w-full items-center gap-2 px-3 py-2 text-left text-[13px] text-red-600 hover:bg-red-50"
                                >
                                  <FiX className="h-3.5 w-3.5" aria-hidden /> {canApproveMasterlist(it) ? 'Reject' : 'Resolve registration'}
                                </button>
                              </span>
                            ) : null}
                          </span>
                        </span>
                      </td>
                    </tr>
                  )
                })
              )}
            </tbody>
          </table>
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-4 py-3">
          <p className="text-[13px] text-slate-500">
            {identityRestricted ? 'Submission totals unavailable pending authorization' : <>Showing {from} to {to} of {total} submissions</>}
          </p>
          <div className="flex items-center gap-1.5">
            <button
              type="button"
              disabled={page <= 1 || loading}
              onClick={() => setPage((p) => Math.max(1, p - 1))}
              aria-label="Previous page"
              className="rounded-lg border border-slate-200 p-2 text-slate-500 transition hover:bg-slate-50 disabled:opacity-40"
            >
              <FiChevronLeft className="h-4 w-4" aria-hidden />
            </button>
            {pageNums.map((p) => (
              <button
                key={p}
                type="button"
                onClick={() => setPage(p)}
                disabled={loading}
                aria-label={`Page ${p}`}
                aria-current={p === page ? 'page' : undefined}
                className={`min-w-9 rounded-lg px-2.5 py-2 text-[13px] font-semibold tabular-nums transition ${
                  p === page ? 'bg-navy-800 text-white' : 'border border-slate-200 text-slate-600 hover:bg-slate-50'
                }`}
              >
                {p}
              </button>
            ))}
            <button
              type="button"
              disabled={page >= totalPages || loading}
              onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
              aria-label="Next page"
              className="rounded-lg border border-slate-200 p-2 text-slate-500 transition hover:bg-slate-50 disabled:opacity-40"
            >
              <FiChevronRight className="h-4 w-4" aria-hidden />
            </button>
          </div>
        </div>
      </Card>

      <VerificationDetailModal logId={detailId} open={detailId != null} onClose={() => setDetailId(null)} onUpdated={() => void load(true)} />
      <VerificationReviewDialogs
        open={dialog.open}
        mode={dialog.mode}
        verificationId={dialog.id}
        approvalBlocked={dialog.blocked}
        onClose={() => setDialog({ open: false, mode: 'approve', id: null })}
        onSuccess={async () => {
          setBannerTone('info')
          setBanner(dialog.mode === 'approve' ? 'Verification approved.' : 'Verification rejected.')
          await load(true)
        }}
      />
    </div>
  )
}
