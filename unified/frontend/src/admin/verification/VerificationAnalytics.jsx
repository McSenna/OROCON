/**
 * OroConnect — Verification Analytics dashboard (admin).
 *
 * Visual target: light-workspace screenshot (white cards, navy headings).
 * Data contract (real backend, unchanged):
 *   GET /face/analytics -> analytics { total_verifications, *_count,
 *     manual_review_count, pending_queue_count, average_turnaround_minutes,
 *     average_review_time_minutes, oldest_pending_hours, approvals_today,
 *     rejections_today, queue_aging {under_6h,h6_24,over_24h}, daily_trend[14d],
 *     manual_approval_trend[14d], status_distribution, ... }
 *   GET /face/recent (limit 50) -> verifications[] { user_name,
 *     government_id_type, verification_status, reviewer_name, reviewed_at,
 *     created_at, ... }
 *
 * Honesty notes (frontend-only derivations, no backend changes):
 * - Raw statuses are pending/under_review/verified/failed/manually_approved/
 *   manually_rejected. For the 4-bucket donut + badges they are grouped for
 *   DISPLAY only: Approved = verified + manually_approved; Rejected = failed +
 *   manually_rejected. Backend values are never renamed internally.
 * - No previous-period comparison exists, so KPI cards show neutral secondary
 *   labels instead of fabricated trend percentages.
 * - No server-side date filter exists; Last 7 / Last 14 Days is a CLIENT-SIDE
 *   display window over loaded data. KPI + queue-aging cards always show
 *   global backend aggregates.
 * - The trend chart shows the two complete backend series only: Submissions
 *   (daily_trend) and Manual approvals (manual_approval_trend). Per-status
 *   daily Pending/Rejected series do not exist in the API and are omitted.
 * - Staff Performance is grouped client-side from loaded recent rows that
 *   carry a reviewer_name (reviewed = rows by reviewer; approved/rejected =
 *   manual decisions among them). ID-type usage likewise groups loaded rows;
 *   only backend-allowed types are listed.
 */
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  CartesianGrid,
  Cell,
  Line,
  LineChart,
  Pie,
  PieChart,
  ResponsiveContainer as DataResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts'
import {
  FiActivity,
  FiArrowRight,
  FiCalendar,
  FiCheckCircle,
  FiClock,
  FiFileText,
  FiRefreshCw,
  FiShield,
  FiUsers,
  FiXCircle,
} from 'react-icons/fi'
import { Link } from 'react-router-dom'

import api from '../../api/axios.js'
import { useIdentityPolicyRestriction } from '../../components/IdentityPolicyContext.jsx'
import Card from '../../components/Card.jsx'
import StatCard from '../../components/StatCard.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import { Alert } from '../../components/Alert.jsx'
import EmptyState from '../../components/EmptyState.jsx'

/** ID types accepted by the backend verification flow. */
const KNOWN_ID_TYPES = ['national_id', 'postal_id', 'drivers_license']

const STATUS_BUCKETS = [
  { key: 'approved', label: 'Approved', color: '#22C55E', tone: 'green', raw: ['verified', 'manually_approved'] },
  { key: 'pending', label: 'Pending', color: '#F59E0B', tone: 'amber', raw: ['pending'] },
  { key: 'under_review', label: 'Under Review', color: '#3B82F6', tone: 'blue', raw: ['under_review'] },
  { key: 'rejected', label: 'Rejected', color: '#EF4444', tone: 'red', raw: ['failed', 'manually_rejected'] },
]

const RAW_TO_BUCKET = Object.fromEntries(STATUS_BUCKETS.flatMap((b) => b.raw.map((r) => [r, b])))

const tooltipStyle = {
  backgroundColor: '#FFFFFF',
  border: '1px solid #E5E7EB',
  borderRadius: 8,
  color: '#0F2040',
  fontSize: 12,
}

function ResponsiveContainer(props) {
  const restricted = useIdentityPolicyRestriction()
  return restricted ? <EmptyState description="Comparison results are unavailable pending authorization." /> : <DataResponsiveContainer {...props} />
}

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function localYmd(d) {
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

function fmtRangeDay(ymd) {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''))
  if (!m) return '—'
  const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))
  return d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
}

function fmtWhen(iso) {
  if (!iso) return '—'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return '—'
  return `${d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })} ${d.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' })}`
}

