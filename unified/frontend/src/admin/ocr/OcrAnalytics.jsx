/**
 * OroConnect — OCR analytics dashboard (admin).
 *
 * Visual target: light-workspace screenshot (white cards, navy headings, slate text).
 * Data contract (real backend, unchanged):
 *   GET /ocr/analytics -> analytics { total_scans, success_rate, failed_scans,
 *     success_count, avg_processing_time (ms), most_used_id_type,
 *     confidence_distribution {high,medium,low}, scans_today, daily_trend[] }
 *   GET /ocr/recent     -> scans[<=30] { id, id_type, confidence, processing_time_ms,
 *     status, created_at, extracted_* }
 *
 * Honesty notes (frontend-only derivations, no backend changes):
 * - Confidence is a CATEGORICAL enum (high/medium/low) produced by
 *   OCRService::calculateConfidence (high = 4/4 fields, medium = 2-3, low = <2).
 *   There is no numeric percentage in the API, so badges/legend show the real
 *   category labels — never fabricated "72%" values.
 * - The API has no server-side date-range filter; daily_trend is fixed to the
 *   last 14 days. The Last 7 / Last 14 Days control is a CLIENT-SIDE display
 *   window over already-loaded data (daily chart + recent table + ID usage).
 *   KPI cards always show global all-time backend aggregates.
 * - ID Type Usage is grouped client-side from loaded recent rows (capped at 30
 *   by the API). Only the three backend-allowed types are shown
 *   (national_id, postal_id, drivers_license); zero-count supported types are
 *   listed explicitly rather than inventing philhealth/passport/etc.
 * - No previous-period comparison exists in the API, so KPI cards show neutral
 *   secondary labels instead of fabricated trend percentages.
 */
import { useCallback, useEffect, useMemo, useState } from 'react'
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
import { FiAlertCircle, FiCalendar, FiCheckCircle, FiClock, FiCreditCard, FiMaximize, FiRefreshCw } from 'react-icons/fi'

import api from '../../api/axios.js'
import { useIdentityPolicyRestriction } from '../../components/IdentityPolicyContext.jsx'
import Card from '../../components/Card.jsx'
import StatCard from '../../components/StatCard.jsx'
import { Alert } from '../../components/Alert.jsx'
import EmptyState from '../../components/EmptyState.jsx'
import OcrDetailModal from './OcrDetailModal.jsx'
import OcrTable from './OcrTable.jsx'

/** ID types accepted by the backend (OcrController::ALLOWED_ID_TYPES). */
const KNOWN_ID_TYPES = ['national_id', 'postal_id', 'drivers_license']

const CONF_META = [
  { key: 'high', label: 'High', hint: 'all 4 fields', color: '#22C55E' },
  { key: 'medium', label: 'Medium', hint: '2–3 fields', color: '#F59E0B' },
  { key: 'low', label: 'Low', hint: 'fewer than 2', color: '#EF4444' },
]

const OUTCOME_COL = { success: '#22C55E', failed: '#EF4444' }

