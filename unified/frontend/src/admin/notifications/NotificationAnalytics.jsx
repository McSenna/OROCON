/**
 * OroConnect — Notifications operations page (filters, search, retry).
 *
 * Visual target: light-workspace reference (header, KPI row, 3 chart cards,
 * filters card, recent-activity table). Every count, chart slice and log row
 * comes from the real endpoints below — nothing is hardcoded:
 *   GET /notifications/analytics   (totals, outcomes, 14-day daily_trend)
 *   GET /notifications             (paginated audit trail + type/status/date/search filters)
 *   GET /notifications/recent      (latest 10 deliveries)
 *   GET /notifications/detail/{id} (payload + retry timeline modal)
 *   POST /notifications/retry      (failed-only retry, max-retry rules enforced server-side)
 *
 * Frontend-derived (no new APIs): channel share %, provider label
 * (email → SMTP, sms → TextBee), per-day per-channel split aggregated from
 * real log records when the full set fits in the fetched page, CSV export of
 * loaded rows (payload_json excluded).
 */
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  FiAlertTriangle,
  FiBell,
  FiCalendar,
  FiCheckCircle,
  FiDownload,
  FiMail,
  FiMessageSquare,
  FiRefreshCw,
  FiSearch,
  FiSend,
  FiSliders,
} from 'react-icons/fi'
import {
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  LabelList,
  Line,
  LineChart,
  Pie,
  PieChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts'
import api from '../../api/axios.js'
import { Alert } from '../../components/Alert.jsx'
import Card from '../../components/Card.jsx'
import StatCard from '../../components/StatCard.jsx'
import NotificationDetailModal from './NotificationDetailModal.jsx'
import NotificationTable from './NotificationTable.jsx'

function providerFor(row) {
  const t = String(row?.type ?? '').toLowerCase()
  if (t === 'email') return 'SMTP'
  if (t === 'sms') return 'TextBee'
  return '—'
}

const CHART_BLUE = '#3b82f6'
const CHART_GREEN = '#22c55e'
const CHART_RED = '#ef4444'
const GRID = '#e5e7eb'
const TICK = '#64748b'

const RANGE_OPTIONS = [
  { value: 7, label: 'Last 7 Days' },
  { value: 14, label: 'Last 14 Days' },
]

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function localYmd(d) {
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

function parseWhen(value) {
  if (!value) return null
  const s = String(value).includes('T') ? String(value) : `${String(value).replace(' ', 'T')}`
  const d = new Date(s)
  return Number.isNaN(d.getTime()) ? null : d
}

function rangeLabel(days) {
  const end = new Date()
  const start = new Date()
  start.setHours(0, 0, 0, 0)
  start.setDate(start.getDate() - (days - 1))
  const fmt = (d) => new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', year: 'numeric' }).format(d)
  return `${fmt(start)} - ${fmt(end)}`
}

/** Slice the analytics daily_trend (real API totals) to the selected window. */
function sliceTrend(dailyTrend, days) {
  const map = new Map((dailyTrend || []).map((x) => [x.date, x.count]))
  const out = []
  for (let i = days - 1; i >= 0; i -= 1) {
    const d = new Date()
    d.setHours(0, 0, 0, 0)
    d.setDate(d.getDate() - i)
    const key = localYmd(d)
    out.push({
      date: key,
      short: d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }),
      total: map.get(key) ?? 0,
    })
  }
  return out
}

/** Aggregate real log records by day × channel for the selected window. */
function aggregateByDayAndChannel(logs, days) {
  const email = new Map()
  const sms = new Map()
  for (const r of logs || []) {
    const d = parseWhen(r?.created_at)
    if (!d) continue
    const key = localYmd(d)
    const t = String(r?.type ?? '').toLowerCase()
    if (t === 'email') email.set(key, (email.get(key) ?? 0) + 1)
    else if (t === 'sms') sms.set(key, (sms.get(key) ?? 0) + 1)
  }
  const out = []
  for (let i = days - 1; i >= 0; i -= 1) {
    const d = new Date()
    d.setHours(0, 0, 0, 0)
    d.setDate(d.getDate() - i)
    const key = localYmd(d)
    out.push({
      date: key,
      short: d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }),
      Email: email.get(key) ?? 0,
      SMS: sms.get(key) ?? 0,
    })
  }
  return out
}