function fmtTurnaround(mins) {
  const m = Number(mins ?? 0)
  if (!Number.isFinite(m) || m <= 0) return '0 min'
  if (m < 1) return '< 1 min'
  if (m < 60) return `${Math.round(m)} min`
  const h = Math.floor(m / 60)
  const r = Math.round(m % 60)
  return r === 0 ? `${h}h` : `${h}h ${r}m`
}

/** Zero-fill the last `days` days from a backend {date,count} trend list. */
function fillLastNDays(trend, days) {
  const rows = Array.isArray(trend) ? trend : []
  const map = new Map(rows.map((x) => [String(x.date || ''), Number(x.count || 0)]))
  const out = []
  for (let i = days - 1; i >= 0; i -= 1) {
    const d = new Date()
    d.setHours(0, 0, 0, 0)
    d.setDate(d.getDate() - i)
    const key = localYmd(d)
    out.push({
      date: key,
      short: d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric' }),
      count: map.get(key) ?? 0,
    })
  }
  return out
}

function CardHead({ icon, title, subtitle, action }) {
  return (
    <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
      <div className="flex min-w-0 items-start gap-2.5">
        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-600" aria-hidden>
          {icon}
        </span>
        <div className="min-w-0">
          <h3 className="text-[15px] font-bold text-navy-800">{title}</h3>
          <p className="mt-0.5 text-xs text-slate-500">{subtitle}</p>
        </div>
      </div>
      {action}
    </div>
  )
}

function RangeSelect({ value, onChange }) {
  return (
    <select
      value={value}
      onChange={(e) => onChange(Number(e.target.value))}
      className="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-600"
      aria-label="Display window"
      title="Client-side display window over loaded data"
    >
      <option value={7}>Last 7 Days</option>
      <option value={14}>Last 14 Days</option>
    </select>
  )
}

function KpiSkeleton() {
  return (
    <div className="grid min-w-0 grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
      {Array.from({ length: 6 }).map((_, i) => (
        <div key={i} className="animate-pulse rounded-xl border border-slate-200 bg-white p-3.5 shadow-soft">
          <div className="h-3 w-24 rounded bg-slate-100" />
          <div className="mt-2 h-7 w-16 rounded bg-slate-100" />
          <div className="mt-2 h-3 w-28 rounded bg-slate-100" />
        </div>
      ))}
    </div>
  )
}