const tooltipStyle = {
  backgroundColor: '#FFFFFF',
  border: '1px solid #E5E7EB',
  borderRadius: 8,
  color: '#0F2040',
  fontSize: 12,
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

/** Zero-fill the last `days` days from a backend daily_trend list. */
function fillLastNDays(dailyTrend, days) {
  const rows = Array.isArray(dailyTrend) ? dailyTrend : []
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

function ChartCard({ title, subtitle, action, loading, empty, height = 240, children }) {
  const restricted = useIdentityPolicyRestriction()
  if (restricted) empty = 'Data unavailable pending institutional authorization. No OCR records were queried.'
  return (
    <Card className="min-w-0 p-4 sm:p-5">
      <div className="mb-1 flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <h3 className="text-[15px] font-bold text-navy-800">{title}</h3>
          {subtitle ? <p className="mt-0.5 text-xs text-slate-500">{subtitle}</p> : null}
        </div>
        {action}
      </div>
      <div className="w-full min-w-0 overflow-hidden" style={{ height: restricted ? 110 : height }}>
        {loading ? (
          <div className="flex h-full items-center justify-center text-sm text-slate-400">Loading chart…</div>
        ) : empty ? (
          <div className="flex h-full items-center justify-center px-4 text-center text-sm text-slate-400">{empty}</div>
        ) : (
          children
        )}
      </div>
    </Card>
  )
}

function KpiSkeleton() {
  return (
    <div className="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5">
      {Array.from({ length: 5 }).map((_, i) => (
        <div key={i} className="animate-pulse rounded-xl border border-slate-200 bg-white p-3.5 shadow-soft">
          <div className="h-3 w-24 rounded bg-slate-100" />
          <div className="mt-2 h-7 w-20 rounded bg-slate-100" />
          <div className="mt-2 h-3 w-28 rounded bg-slate-100" />
        </div>
      ))}
    </div>
  )
}

export default function OcrAnalytics() {
  const identityRestricted = useIdentityPolicyRestriction()
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)
  const [error, setError] = useState('')
  const [analytics, setAnalytics] = useState(null)
  const [rows, setRows] = useState([])
  const [detailId, setDetailId] = useState(null)
  // Display window (days) applied client-side to loaded data only.
  const [rangeDays, setRangeDays] = useState(14)

  const load = useCallback(async (isRefresh = false) => {
    if (identityRestricted) { setLoading(false); setRefreshing(false); setAnalytics(null); setRows([]); return }
    if (isRefresh) setRefreshing(true)
    else setLoading(true)
    setError('')
    try {
      const [a, r] = await Promise.all([api.get('/ocr/analytics'), api.get('/ocr/recent?limit=30')])
      if (!a.data?.success) throw new Error(a.data?.message || 'Analytics failed.')
      if (!r.data?.success) throw new Error(r.data?.message || 'Recent scans failed.')
      setAnalytics(a.data?.data?.analytics ?? null)
      setRows(Array.isArray(r.data?.data?.scans) ? r.data.data.scans : [])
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

  const totalScans = Number(analytics?.total_scans ?? 0)
  const successCount = Number(analytics?.success_count ?? Math.max(0, totalScans - Number(analytics?.failed_scans ?? 0)))
  const failedScans = Number(analytics?.failed_scans ?? 0)
  const scansToday = Number(analytics?.scans_today ?? 0)

  const confData = useMemo(() => {
    const d = analytics?.confidence_distribution || { high: 0, medium: 0, low: 0 }
    return CONF_META.map((m) => ({ ...m, value: Number(d[m.key] || 0) }))
  }, [analytics])
  const hasConfidenceData = confData.some((x) => x.value > 0)
  const confTotal = confData.reduce((s, x) => s + x.value, 0)

  const outcomeData = useMemo(
    () => [
      { name: 'Success', key: 'success', count: successCount },
      { name: 'Failed', key: 'failed', count: failedScans },
    ],
    [successCount, failedScans],
  )

  const fullTrend = useMemo(() => fillLastNDays(analytics?.daily_trend, 14), [analytics])
  const volumeData = useMemo(() => fullTrend.slice(14 - rangeDays), [fullTrend, rangeDays])
  const rangeLabel = useMemo(() => {
    if (fullTrend.length === 0) return '—'
    return `${fmtRangeDay(fullTrend[0].date)} - ${fmtRangeDay(fullTrend[fullTrend.length - 1].date)}`
  }, [fullTrend])

  // Client-side window filter for the recent table + ID usage (loaded rows only).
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
      const t = String(r.id_type || '').toLowerCase()
      if (!t) return
      counts.set(t, (counts.get(t) ?? 0) + 1)
    })
    return [...counts.entries()]
      .map(([type, count]) => ({ type, count }))
      .sort((a, b) => b.count - a.count)
  }, [windowedRows])
  const maxUsage = Math.max(1, ...idUsage.map((x) => x.count))

  const showCharts = !loading && !error && totalScans > 0
  const busy = loading || refreshing

  return (
    <div className="min-w-0 space-y-4">
      {/* Page header */}
      <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div className="flex min-w-0 items-start gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900">
            <FiMaximize className="h-6 w-6" aria-hidden />
          </span>
          <div className="min-w-0">
            <h1 className="text-2xl font-bold tracking-tight text-navy-900">OCR Analytics</h1>
            <p className="mt-0.5 text-sm text-slate-500">
              Monitor identity extraction operations — quality (confidence), performance, and failures over time.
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
          <span className="font-semibold">Failed to load OCR analytics. </span>
          {error}{' '}
          <button type="button" onClick={() => load(true)} className="ml-1 font-semibold underline">
            Retry
          </button>
        </Alert>
      ) : null}

      {/* KPI cards */}
      {loading && !analytics ? (
        <KpiSkeleton />
      ) : (
        <div className="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5">
          <StatCard
            label="Total Scans"
            value={String(totalScans)}
            subtle={`${successCount} succeeded · all time`}
            icon={FiMaximize}
            tone="blue"
          />
          <StatCard
            label="Success Rate"
            value={`${analytics?.success_rate ?? 0}%`}
            subtle={`${successCount} of ${totalScans} scans`}
            icon={FiCheckCircle}
            tone="green"
          />
          <StatCard
            label="Failed Scans"
            value={String(failedScans)}
            subtle={failedScans === 0 ? 'No failures logged' : `of ${totalScans} total scans`}
            icon={FiAlertCircle}
            tone="red"
          />
          <StatCard
            label="Avg Processing Time"
            value={`${analytics?.avg_processing_time ?? 0} ms`}
            subtle="All-time average"
            icon={FiClock}
            tone="gold"
          />
          <StatCard
            label="Most Used ID Type"
            value={String(analytics?.most_used_id_type ?? '—')}
            subtle={`Used today: ${scansToday} · Overall: ${totalScans} scans`}
            icon={FiCreditCard}
            tone="purple"
          />
        </div>
      )}

      {!identityRestricted && !loading && !error && totalScans === 0 ? (
        <Card className="p-0">
          <EmptyState
            title="No OCR scan data for this period."
            description="Scans from resident ID uploads will appear here once OCR logging records exist."
          />
        </Card>
      ) : null}

      {showCharts || identityRestricted ? (
        <div className="grid min-w-0 grid-cols-1 gap-4 lg:grid-cols-3">
          <ChartCard
            title="Confidence Distribution"
            subtitle="Distribution of OCR confidence scores."
            loading={false}
            empty={hasConfidenceData ? null : 'No confidence breakdown yet.'}
            height={250}
          >
            {hasConfidenceData ? (
              <div className="flex h-full flex-col gap-2 sm:flex-row sm:items-center">
                <div className="relative h-full min-w-0 flex-1">
                  <ResponsiveContainer initialDimension={{ width: 1, height: 1 }} width="100%" height="100%" minWidth={0}>
                    <PieChart>
                      <Pie
                        data={confData}
                        dataKey="value"
                        nameKey="label"
                        cx="50%"
                        cy="50%"
                        innerRadius="62%"
                        outerRadius="92%"
                        paddingAngle={2}
                        strokeWidth={0}
                      >
                        {confData.map((x) => (
                          <Cell key={x.key} fill={x.color} />
                        ))}
                      </Pie>
                      <Tooltip contentStyle={tooltipStyle} />
                    </PieChart>
                  </ResponsiveContainer>
                  <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                    <span className="text-3xl font-bold tabular-nums text-navy-900">{confTotal}</span>
                    <span className="text-xs text-slate-500">Total Scans</span>
                  </div>
                </div>
                <ul className="w-full shrink-0 space-y-2.5 sm:w-36">
                  {confData.map((x) => (
                    <li key={x.key} className="text-xs">
                      <span className="flex items-center gap-2 font-medium text-navy-800">
                        <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: x.color }} />
                        {x.label} ({x.hint})
                      </span>
                      <span className="pl-[18px] tabular-nums text-slate-500">
                        {x.value} ({confTotal > 0 ? Math.round((x.value / confTotal) * 100) : 0}%)
                      </span>
                    </li>
                  ))}
                </ul>
              </div>
            ) : null}
          </ChartCard>

          <ChartCard
            title="Success vs Failed Scans"
            subtitle="Comparison of successful and failed OCR scans."
            loading={false}
            empty={totalScans > 0 ? null : 'No scan outcomes yet.'}
            height={250}
          >
            {totalScans > 0 ? (
              <div className="flex h-full flex-col">
                <div className="min-h-0 flex-1">
                  <ResponsiveContainer initialDimension={{ width: 1, height: 1 }} width="100%" height="100%" minWidth={0}>
                    <BarChart data={outcomeData} margin={{ top: 16, right: 8, left: 0, bottom: 0 }}>
                      <CartesianGrid stroke="#EEF1F5" vertical={false} />
                      <XAxis dataKey="name" tick={{ fill: '#64748B', fontSize: 11 }} axisLine={{ stroke: '#E5E7EB' }} tickLine={false} />
                      <YAxis tick={{ fill: '#64748B', fontSize: 11 }} axisLine={false} tickLine={false} allowDecimals={false} />
                      <Tooltip cursor={{ fill: '#F8FAFC' }} contentStyle={tooltipStyle} />
                      <Bar dataKey="count" radius={[6, 6, 0, 0]} barSize={64}>
                        {outcomeData.map((x) => (
                          <Cell key={x.key} fill={OUTCOME_COL[x.key]} />
                        ))}
                        <LabelList dataKey="count" position="top" fill="#0F2040" fontSize={12} fontWeight={700} />
                      </Bar>
                    </BarChart>
                  </ResponsiveContainer>
                </div>
                <div className="flex items-center justify-center gap-5 pt-1 text-xs text-slate-500">
                  <span className="inline-flex items-center gap-1.5">
                    <span className="h-2.5 w-2.5 rounded-full bg-[#22C55E]" /> Success
                  </span>
                  <span className="inline-flex items-center gap-1.5">
                    <span className="h-2.5 w-2.5 rounded-full bg-[#EF4444]" /> Failed
                  </span>
                </div>
              </div>
            ) : null}
          </ChartCard>

          <ChartCard
            title="Daily Volume"
            subtitle="Total OCR scans per day."
            loading={false}
            empty={null}
            height={250}
          >
            <div className="flex h-full flex-col">
              <div className="min-h-0 flex-1">
                <ResponsiveContainer initialDimension={{ width: 1, height: 1 }} width="100%" height="100%" minWidth={0}>
                  <LineChart data={volumeData} margin={{ top: 8, right: 12, left: 0, bottom: 0 }}>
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
                    <Line type="monotone" dataKey="count" name="Scans" stroke="#D97706" strokeWidth={2} dot={{ r: 3, fill: '#D97706' }} />
                  </LineChart>
                </ResponsiveContainer>
              </div>
            </div>
          </ChartCard>
        </div>
      ) : null}

      {/* Bottom section */}
      <div className="grid min-w-0 grid-cols-1 gap-4 lg:grid-cols-3">
        <Card
          className="min-w-0 p-4 sm:p-5 lg:col-span-2"
          title="Recent OCR Scans"
          subtitle="Latest identity extraction attempts."
        >
          <OcrTable rows={windowedRows} loading={loading} onRowClick={(id) => setDetailId(id)} />
        </Card>

        <Card className="min-w-0 p-4 sm:p-5" title="ID Type Usage" subtitle="Breakdown of scanned ID types.">
          {loading ? (
            <div className="space-y-3 py-2">
              {Array.from({ length: 3 }).map((_, i) => (
                <div key={i} className="h-5 animate-pulse rounded bg-slate-100" />
              ))}
            </div>
          ) : windowedRows.length === 0 ? (
            <p className="py-6 text-center text-sm text-slate-400">{identityRestricted ? 'Scan history is restricted; no records were queried.' : 'No OCR scan data for this period.'}</p>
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
      </div>

      <OcrDetailModal
        scanId={detailId}
        open={detailId != null}
        onClose={() => setDetailId(null)}
        scanIds={windowedRows.map((r) => r.id)}
        onNavigate={(id) => setDetailId(id)}
      />
    </div>
  )
}