function csvCell(v) {
  const s = v == null ? '' : String(v)
  return /[",\n]/.test(s) ? `"${s.replaceAll('"', '""')}"` : s
}

function rowsToCsv(rows) {
  const header = [
    'id', 'type', 'recipient', 'template_type', 'message', 'status',
    'retry_count', 'max_retries', 'retry_of_id', 'provider', 'provider_response',
    'user_name', 'user_email', 'created_at',
  ]
  const lines = [header.join(',')]
  for (const r of rows) {
    lines.push(
      [
        r.id, r.type, r.recipient, r.template_type ?? '', r.message ?? '', r.status,
        r.retry_count ?? 0, r.max_retries ?? 0, r.retry_of_id ?? '',
        providerFor(r), r.provider_response ?? '',
        r.user_name ?? '', r.user_email ?? '', r.created_at ?? '',
      ]
        .map(csvCell)
        .join(','),
    )
  }
  return lines.join('\n')
}

const tooltipStyle = {
  borderRadius: 8,
  borderColor: '#e5e7eb',
  fontSize: 12,
  color: '#0f2040',
  backgroundColor: '#ffffff',
}

export default function NotificationAnalytics() {
  const [loading, setLoading] = useState(true)
  const [listLoading, setListLoading] = useState(false)
  const [exporting, setExporting] = useState(false)
  const [error, setError] = useState('')
  const [analytics, setAnalytics] = useState(null)
  const [recentRows, setRecentRows] = useState([])
  const [rows, setRows] = useState([])
  const [channelLogs, setChannelLogs] = useState({ email: [], sms: [], complete: false })
  const [page, setPage] = useState(1)
  const [pagination, setPagination] = useState({ page: 1, limit: 15, total: 0, pages: 1 })

  // Header date-range selector (chart window; list filtering stays in the filters card).
  const [rangeDays, setRangeDays] = useState(14)

  // Applied list filters (sent to the API).
  const [applied, setApplied] = useState({ type: '', status: '', date: '', search: '' })
  // Draft values edited inside the filters card; published via Apply.
  const [draft, setDraft] = useState({ type: '', status: '', date: '', search: '' })

  const [retryingIds, setRetryingIds] = useState({})
  const [banner, setBanner] = useState(null)
  const [detailId, setDetailId] = useState(null)

  const buildListParams = useCallback((p, limit, f) => {
    const params = { page: p, limit }
    if (f.type) params.type = f.type
    if (f.status) params.status = f.status
    if (f.date) params.date = f.date
    if (f.search) params.search = f.search
    return params
  }, [])

  const loadFull = useCallback(
    async (p = 1) => {
      setLoading(true)
      setError('')
      try {
        const params = buildListParams(p, 15, applied)
        const [a, list, rec, emailRes, smsRes] = await Promise.all([
          api.get('/notifications/analytics'),
          api.get('/notifications', { params }),
          api.get('/notifications/recent'),
          // Real per-channel records for the daily split (existing endpoint, no backend change).
          api.get('/notifications', { params: { page: 1, limit: 100, type: 'email' } }),
          api.get('/notifications', { params: { page: 1, limit: 100, type: 'sms' } }),
        ])

        if (!a.data?.success) throw new Error(a.data?.message || 'Analytics failed.')
        if (!list.data?.success) throw new Error(list.data?.message || 'Could not load notifications.')
        if (!rec.data?.success) throw new Error(rec.data?.message || 'Could not load recent notifications.')

        setAnalytics(a.data?.data?.analytics ?? null)
        setRows(Array.isArray(list.data?.data?.notifications) ? list.data.data.notifications : [])
        setPagination(list.data?.data?.pagination ?? { page: p, limit: 15, total: 0, pages: 1 })
        setPage(p)
        setRecentRows(Array.isArray(rec.data?.data?.notifications) ? rec.data.data.notifications : [])

        const eRows = Array.isArray(emailRes.data?.data?.notifications) ? emailRes.data.data.notifications : []
        const sRows = Array.isArray(smsRes.data?.data?.notifications) ? smsRes.data.data.notifications : []
        const eTotal = Number(emailRes.data?.data?.pagination?.total ?? eRows.length)
        const sTotal = Number(smsRes.data?.data?.pagination?.total ?? sRows.length)
        setChannelLogs({
          email: eRows,
          sms: sRows,
          complete: eRows.length >= eTotal && sRows.length >= sTotal,
        })
      } catch (err) {
        setError(errMsg(err))
        setAnalytics(null)
        setRows([])
        setRecentRows([])
        setChannelLogs({ email: [], sms: [], complete: false })
      } finally {
        setLoading(false)
      }
    },
    [applied, buildListParams],
  )

  const loadPageOnly = useCallback(
    async (p = 1) => {
      setListLoading(true)
      setError('')
      try {
        const params = buildListParams(p, 15, applied)
        const list = await api.get('/notifications', { params })
        if (!list.data?.success) throw new Error(list.data?.message || 'Could not load notifications.')
        setRows(Array.isArray(list.data?.data?.notifications) ? list.data.data.notifications : [])
        setPagination(list.data?.data?.pagination ?? { page: p, limit: 15, total: 0, pages: 1 })
        setPage(p)
      } catch (err) {
        setError(errMsg(err))
        setRows([])
      } finally {
        setListLoading(false)
      }
    },
    [applied, buildListParams],
  )

  useEffect(() => {
    loadFull(1)
  }, [loadFull])

  const applyFilters = () => {
    setApplied({ ...draft })
    setPage(1)
  }

  const resetFilters = () => {
    const cleared = { type: '', status: '', date: '', search: '' }
    setDraft(cleared)
    setApplied(cleared)
    setPage(1)
  }

  const handleRetry = async (id) => {
    if (retryingIds[id]) return
    setRetryingIds((prev) => ({ ...prev, [id]: true }))
    setBanner(null)
    try {
      const { data } = await api.post('/notifications/retry', { notification_id: id })
      if (data?.success) {
        setBanner({ type: 'ok', text: data?.message || 'Retry completed.' })
      } else if (data?.data?.retry_exhausted) {
        setBanner({ type: 'warn', text: data?.message || 'Maximum retry attempts reached.' })
      } else {
        setBanner({ type: 'err', text: data?.message || 'Retry failed.' })
      }
      await loadFull(page)
    } catch (err) {
      const ex = err.response?.data?.data?.retry_exhausted
      setBanner({ type: ex ? 'warn' : 'err', text: errMsg(err) })
    } finally {
      setRetryingIds((prev) => {
        const next = { ...prev }
        delete next[id]
        return next
      })
    }
  }

  const handleExport = async () => {
    if (exporting) return
    setExporting(true)
    setBanner(null)
    try {
      // Export real filtered logs via the existing list endpoint (payload_json excluded).
      const params = buildListParams(1, 100, applied)
      const { data } = await api.get('/notifications', { params })
      if (!data?.success) throw new Error(data?.message || 'Could not load logs for export.')
      const exportRows = Array.isArray(data?.data?.notifications) ? data.data.notifications : []
      const total = Number(data?.data?.pagination?.total ?? exportRows.length)
      if (exportRows.length === 0) {
        setBanner({ type: 'warn', text: 'Nothing to export — no logs match the current filters.' })
        return
      }
      const blob = new Blob([rowsToCsv(exportRows)], { type: 'text/csv;charset=utf-8' })
      const url = URL.createObjectURL(blob)
      const a = document.createElement('a')
      a.href = url
      a.download = `notification-logs-${localYmd(new Date())}.csv`
      document.body.appendChild(a)
      a.click()
      a.remove()
      URL.revokeObjectURL(url)
      setBanner({
        type: 'ok',
        text:
          total > exportRows.length
            ? `Exported first ${exportRows.length} of ${total} matching logs.`
            : `Exported ${exportRows.length} notification log${exportRows.length === 1 ? '' : 's'}.`,
      })
    } catch (err) {
      setBanner({ type: 'err', text: errMsg(err) })
    } finally {
      setExporting(false)
    }
  }

  // ---- Real-data derivations (no hardcoded sample counts) ----
  const total = analytics?.total_notifications ?? 0
  const emailCount = analytics?.total_email ?? 0
  const smsCount = analytics?.total_sms ?? 0
  const failedCount = analytics?.failed ?? 0
  const successCount = analytics?.successful ?? 0
  const successRate = analytics?.delivery_success_percent ?? analytics?.success_rate_percent ?? 0
  const todayCount = analytics?.today_count ?? 0
  const emailShare = total > 0 ? Math.round((emailCount / total) * 1000) / 10 : 0
  const smsShare = total > 0 ? Math.round((smsCount / total) * 1000) / 10 : 0
  const failedShare = total > 0 ? Math.round((failedCount / total) * 1000) / 10 : 0

  const typePieData = useMemo(
    () => [
      { name: 'Email', value: emailCount },
      { name: 'SMS', value: smsCount },
    ],
    [emailCount, smsCount],
  )

  const outcomeData = useMemo(
    () => [
      { name: 'Accepted', count: successCount },
      { name: 'Failed', count: failedCount },
    ],
    [successCount, failedCount],
  )

  const dailyTotals = useMemo(() => sliceTrend(analytics?.daily_trend, rangeDays), [analytics, rangeDays])

  const dailyChannels = useMemo(
    () => aggregateByDayAndChannel([...channelLogs.email, ...channelLogs.sms], rangeDays),
    [channelLogs, rangeDays],
  )

  // Per-channel lines only when the fetched pages cover every record; otherwise
  // fall back to the authoritative analytics totals so no day is misreported.
  const dailyData = useMemo(() => {
    if (!channelLogs.complete) {
      return dailyTotals.map((d) => ({ ...d, Email: null, SMS: null }))
    }
    return dailyChannels
  }, [channelLogs.complete, dailyTotals, dailyChannels])

  const hasActiveFilters = !!(applied.type || applied.status || applied.date || applied.search)
  const draftDirty = JSON.stringify(draft) !== JSON.stringify(applied)
  const emptyHistoryMsg = hasActiveFilters
    ? 'No notifications match your filters or search. Try adjusting filters or reset.'
    : 'No notifications logged yet. Email and SMS sends will appear here.'

  const kpi = (v) => {
    if (loading) return '…'
    return analytics ? v : '—'
  }

  return (
    <div className="space-y-4">
      {/* Page header */}
      <div className="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
        <div className="flex items-start gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900" aria-hidden>
            <FiBell className="h-6 w-6" />
          </span>
          <div>
            <h2 className="text-2xl font-bold tracking-tight text-navy-900">Notifications</h2>
            <p className="mt-0.5 text-sm text-slate-500">
              Monitor delivery status, track failures, and manage notification logs.
            </p>
          </div>
        </div>
        <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
          <label className="relative inline-flex items-center">
            <span className="sr-only">Date range</span>
            <FiCalendar className="pointer-events-none absolute left-3 h-4 w-4 text-slate-400" aria-hidden />
            <select
              value={rangeDays}
              onChange={(e) => setRangeDays(Number(e.target.value))}
              className="w-full appearance-none rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-9 text-sm font-medium text-navy-900 outline-none transition focus:border-gold-500 focus:ring-2 focus:ring-gold-500/30 sm:w-64"
            >
              {RANGE_OPTIONS.map((o) => (
                <option key={o.value} value={o.value}>
                  {rangeLabel(o.value)} ({o.label})
                </option>
              ))}
            </select>
            <span className="pointer-events-none absolute right-3 text-slate-400" aria-hidden>
              ▾
            </span>
          </label>
          <button
            type="button"
            onClick={() => loadFull(page)}
            disabled={loading}
            className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold-500 px-4 py-2 text-sm font-semibold text-navy-900 transition hover:bg-gold-400 disabled:cursor-not-allowed disabled:opacity-60"
          >
            <FiRefreshCw className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} aria-hidden />
            Refresh
          </button>
        </div>
      </div>

      {banner ? (
        <Alert
          tone={banner.type === 'ok' ? 'success' : banner.type === 'warn' ? 'warning' : 'error'}
        >
          {banner.text}
        </Alert>
      ) : null}

      {error ? <Alert tone="error">{error}</Alert> : null}

      {/* KPI cards — real data only; no previous-period trends (unsupported by the API) */}
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
        <StatCard
          label="Total notifications"
          value={kpi(String(total))}
          subtle={loading || !analytics ? 'Logged deliveries' : `${emailShare}% email · ${smsShare}% sms`}
          icon={FiSend}
          tone="blue"
        />
        <StatCard
          label="Emails sent"
          value={kpi(String(emailCount))}
          subtle={loading || !analytics ? 'Email channel' : `${emailShare}% of total`}
          icon={FiMail}
          tone="green"
        />
        <StatCard
          label="SMS sent"
          value={kpi(String(smsCount))}
          subtle={loading || !analytics ? 'SMS channel' : `${smsShare}% of total`}
          icon={FiMessageSquare}
          tone="purple"
        />
        <StatCard
          label="Failed (all time)"
          value={kpi(String(failedCount))}
          subtle={loading || !analytics ? 'Failed deliveries' : `${failedShare}% of total · requires attention`}
          subtleTone={failedCount > 0 ? 'text-red-600' : undefined}
          icon={FiAlertTriangle}
          tone="red"
        />
        <StatCard
          label="Provider acceptance %"
          value={kpi(`${successRate}%`)}
          subtle={loading || !analytics ? 'Accepted share' : `Today: ${todayCount}`}
          icon={FiCheckCircle}
          tone="green"
        />
      </div>

      {/* Charts */}
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <h3 className="text-[15px] font-bold text-navy-900">By channel</h3>
          <p className="text-xs text-slate-500">Distribution of notifications sent.</p>
          <div className="mt-1 flex h-56 items-center gap-2">
            {loading ? (
              <p className="w-full text-center text-sm text-slate-500">Loading chart…</p>
            ) : error && !analytics ? (
              <p className="w-full text-center text-sm text-red-600">Could not load analytics.</p>
            ) : total === 0 ? (
              <p className="w-full text-center text-sm text-slate-500">No notifications yet.</p>
            ) : (
              <>
                <div className="relative h-full min-w-0 flex-1">
                  <ResponsiveContainer initialDimension={{ width: 1, height: 1 }} width="100%" height="100%">
                    <PieChart>
                      <Pie
                        data={typePieData}
                        dataKey="value"
                        nameKey="name"
                        cx="50%"
                        cy="50%"
                        innerRadius={52}
                        outerRadius={78}
                        paddingAngle={2}
                        strokeWidth={0}
                      >
                        <Cell fill={CHART_BLUE} />
                        <Cell fill={CHART_GREEN} />
                      </Pie>
                      <Tooltip contentStyle={tooltipStyle} />
                    </PieChart>
                  </ResponsiveContainer>
                  <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                    <p className="text-2xl font-bold text-navy-900">{total}</p>
                    <p className="text-[11px] text-slate-500">Total</p>
                  </div>
                </div>
                <ul className="w-28 shrink-0 space-y-2 text-[13px]">
                  <li className="flex items-center gap-2">
                    <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: CHART_BLUE }} />
                    <span className="font-medium text-navy-900">Email</span>
                  </li>
                  <li className="pl-[18px] text-slate-500">
                    {emailCount} ({emailShare}%)
                  </li>
                  <li className="flex items-center gap-2">
                    <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: CHART_GREEN }} />
                    <span className="font-medium text-navy-900">SMS</span>
                  </li>
                  <li className="pl-[18px] text-slate-500">
                    {smsCount} ({smsShare}%)
                  </li>
                </ul>
              </>
            )}
          </div>
        </section>

        <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <h3 className="text-[15px] font-bold text-navy-900">Accepted vs Failed</h3>
          <p className="text-xs text-slate-500">Provider acceptance does not confirm recipient delivery.</p>
          <div className="mt-1 h-56">
            {loading ? (
              <p className="flex h-full items-center justify-center text-sm text-slate-500">Loading chart…</p>
            ) : error && !analytics ? (
              <p className="flex h-full items-center justify-center text-sm text-red-600">Could not load analytics.</p>
            ) : (
              <ResponsiveContainer initialDimension={{ width: 1, height: 1 }} width="100%" height="100%">
                <BarChart data={outcomeData} margin={{ top: 20, right: 8, left: 0, bottom: 0 }} barCategoryGap="30%">
                  <CartesianGrid strokeDasharray="3 3" stroke={GRID} vertical={false} />
                  <XAxis dataKey="name" tick={{ fontSize: 12, fill: TICK }} axisLine={{ stroke: GRID }} tickLine={false} />
                  <YAxis tick={{ fontSize: 11, fill: TICK }} axisLine={false} tickLine={false} allowDecimals={false} />
                  <Tooltip contentStyle={tooltipStyle} cursor={{ fill: '#f1f5f9' }} />
                  <Bar dataKey="count" radius={[6, 6, 0, 0]} maxBarSize={110}>
                    <Cell fill={CHART_GREEN} />
                    <Cell fill={CHART_RED} />
                    <LabelList dataKey="count" position="top" style={{ fontSize: 12, fontWeight: 700, fill: '#0f2040' }} />
                  </Bar>
                </BarChart>
              </ResponsiveContainer>
            )}
          </div>
          <div className="mt-1 flex flex-wrap justify-center gap-5 text-xs text-slate-600">
            <span className="inline-flex items-center gap-1.5">
              <span className="h-2.5 w-2.5 rounded-full" style={{ background: CHART_GREEN }} /> Accepted
            </span>
            <span className="inline-flex items-center gap-1.5">
              <span className="h-2.5 w-2.5 rounded-full" style={{ background: CHART_RED }} /> Failed
            </span>
          </div>
        </section>

        <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <h3 className="text-[15px] font-bold text-navy-900">Daily volume ({rangeDays} days)</h3>
          <p className="text-xs text-slate-500">Notifications sent per day.</p>
          <div className="mt-1 h-56">
            {loading ? (
              <p className="flex h-full items-center justify-center text-sm text-slate-500">Loading chart…</p>
            ) : error && !analytics ? (
              <p className="flex h-full items-center justify-center text-sm text-red-600">Could not load analytics.</p>
            ) : (
              <ResponsiveContainer initialDimension={{ width: 1, height: 1 }} width="100%" height="100%">
                <LineChart data={dailyData} margin={{ top: 8, right: 8, left: -14, bottom: 0 }}>
                  <CartesianGrid strokeDasharray="3 3" stroke={GRID} vertical={false} />
                  <XAxis
                    dataKey="short"
                    tick={{ fontSize: 10, fill: TICK }}
                    axisLine={{ stroke: GRID }}
                    tickLine={false}
                    interval="preserveStartEnd"
                    minTickGap={24}
                  />
                  <YAxis tick={{ fontSize: 11, fill: TICK }} axisLine={false} tickLine={false} allowDecimals={false} />
                  <Tooltip contentStyle={tooltipStyle} labelFormatter={(_, p) => String(p?.[0]?.payload?.date ?? '')} />
                  {channelLogs.complete ? (
                    <>
                      <Line type="monotone" dataKey="Email" stroke={CHART_BLUE} strokeWidth={2} dot={{ r: 3, fill: CHART_BLUE }} />
                      <Line type="monotone" dataKey="SMS" stroke={CHART_GREEN} strokeWidth={2} dot={{ r: 3, fill: CHART_GREEN }} />
                    </>
                  ) : (
                    <Line type="monotone" dataKey="total" name="Notifications" stroke="#c8922a" strokeWidth={2} dot={{ r: 3, fill: '#c8922a' }} />
                  )}
                </LineChart>
              </ResponsiveContainer>
            )}
          </div>
          <div className="mt-1 flex flex-wrap justify-center gap-5 text-xs text-slate-600">
            {channelLogs.complete || loading ? (
              <>
                <span className="inline-flex items-center gap-1.5">
                  <span className="h-2.5 w-2.5 rounded-full" style={{ background: CHART_BLUE }} /> Email
                </span>
                <span className="inline-flex items-center gap-1.5">
                  <span className="h-2.5 w-2.5 rounded-full" style={{ background: CHART_GREEN }} /> SMS
                </span>
              </>
            ) : (
              <span className="inline-flex items-center gap-1.5">
                <span className="h-2.5 w-2.5 rounded-full bg-gold-500" /> Total per day
              </span>
            )}
          </div>
        </section>
      </div>

      {/* Filters & search */}
      <Card>
        <div className="mb-3 flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
          <div className="flex items-start gap-2.5">
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600" aria-hidden>
              <FiSliders className="h-4 w-4" />
            </span>
            <div>
              <h3 className="text-[15px] font-bold text-navy-900">Filters & search</h3>
              <p className="text-xs text-slate-500">Combine filters; search matches recipient, template, and message.</p>
            </div>
          </div>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={resetFilters}
              className="rounded-lg border border-gold-500/60 px-3.5 py-2 text-[13px] font-semibold text-gold-600 transition hover:bg-gold-50"
            >
              Reset filters
            </button>
            <button
              type="button"
              onClick={applyFilters}
              disabled={!draftDirty}
              className="rounded-lg bg-navy-800 px-3.5 py-2 text-[13px] font-semibold text-white transition hover:bg-navy-700 disabled:cursor-not-allowed disabled:opacity-50"
            >
              Apply filters
            </button>
          </div>
        </div>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-[180px_180px_200px_minmax(0,1fr)]">
          <label className="flex flex-col gap-1 text-xs font-medium text-slate-500">
            Type
            <select
              value={draft.type}
              onChange={(e) => setDraft((d) => ({ ...d, type: e.target.value }))}
              className="oc-input"
            >
              <option value="">All</option>
              <option value="email">Email</option>
              <option value="sms">SMS</option>
            </select>
          </label>
          <label className="flex flex-col gap-1 text-xs font-medium text-slate-500">
            Status
            <select
              value={draft.status}
              onChange={(e) => setDraft((d) => ({ ...d, status: e.target.value }))}
              className="oc-input"
            >
              <option value="">All</option>
              <option value="success">Provider accepted</option>
              <option value="failed">Failed</option>
            </select>
          </label>
          <label className="flex flex-col gap-1 text-xs font-medium text-slate-500">
            Date range
            <select
              value={draft.date}
              onChange={(e) => setDraft((d) => ({ ...d, date: e.target.value }))}
              className="oc-input"
            >
              <option value="">All time</option>
              <option value="today">Today</option>
              <option value="7days">Last 7 days</option>
            </select>
          </label>
          <label className="flex flex-col gap-1 text-xs font-medium text-slate-500">
            Search
            <span className="relative block">
              <FiSearch className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden />
              <input
                type="search"
                value={draft.search}
                onChange={(e) => setDraft((d) => ({ ...d, search: e.target.value }))}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') {
                    e.preventDefault()
                    applyFilters()
                  }
                }}
                placeholder="Recipient, name, or email…"
                className="oc-input pl-9"
              />
            </span>
          </label>
        </div>
      </Card>

      {/* Recent activity */}
      <Card
        title="Recent activity"
        subtitle="Latest 10 deliveries — click a row for payload & retry timeline."
        actions={
          <button
            type="button"
            onClick={handleExport}
            disabled={exporting || loading}
            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] font-semibold text-navy-800 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
          >
            <FiDownload className="h-4 w-4" aria-hidden />
            {exporting ? 'Exporting…' : 'Export logs'}
          </button>
        }
      >
        <NotificationTable
          rows={recentRows}
          loading={loading}
          emptyText="No notifications logged yet."
          enableRetry
          retryingIds={retryingIds}
          onRetry={handleRetry}
          onRowClick={(id) => setDetailId(id)}
        />
      </Card>

      {/* Full history */}
      <Card
        title="Notification history"
        subtitle="Paginated audit trail — click a row to open the inspection modal (payload JSON + history)."
        actions={
          <p className="text-xs text-slate-500">
            Page {pagination.page} of {pagination.pages} · {pagination.total} matching
          </p>
        }
      >
        <NotificationTable
          rows={rows}
          loading={loading || listLoading}
          emptyText={emptyHistoryMsg}
          enableRetry
          retryingIds={retryingIds}
          onRetry={handleRetry}
          onRowClick={(id) => setDetailId(id)}
        />
        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-4">
          <button
            type="button"
            disabled={loading || listLoading || page <= 1}
            onClick={() => loadPageOnly(page - 1)}
            className="oc-btn-secondary px-4 py-2 text-sm"
          >
            Previous
          </button>
          <span className="inline-flex items-center gap-1.5 text-xs text-slate-500">
            <FiCalendar className="h-3.5 w-3.5" aria-hidden />
            {rangeLabel(rangeDays)}
          </span>
          <button
            type="button"
            disabled={loading || listLoading || page >= (pagination.pages || 1)}
            onClick={() => loadPageOnly(page + 1)}
            className="oc-btn-secondary px-4 py-2 text-sm"
          >
            Next
          </button>
        </div>
      </Card>

      <NotificationDetailModal
        notificationId={detailId}
        open={detailId != null}
        onClose={() => setDetailId(null)}
      />
    </div>
  )
}