export default function VerificationAnalytics() {
  const identityRestricted = useIdentityPolicyRestriction()
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)
  const [error, setError] = useState('')
  const [analytics, setAnalytics] = useState(null)
  const [rows, setRows] = useState([])
  // Display window (days) applied client-side to loaded data only.
  const [rangeDays, setRangeDays] = useState(14)

  const load = useCallback(async (isRefresh = false) => {
    if (identityRestricted) { setLoading(false); setRefreshing(false); setAnalytics(null); setRows([]); return }
    if (isRefresh) setRefreshing(true)
    else setLoading(true)
    setError('')
    try {
      const [a, r] = await Promise.all([api.get('/face/analytics'), api.get('/face/recent')])
      if (!a.data?.success) throw new Error(a.data?.message || 'Analytics failed.')
      if (!r.data?.success) throw new Error(r.data?.message || 'Recent logs failed.')
      setAnalytics(a.data?.data?.analytics ?? null)
      setRows(Array.isArray(r.data?.data?.verifications) ? r.data.data.verifications : [])
    } catch (e) {
      setError(errMsg(e))
      setAnalytics(null)
      setRows([])
    } finally {
      setLoading(false)
      setRefreshing(false)
    }
  }, [identityRestricted])

  useEffect(() => {
    load(false)
  }, [load])

  const total = Number(analytics?.total_verifications ?? 0)
  const pendingQueue = Number(analytics?.pending_queue_count ?? 0)
  const busy = loading || refreshing

  const statusDist = analytics?.status_distribution || {}
  const buckets = useMemo(
    () =>
      STATUS_BUCKETS.map((b) => ({
        ...b,
        value: b.raw.reduce((s, r) => s + Number(statusDist[r] || 0), 0),
      })),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [JSON.stringify(statusDist)],
  )
  const hasStatusData = buckets.some((b) => b.value > 0)

  const fullSub = useMemo(() => fillLastNDays(analytics?.daily_trend, 14), [analytics])
  const fullAppr = useMemo(() => fillLastNDays(analytics?.manual_approval_trend, 14), [analytics])
  const trendData = useMemo(() => {
    const appr = new Map(fullAppr.map((x) => [x.date, x.count]))
    return fullSub.slice(14 - rangeDays).map((x) => ({
      ...x,
      submissions: x.count,
      approved: appr.get(x.date) ?? 0,
    }))
  }, [fullSub, fullAppr, rangeDays])
  const rangeLabel = useMemo(() => {
    if (fullSub.length === 0) return '—'
    return `${fmtRangeDay(fullSub[0].date)} - ${fmtRangeDay(fullSub[fullSub.length - 1].date)}`
  }, [fullSub])

  const aging = analytics?.queue_aging || {}
  const agingBuckets = useMemo(
    () => [
      { label: 'Under 6 hours', value: Number(aging.under_6h ?? 0), dot: 'bg-green-500' },
      { label: '6 – 24 hours', value: Number(aging.h6_24 ?? 0), dot: 'bg-amber-400' },
      { label: 'Over 24 hours', value: Number(aging.over_24h ?? 0), dot: 'bg-red-500' },
    ],
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [JSON.stringify(aging)],
  )

  // Client-side window filter for loaded recent rows (ID type, staff, activity).
  const windowedRows = useMemo(() => {
    const start = new Date()
    start.setHours(0, 0, 0, 0)
    start.setDate(start.getDate() - (rangeDays - 1))
    return rows.filter((r) => {
      const d = new Date(r.created_at)
      if (Number.isNaN(d.getTime())) return true
      return d >= start
    })
  }, [rows, rangeDays])

  // Frontend-only grouping of loaded rows by real ID type.
  const idUsage = useMemo(() => {
    const counts = new Map(KNOWN_ID_TYPES.map((t) => [t, 0]))
    windowedRows.forEach((r) => {
      const t = String(r.government_id_type || '').toLowerCase()
      if (!t) return
      counts.set(t, (counts.get(t) ?? 0) + 1)
    })
    return [...counts.entries()]
      .map(([type, count]) => ({ type, count }))
      .sort((a, b) => b.count - a.count)
  }, [windowedRows])
  const maxUsage = Math.max(1, ...idUsage.map((x) => x.count))

  // Frontend-only staff grouping from loaded rows carrying a reviewer_name.
  const staff = useMemo(() => {
    const map = new Map()
    windowedRows.forEach((r) => {
      const name = String(r.reviewer_name || '').trim()
      if (!name) return
      const s = String(r.verification_status || '').toLowerCase()
      const cur = map.get(name) ?? { name, reviewed: 0, approved: 0, rejected: 0 }
      cur.reviewed += 1
      if (s === 'manually_approved') cur.approved += 1
      if (s === 'manually_rejected') cur.rejected += 1
      map.set(name, cur)
    })
    return [...map.values()].sort((a, b) => b.reviewed - a.reviewed)
  }, [windowedRows])
  const maxReviewed = Math.max(1, ...staff.map((s) => s.reviewed))

  const recentFive = windowedRows.slice(0, 5)
  const showCharts = !loading && !error && total > 0

  return (
    <div className="min-w-0 space-y-4">
      {/* Page header */}
      <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div className="flex min-w-0 items-start gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900">
            <FiShield className="h-6 w-6" aria-hidden />
          </span>
          <div className="min-w-0">
            <h1 className="text-2xl font-bold tracking-tight text-navy-900">Verification Analytics</h1>
            <p className="mt-0.5 text-sm text-slate-500">
              Track and analyze resident identity verification submissions and staff processing performance.
            </p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <span className="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-navy-800 shadow-soft">
            <FiCalendar className="h-4 w-4 text-slate-400" aria-hidden />
            {rangeLabel}
          </span>
          <select
            value={rangeDays}
            onChange={(e) => setRangeDays(Number(e.target.value))}
            className="oc-input w-auto px-3 py-2 text-sm"
            aria-label="Display window"
            title="Client-side display window over loaded data"
          >
            <option value={7}>Last 7 Days</option>
            <option value={14}>Last 14 Days</option>
          </select>
          <Link
            to="/verification-queue"
            className="inline-flex items-center gap-1.5 rounded-lg bg-gold-500 px-4 py-2 text-sm font-semibold text-navy-900 transition hover:bg-gold-400"
          >
            Open verification queue <FiArrowRight className="h-4 w-4" aria-hidden />
          </Link>
          <button
            type="button"
            onClick={() => load(true)}
            disabled={busy}
            className="oc-btn-secondary inline-flex items-center gap-2 px-4 py-2 text-sm disabled:opacity-60"
          >
            <FiRefreshCw className={`h-4 w-4 ${refreshing ? 'animate-spin' : ''}`} aria-hidden />
            {busy ? 'Refreshing…' : 'Refresh'}
          </button>
        </div>
      </div>

      {error ? (
        <Alert tone="error">
          <span className="font-semibold">Failed to load verification analytics. </span>
          {error}{' '}
          <button type="button" onClick={() => load(true)} className="ml-1 font-semibold underline">
            Retry
          </button>
        </Alert>
      ) : null}

      {/* KPI row */}
      {loading && !analytics ? (
        <KpiSkeleton />
      ) : (
        <div className="grid min-w-0 grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
          <StatCard label="Total verifications" value={String(total)} subtle="All attempts logged" icon={FiFileText} tone="blue" />
          <StatCard label="Pending queue" value={String(pendingQueue)} subtle="Pending + under review" icon={FiClock} tone="gold" />
          <StatCard
            label="Manual reviews"
            value={String(analytics?.manual_review_count ?? 0)}
            subtle="Approved + rejected"
            icon={FiUsers}
            tone="purple"
          />
          <StatCard
            label="Avg turnaround"
            value={fmtTurnaround(analytics?.average_turnaround_minutes)}
            subtle="Manual decisions (where recorded)"
            icon={FiActivity}
            tone="green"
          />
          <StatCard
            label="Approvals today"
            value={String(analytics?.approvals_today ?? 0)}
            subtle="Manual approvals (today)"
            icon={FiCheckCircle}
            tone="green"
          />
          <StatCard
            label="Rejections today"
            value={String(analytics?.rejections_today ?? 0)}
            subtle="Manual rejections (today)"
            icon={FiXCircle}
            tone="red"
          />
        </div>
      )}

      {!loading && !error && total === 0 ? (
        <Card className="p-0">
          <EmptyState
            title="No verification data for this period."
            description="Resident identity submissions will appear here once verification records exist."
          />
        </Card>
      ) : null}

      {showCharts || identityRestricted ? (
        <>
          {/* Middle row */}
          <div className="grid min-w-0 grid-cols-1 gap-4 lg:grid-cols-3">
            <Card className="min-w-0 p-4 sm:p-5">
              <CardHead
                icon={<FiClock className="h-4 w-4" />}
                title="Queue Aging"
                subtitle="Distribution of pending verifications by wait time."
              />
              {pendingQueue === 0 ? (
                <p className="py-8 text-center text-sm text-slate-400">{identityRestricted ? 'Queue aging is unavailable pending authorization.' : 'Queue is clear - no pending verifications.'}</p>
              ) : (
                <div className="grid grid-cols-3 gap-3">
                  {agingBuckets.map((b) => (
                    <div key={b.label} className="rounded-lg bg-slate-50 p-3">
                      <p className="text-xs text-slate-500">{b.label}</p>
                      <p className="mt-1 text-2xl font-bold tabular-nums text-navy-900">{b.value}</p>
                      <p className="mt-1 inline-flex items-center gap-1.5 text-xs tabular-nums text-slate-500">
                        <span className={`h-2 w-2 rounded-full ${b.dot}`} aria-hidden />
                        {Math.round((b.value / Math.max(1, pendingQueue)) * 100)}%
                      </p>
                    </div>
                  ))}
                </div>
              )}
            </Card>

            <Card className="min-w-0 p-4 sm:p-5">
              <CardHead
                icon={<FiCheckCircle className="h-4 w-4" />}
                title="Verification Status Distribution"
                subtitle="Current lifecycle mix across all records."
              />
              <div className="flex h-[220px] flex-col gap-2 sm:flex-row sm:items-center">
                {hasStatusData ? (
                  <>
                    <div className="relative h-full min-w-0 flex-1">
                      <ResponsiveContainer initialDimension={{ width: 1, height: 1 }} width="100%" height="100%" minWidth={0}>
                        <PieChart>
                          <Pie data={buckets} dataKey="value" nameKey="label" cx="50%" cy="50%" innerRadius="62%" outerRadius="92%" paddingAngle={2} strokeWidth={0}>
                            {buckets.map((b) => (
                              <Cell key={b.key} fill={b.color} />
                            ))}
                          </Pie>
                          <Tooltip contentStyle={tooltipStyle} />
                        </PieChart>
                      </ResponsiveContainer>
                      <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                        <span className="text-3xl font-bold tabular-nums text-navy-900">{total}</span>
                        <span className="text-xs text-slate-500">Total</span>
                      </div>
                    </div>
                    <ul className="w-full shrink-0 space-y-2 sm:w-32">
                      {buckets.map((b) => (
                        <li key={b.key} className="text-xs">
                          <span className="flex items-center gap-2 font-medium text-navy-800">
                            <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: b.color }} />
                            {b.label}
                          </span>
                          <span className="pl-[18px] tabular-nums text-slate-500">
                            {b.value} ({total > 0 ? Math.round((b.value / total) * 100) : 0}%)
                          </span>
                        </li>
                      ))}
                    </ul>
                  </>
                ) : (
                  <p className="m-auto text-sm text-slate-400">No status data yet.</p>
                )}
              </div>
            </Card>

            <Card className="min-w-0 p-4 sm:p-5">
              <CardHead
                icon={<FiActivity className="h-4 w-4" />}
                title="Verification Trend"
                subtitle="Daily verification submissions."
                action={<RangeSelect value={rangeDays} onChange={setRangeDays} />}
              />
              <div className="h-[220px] w-full min-w-0">
                <ResponsiveContainer initialDimension={{ width: 1, height: 1 }} width="100%" height="100%" minWidth={0}>
                  <LineChart data={trendData} margin={{ top: 8, right: 12, left: 0, bottom: 0 }}>
                    <CartesianGrid stroke="#EEF1F5" vertical={false} />
                    <XAxis
                      dataKey="short"
                      tick={{ fill: '#64748B', fontSize: 10 }}
                      axisLine={{ stroke: '#E5E7EB' }}
                      tickLine={false}
                      interval={rangeDays > 7 ? 2 : 0}
                    />
                    <YAxis tick={{ fill: '#64748B', fontSize: 11 }} axisLine={false} tickLine={false} allowDecimals={false} />
                    <Tooltip
                      contentStyle={tooltipStyle}
                      labelFormatter={(_, p) => (p?.[0]?.payload?.date ? fmtRangeDay(p[0].payload.date) : '')}
                    />
                    <Line type="monotone" dataKey="submissions" name="Submissions" stroke="#3B82F6" strokeWidth={2} dot={{ r: 2.5, fill: '#3B82F6' }} />
                    <Line type="monotone" dataKey="approved" name="Approved" stroke="#22C55E" strokeWidth={2} dot={{ r: 2.5, fill: '#22C55E' }} />
                  </LineChart>
                </ResponsiveContainer>
              </div>
              <div className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 pt-2 text-xs text-slate-500">
                <span className="inline-flex items-center gap-1.5">
                  <span className="h-2.5 w-2.5 rounded-full bg-[#3B82F6]" /> Submissions
                </span>
                <span className="inline-flex items-center gap-1.5">
                  <span className="h-2.5 w-2.5 rounded-full bg-[#22C55E]" /> Approved
                </span>
              </div>
            </Card>
          </div>

          {/* Bottom row */}
          <div className="grid min-w-0 grid-cols-1 gap-4 lg:grid-cols-3">
            <Card className="min-w-0 p-4 sm:p-5">
              <CardHead
                icon={<FiActivity className="h-4 w-4" />}
                title="Verification by ID Type"
                subtitle="Breakdown of submitted ID types."
                action={<RangeSelect value={rangeDays} onChange={setRangeDays} />}
              />
              {windowedRows.length === 0 ? (
                <p className="py-6 text-center text-sm text-slate-400">{identityRestricted ? 'Verification history is restricted; no records were queried.' : 'No verification data for this period.'}</p>
              ) : (
                <ul className="space-y-3">
                  {idUsage.map((x) => (
                    <li key={x.type} className="flex items-center gap-3">
                      <span className="w-28 shrink-0 truncate text-[13px] text-slate-600">{x.type}</span>
                      <span className="h-4 min-w-0 flex-1 overflow-hidden rounded bg-slate-100">
                        <span
                          className="block h-full rounded bg-[#3B82F6] transition-all"
                          style={{ width: `${Math.round((x.count / maxUsage) * 100)}%` }}
                        />
                      </span>
                      <span className="w-6 shrink-0 text-right text-[13px] tabular-nums text-slate-600">{x.count}</span>
                    </li>
                  ))}
                </ul>
              )}
            </Card>

            <Card className="min-w-0 p-4 sm:p-5">
              <CardHead
                icon={<FiUsers className="h-4 w-4" />}
                title="Staff Performance"
                subtitle="Manual reviews per staff member."
                action={<RangeSelect value={rangeDays} onChange={setRangeDays} />}
              />
              {staff.length === 0 ? (
                <p className="py-6 text-center text-sm text-slate-400">{identityRestricted ? 'Review history is unavailable pending authorization.' : 'No staff review data for this period.'}</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full min-w-[280px] border-collapse text-left text-[13px]">
                    <thead>
                      <tr className="text-xs text-slate-500">
                        <th className="rounded-l-lg bg-slate-50 px-2 py-2 font-semibold">#</th>
                        <th className="bg-slate-50 px-2 py-2 font-semibold">Staff</th>
                        <th className="bg-slate-50 px-2 py-2 text-right font-semibold">Reviewed</th>
                        <th className="bg-slate-50 px-2 py-2 text-right font-semibold">Approved</th>
                        <th className="rounded-r-lg bg-slate-50 px-2 py-2 text-right font-semibold">Rejected</th>
                      </tr>
                    </thead>
                    <tbody>
                      {staff.map((s, i) => (
                        <tr key={s.name} className="border-b border-slate-100 last:border-0">
                          <td className="px-2 py-2 text-slate-500">{i + 1}</td>
                          <td className="max-w-[120px] truncate px-2 py-2 font-medium text-navy-800" title={s.name}>
                            {s.name}
                            <span className="block h-1.5 overflow-hidden rounded-full bg-slate-100">
                              <span
                                className="block h-full rounded-full bg-[#3B82F6]"
                                style={{ width: `${Math.round((s.reviewed / maxReviewed) * 100)}%` }}
                              />
                            </span>
                          </td>
                          <td className="px-2 py-2 text-right tabular-nums text-slate-600">{s.reviewed}</td>
                          <td className="px-2 py-2 text-right tabular-nums text-slate-600">{s.approved}</td>
                          <td className="px-2 py-2 text-right tabular-nums text-slate-600">{s.rejected}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </Card>

            <Card className="min-w-0 p-4 sm:p-5">
              <CardHead
                icon={<FiFileText className="h-4 w-4" />}
                title="Recent Verification Activity"
                subtitle="Latest submissions and their status."
                action={
                  <Link to="/verification-queue" className="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-600 transition hover:bg-slate-50">
                    View All
                  </Link>
                }
              />
              {recentFive.length === 0 ? (
                <p className="py-6 text-center text-sm text-slate-400">{identityRestricted ? 'Verification history is restricted; no records were queried.' : 'No verification data for this period.'}</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full min-w-[320px] border-collapse text-left text-[13px]">
                    <thead>
                      <tr className="text-xs text-slate-500">
                        <th className="rounded-l-lg bg-slate-50 px-2 py-2 font-semibold">#</th>
                        <th className="bg-slate-50 px-2 py-2 font-semibold">Resident</th>
                        <th className="bg-slate-50 px-2 py-2 font-semibold">ID Type</th>
                        <th className="bg-slate-50 px-2 py-2 font-semibold">Status</th>
                        <th className="rounded-r-lg bg-slate-50 px-2 py-2 font-semibold">Date &amp; Time</th>
                      </tr>
                    </thead>
                    <tbody>
                      {recentFive.map((r, i) => {
                        const bucket = RAW_TO_BUCKET[String(r.verification_status || '').toLowerCase()]
                        return (
                          <tr key={r.id ?? i} className="border-b border-slate-100 last:border-0">
                            <td className="whitespace-nowrap px-2 py-2.5 text-slate-500">{i + 1}</td>
                            <td className="max-w-[130px] truncate px-2 py-2.5 font-medium text-navy-800" title={r.user_name || '—'}>
                              {r.user_name || '—'}
                            </td>
                            <td className="whitespace-nowrap px-2 py-2.5 text-slate-600">{r.government_id_type || '—'}</td>
                            <td className="whitespace-nowrap px-2 py-2.5">
                              <StatusBadge status={bucket ? bucket.label : r.verification_status} tone={bucket?.tone} />
                            </td>
                            <td className="whitespace-nowrap px-2 py-2.5 text-xs text-slate-500">{fmtWhen(r.created_at)}</td>
                          </tr>
                        )
                      })}
                    </tbody>
                  </table>
                </div>
              )}
            </Card>
          </div>
        </>
      ) : null}
    </div>
  )
}
