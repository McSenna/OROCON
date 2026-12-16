import { useCallback, useEffect, useRef, useState } from 'react'
import { Bar, BarChart, CartesianGrid, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import api from '../api/axios.js'
import { bucketTrend, periodDates, validAdministrativeReport } from './reportingPeriod.js'
import { TransactionRecords } from '../admin/residents/ResidentRecords.jsx'
import { DaySlotSummary } from './DashboardNotices.jsx'
import { prepareSelectedReportPrint } from '../utils/selectedReportPrint.js'
import OperationalSummary from '../components/OperationalSummary.jsx'

const types = ['Barangay Business Clearance', 'Barangay Certification', 'Certificate of Indigency']
const money = n => `PHP ${(n / 100).toFixed(2)}`
function Chart({ title, rows, currency = false, bars = false }) {
  const C = bars ? BarChart : LineChart
  return <section className="oc-chart-card"><h3>{title}</h3>
    {!rows.length ? <p>No records in this period.</p> : <><div style={{ height: 210 }} aria-hidden="true"><ResponsiveContainer initialDimension={{ width: 1, height: 1 }} width="100%" height="100%"><C data={rows}><CartesianGrid strokeDasharray="3 3" /><XAxis dataKey="day" /><YAxis allowDecimals={false} /><Tooltip formatter={v => currency ? money(v) : v} />{bars ? <Bar dataKey="total" fill="#183650" /> : <Line type="monotone" dataKey="total" stroke="#183650" dot={false} />}</C></ResponsiveContainer></div>
      <details data-oc-print-expand><summary>View exact chart values</summary><table><thead><tr><th>Period / category</th><th>{currency ? 'PHP centavos' : 'Count'}</th></tr></thead><tbody>{rows.map(r => <tr key={r.day}><td>{r.day}</td><td>{r.total}</td></tr>)}</tbody></table></details></>}
  </section>
}
function LegacySnapshot({ data }) {
  return <><p>{data.definition}</p>{Object.entries(data.groups).map(([group, counts]) => <div key={group}><h2>{group}</h2>{Object.entries(counts).map(([state, n]) => <p key={state}>{state}: {n}</p>)}{!Object.keys(counts).length && <p>No rows in this cohort.</p>}</div>)}
    <p>{data.resident_definition}</p><h2>Receipt cohort (centavos)</h2>{Object.entries(data.financial).map(([k, v]) => <p key={k}>{v}</p>)}<p>{data.financial_events_definition}</p>{Object.entries(data.financial_events ?? {}).map(([k, v]) => <p key={k}>{v}</p>)}</>
}
export default function ServiceAnalytics({ autoLoad = false, overview = false, title = 'Service analytics', children }) {
  const [dates, setDates] = useState(() => periodDates('month'))
  const [period, setPeriod] = useState('month')
  const [filters, setFilters] = useState({ document_type: '', request_status: '', resident_status: '', purok: '', payment_status: '' })
  const [grain, setGrain] = useState('day'), [data, setData] = useState(null), [error, setError] = useState(''), [busy, setBusy] = useState(false)
  const generation = useRef(0), controller = useRef(null)
  const report = useRef(null), printCleanup = useRef(null)
  const load = useCallback(async e => {
    e?.preventDefault(); const token = ++generation.current; controller.current?.abort(); const c = new AbortController(); controller.current = c
    const current = () => token === generation.current && !c.signal.aborted
    setBusy(true); setError(''); setData(null)
    try { const r = await api.get('/admin/services/analytics', { params: { ...dates, ...filters }, signal: c.signal }); if (!current()) return
      const v = r.data.data
      if (r.data.success === false || v?.snapshot_consistent !== true || !v.groups || !v.financial || (autoLoad && v.details?.contract !== 'administrative-analytics.v1')) throw Error('Invalid snapshot')
      if (v.details && !validAdministrativeReport(v.details)) throw Error('Incomplete detailed report')
      setData(v)
    } catch { if (current()) setError('Report unavailable. Please try again; no totals are shown.') }
    finally { if (current()) setBusy(false) }
  }, [dates, filters, autoLoad])
  const initialLoader = useRef(load)
  useEffect(() => { initialLoader.current = load }, [load])
  // Initial load only. Editing several filters must not send partial reports or
  // clear the focused input through an automatic request after each keystroke.
  useEffect(() => { if (autoLoad) void initialLoader.current() }, [autoLoad])
  useEffect(() => () => { controller.current?.abort(); printCleanup.current?.() }, [])
  const printReport = () => {
    if (!data || busy) return
    try { printCleanup.current?.(); printCleanup.current = prepareSelectedReportPrint(report.current); window.print() }
    catch { printCleanup.current?.(); setError('Print preview could not be opened. Report data has not changed.') }
  }
  const invalidate = () => { generation.current++; controller.current?.abort(); setBusy(false); setData(null); setError('') }
  const filter = (key, value) => { invalidate(); setFilters(f => ({ ...f, [key]: value })) }
  const d = data?.details
  const periodContext = 'Created in selected period'
  const summary = d ? [
    { key: 'residents', title: 'Total residents', value: d.residents.total_records, context: 'Current resident masterlist' },
    { key: 'residents', title: 'Registered residents', value: d.residents.registered_residents, context: 'Current linked resident records' },
    { key: 'documents', title: 'Pending documents', value: d.documents.status.pending ?? 0, context: periodContext, tone: 'gold' },
    { key: 'approved', title: 'Approved documents', value: d.documents.status.approved ?? 0, context: periodContext, tone: 'green' },
    { key: 'appointments', title: 'Upcoming appointments', value: d.upcoming_appointments, context: 'Scheduled within selected dates' },
    { key: 'complaints', title: 'Open complaints', value: ['pending', 'received', 'under_review', 'in_progress'].reduce((n, k) => n + (d.services.complaints[k] ?? 0), 0), context: periodContext, tone: 'gold' },
    { key: 'verification', title: 'Pending registrations', value: d.registration_backlog.pending_accounts, context: 'Current account review backlog', tone: 'gold' },
    { key: 'verification', title: 'Verified active residents', value: d.residents.verified_active, context: 'Current resident records', tone: 'green' },
  ] : []
  const stats = d ? [
    ['Total resident records (current)', d.residents.total_records], ['Registered residents (current)', d.residents.registered_residents], ['Verified active residents (current)', d.residents.verified_active],
    ['New resident records', d.residents.new_resident_records], ['New resident accounts', Object.values(d.accounts_created).reduce((a, b) => a + b, 0)], ['Pending new accounts', d.accounts_created.pending ?? 0],
    ['Pending registrations (current)', d.registration_backlog.pending_accounts], ['Registrations requiring correction (current)', d.registration_backlog.correction_requested], ['Registrations in manual review (current)', d.registration_backlog.admin_review], ['Document requests', d.documents.total],
    ['Automatically approved requests', d.documents.automatically_approved], ['Pending / exceptional requests', d.documents.status.pending ?? 0], ['Documents in preparation', d.documents.preparation],
    ['Ready for pickup', d.documents.status.ready_for_pickup ?? 0], ['Released documents', d.documents.status.released ?? 0], ['Saved expected fees (not revenue)', money(d.expected_fees.expected_centavos)],
    ['Unpaid requests', d.payment_states.unpaid ?? 0], ['Unpaid saved amount due', money(d.expected_fees.unpaid_due_centavos)], ['Free requests', d.payment_states.free ?? 0], ['Unknown fees', d.expected_fees.unknown_fee_requests],
    ['Physical cash recorded', money(d.physical_payments.collected_centavos)], ['Refunds recorded', money(d.physical_payments.refunded_centavos)], ['Voids recorded', money(d.physical_payments.voided_centavos)], ['Net physical collections', money(d.physical_payments.net_centavos)], ['Digital receipts recorded', d.physical_payments.digital_receipts],
    ['Appointments created', Object.values(d.services.appointments).reduce((a, b) => a + b, 0)], ['Upcoming appointments in scheduled range', d.upcoming_appointments], ['Confirmed appointments', d.services.appointments.approved ?? 0], ['Completed appointments', d.services.appointments.completed ?? 0], ['Cancelled appointments', d.services.appointments.cancelled ?? 0], ['No-show appointments', d.services.appointments.no_show ?? 0],
    ['Complaints created', Object.values(d.services.complaints).reduce((a, b) => a + b, 0)], ['Received complaints', d.services.complaints.received ?? 0], ['Complaints under review', d.services.complaints.under_review ?? 0], ['Complaints in progress', d.services.complaints.in_progress ?? 0], ['Resolved complaints', d.services.complaints.resolved ?? 0], ['Closed complaints', d.services.complaints.closed ?? 0], ['Legacy pending complaints', d.services.complaints.pending ?? 0],
  ] : []
  return <section ref={report} className="oc-workflow oc-report-page"><header className="oc-page-heading"><div><p className="oc-eyebrow">{overview ? 'Barangay operations' : 'Reports & insights'}</p><h1>{title}</h1><p>{overview ? 'Residents, requests and services at a glance.' : 'Review service activity, collections and trends for a selected period.'}</p></div><span className="oc-period-tag">Asia/Manila</span></header>
    {busy && <div className="oc-report-state" role="status">Loading report…</div>}{error && <p role="alert">{error}</p>}
    {d && <><p className="oc-report-period">Reporting period: {d.from} through {d.through} · {d.timezone}. <span>Current resident and registration totals are labelled separately.</span></p><OperationalSummary items={summary} /></>}
    <form onSubmit={load} className="oc-report-filters print:hidden"><div className="oc-report-toolbar"><label>Reporting period<select value={period} onChange={e => { setPeriod(e.target.value); if (e.target.value !== 'custom') { invalidate(); setDates(periodDates(e.target.value)) } }}><option value="today">Today</option><option value="week">This week</option><option value="month">This month</option><option value="year">This year</option><option value="custom">Custom dates</option></select></label>
      <label>From (Manila)<input type="date" required value={dates.from} onChange={e => { invalidate(); setPeriod('custom'); setDates(v => ({ ...v, from: e.target.value })) }} /></label><label>Through (Manila)<input type="date" required value={dates.through} onChange={e => { invalidate(); setPeriod('custom'); setDates(v => ({ ...v, through: e.target.value })) }} /></label>
      <div className="oc-report-actions"><button className="oc-btn-primary" disabled={busy}>Apply Filters</button><button className="oc-btn-secondary" type="button" disabled={!data || busy} onClick={printReport}>Print selected report</button></div></div>
      <details className="oc-report-more-filters"><summary>More filters{Object.values(filters).filter(Boolean).length ? ` (${Object.values(filters).filter(Boolean).length} active)` : ''}</summary><div className="oc-filter-grid">
      <label>Document type<select value={filters.document_type} onChange={e => filter('document_type', e.target.value)}><option value="">All types</option>{types.map(t => <option key={t}>{t}</option>)}</select></label>
      <label>Request status<select value={filters.request_status} onChange={e => filter('request_status', e.target.value)}><option value="">All statuses</option>{['pending', 'in_progress', 'approved', 'ready_for_pickup', 'released', 'rejected'].map(t => <option key={t}>{t}</option>)}</select></label>
      <label>Resident status<select value={filters.resident_status} onChange={e => filter('resident_status', e.target.value)}><option value="">All resident statuses</option>{['active', 'inactive', 'moved_out', 'deceased'].map(t => <option key={t}>{t}</option>)}</select></label>
      <label>Purok<input value={filters.purok} maxLength={100} onChange={e => filter('purok', e.target.value)} /></label>
      <label>Payment status<select value={filters.payment_status} onChange={e => filter('payment_status', e.target.value)}><option value="">All payment states</option>{['paid', 'unpaid', 'free', 'refunded', 'voided', 'unknown', 'not_due'].map(t => <option key={t}>{t}</option>)}</select></label>
      </div></details>
    </form>
    {!busy && !error && !data && <p className="oc-report-state" role="status">Choose your dates and select Apply Filters to view the report.</p>}
    {children && <div data-oc-report-exclude className="oc-dashboard-operations">{children}</div>}
    {d ? <><details className="oc-report-detail oc-card" data-oc-print-expand open={overview ? undefined : true}><summary>Detailed statistics and applied filters</summary><p>Applied filters: {Object.entries(d.filters ?? {}).map(([key, value]) => `${key.replaceAll('_', ' ')}: ${value || 'All'}`).join('; ') || 'All'}</p><p>Document filters affect documents and finances. Snapshot loaded {d.generated_at_utc}; apply filters again to refresh.</p>
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">{stats.map(([label, value]) => <div key={label} className="oc-stat-detail"><h2>{label}</h2><strong>{value}</strong></div>)}</div></details>
      <label className="oc-report-interactive">Trend grouping<select value={grain} onChange={e => setGrain(e.target.value)}><option value="day">Daily</option><option value="week">Weekly (Monday)</option><option value="month">Monthly</option></select></label>
      <p className="hidden print:block">Trend grouping: {grain === 'week' ? 'Weekly (Monday)' : grain === 'month' ? 'Monthly' : 'Daily'}.</p>
      <div className="oc-chart-grid">{Object.entries(d.trends).map(([key, rows]) => <Chart key={key} title={key === 'physical_collections' ? 'Gross physical cash recorded' : key.replaceAll('_', ' ')} rows={bucketTrend(rows, grain, d.from, d.through)} currency={key === 'physical_collections'} />)}
        <Chart title="Requests by document type" bars rows={Object.entries(d.documents.types).map(([day, total]) => ({ day, total }))} /><Chart title="Document status distribution" bars rows={Object.entries(d.documents.status).map(([day, total]) => ({ day, total }))} />
        <Chart title="Current resident distribution by purok" bars rows={Object.entries(d.purok_distribution).map(([day, total]) => ({ day, total }))} /></div>
      <details data-oc-print-expand><summary>Exact statistic definitions and limitations</summary>{Object.entries(d.definitions).map(([key, value]) => <p key={key}>{value}</p>)}<p>Document cancellation is not an existing status. Slot availability uses the existing date-specific booking schedule, not a guess from appointment counts.</p></details>
      <TransactionRecords from={d.from} through={d.through} filters={d.filters ?? filters} />
      <DaySlotSummary date={d.through} />
    </> : data ? <LegacySnapshot data={data} /> : null}
  </section>
}
