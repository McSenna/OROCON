import { useEffect, useState } from 'react'
import api from '../../api/axios.js'
import Modal from '../../components/Modal.jsx'

const names = { appointments: 'Appointments', documents: 'Document requests', complaints: 'Complaints' }
const modules = { appointments: '/appointments', documents: '/documents', complaints: '/complaints' }
const label = value => String(value).replaceAll('_', ' ')
function date(value) {
  if (!value) return 'Not recorded'
  const d = new Date(/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d(?:\.\d+)?$/.test(value) ? value.replace(' ', 'T') + 'Z' : value)
  return Number.isNaN(d.getTime()) ? 'Not recorded' : new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium', timeStyle: 'short' }).format(d)
}

export default function ResidentServiceHistory({ residentId }) {
  // Key the complete scope so neither stale data nor an open dialog crosses residents.
  return <History key={residentId} residentId={residentId} />
}
function History({ residentId }) {
  const [enabled, setEnabled] = useState(false), [refresh, setRefresh] = useState(0)
  const [filters, setFilters] = useState({ service: '', status: '', q: '', from: '', through: '', sort: 'newest', page: 1, per_page: 25 })
  const [state, setState] = useState({ key: '', data: null, error: '' }), [selected, setSelected] = useState(null)
  const key = JSON.stringify({ residentId, filters, refresh })
  const data = state.key === key ? state.data : null
  const busy = enabled && state.key !== key
  useEffect(() => {
    if (!enabled) return
    const controller = new AbortController(); let retired = false
    const { residentId: id, filters: query } = JSON.parse(key)
    api.get('/admin/services/resident-usage', { params: { resident_id: id, ...query }, signal: controller.signal }).then(response => {
      if (retired) return
      const value = response.data?.data
      if (response.data.success === false || value?.contract !== 'resident-service-history.v1' || Number(value.profile?.id) !== Number(id)
        || !value.summary?.services || !Array.isArray(value.transactions) || !value.pagination || value.snapshot_consistent !== true) throw Error('Invalid history')
      setState({ key, data: value, error: '' })
    }).catch(() => { if (!retired) setState({ key, data: null, error: 'Service history unavailable. No zero counts inferred. Refresh to try again.' }) })
    return () => { retired = true; controller.abort() }
  }, [enabled, key])
  function change(name, value) { setSelected(null); setFilters(previous => ({ ...previous, [name]: value, page: name === 'page' ? value : 1 })) }
  return <section className="oc-workflow mt-5 space-y-4 rounded-xl border border-slate-200 bg-white p-4" aria-label="Resident service usage">
    <div className="flex flex-wrap items-center justify-between gap-3"><div><h2 className="text-lg font-bold text-navy-900">Resident service usage</h2><p className="text-sm text-slate-600">Appointments, documents and complaints linked to this resident. Times are in Manila.</p></div>
      <button className="oc-btn-secondary" disabled={busy} onClick={() => { setEnabled(true); setRefresh(n => n + 1) }}>{enabled ? 'Refresh service history' : 'Load service history'}</button></div>
    {enabled && <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <label>Service type<select value={filters.service} onChange={e => change('service', e.target.value)}><option value="">All services</option>{Object.entries(names).map(([key, name]) => <option key={key} value={key}>{name}</option>)}</select></label>
      <label>Current status<select value={filters.status} onChange={e => change('status', e.target.value)}><option value="">All statuses</option>{['pending','approved','confirmed','completed','cancelled','rejected','no_show','in_progress','ready_for_pickup','released','received','under_review','resolved','closed'].map(status => <option key={status} value={status}>{label(status)}</option>)}</select></label>
      <label>Search reference or document type<input maxLength={150} value={filters.q} onChange={e => change('q', e.target.value)} /></label>
      <label>Submitted from<input type="date" value={filters.from} onChange={e => change('from', e.target.value)} /></label>
      <label>Submitted through<input type="date" value={filters.through} onChange={e => change('through', e.target.value)} /></label>
      <label>History order<select value={filters.sort} onChange={e => change('sort', e.target.value)}><option value="newest">Newest first</option><option value="oldest">Oldest first</option></select></label>
    </div>}
    {busy && <p role="status">Loading resident service history…</p>}
    {state.key === key && state.error && <p role="alert">{state.error}</p>}
    {data && <>
      <div className="rounded-lg bg-slate-50 p-3 text-sm"><p>Masterlist: <strong>{label(data.profile.verification_status || 'not recorded')}</strong> · Account: <strong>{label(data.profile.account_verification_status || 'unlinked')}</strong></p><p>Registration date: {date(data.profile.registration_date)}</p><p>All recorded service transactions: <strong>{data.summary.total_transactions}</strong></p><p>Most recent: {data.summary.most_recent ? `${data.summary.most_recent.reference} · ${date(data.summary.most_recent.submitted_at)}` : 'No service transactions recorded'}</p></div>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">{Object.entries(names).map(([key, name]) => <div key={key} className="rounded-xl border border-slate-200 p-3"><h3 className="font-semibold">{name}</h3><p className="text-2xl font-bold text-navy-900">{data.summary.services[key]?.total}</p><dl className="text-sm">{Object.entries(data.summary.services[key]?.statuses || {}).map(([status, count]) => <div key={status} className="flex justify-between gap-3"><dt>{label(status)}</dt><dd>{count}</dd></div>)}</dl></div>)}</div>
      <p className="text-sm text-slate-600">Lifetime totals use current saved statuses. Filters below affect the transaction list, not those totals. Missing completion dates are not inferred.</p>
      <div className="overflow-x-auto"><table className="w-full"><thead><tr>{['Reference', 'Service / document', 'Submitted (Manila)', 'Current status', 'Completed (Manila)', 'Details'].map(name => <th key={name}>{name}</th>)}</tr></thead>
        <tbody>{data.transactions.map(row => <tr key={`${row.service}:${row.transaction_id}`}><td>{row.reference}</td><td>{row.document_type}</td><td>{date(row.submitted_at)}</td><td>{label(row.status)}</td><td>{date(row.completed_at)}</td><td><button className="oc-btn-secondary" onClick={() => setSelected(row)}>View {row.reference}</button></td></tr>)}</tbody></table></div>
      {!data.transactions.length && <p>No service transactions match these filters.</p>}
      <div className="flex flex-wrap items-center gap-3"><button className="oc-btn-secondary" disabled={busy || filters.page <= 1} onClick={() => change('page', filters.page - 1)}>Previous service records</button><span>Page {data.pagination.page} of {data.pagination.pages} · {data.pagination.total} matching transactions</span><button className="oc-btn-secondary" disabled={busy || filters.page >= data.pagination.pages} onClick={() => change('page', filters.page + 1)}>Next service records</button></div>
      {selected && <Modal open onClose={() => setSelected(null)} title={`Transaction ${selected.reference}`}>
        <dl className="space-y-2"><div><dt>Service</dt><dd>{selected.document_type}</dd></div><div><dt>Current status</dt><dd>{label(selected.status)}</dd></div><div><dt>Submitted (Manila)</dt><dd>{date(selected.submitted_at)}</dd></div><div><dt>Completed (Manila)</dt><dd>{date(selected.completed_at)}</dd></div></dl>
        <a className="oc-btn-primary mt-3 inline-flex" href={`${modules[selected.service]}?transaction=${selected.transaction_id}`}>Open full {names[selected.service].toLowerCase()} record</a>
        <p className="mt-3 text-sm">The existing service module checks your permissions and opens this exact saved transaction for full details and authorized processing.</p>
      </Modal>}
    </>}
  </section>
}
