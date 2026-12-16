import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/axios.js'

const tabs = { accounts: 'Linked Accounts', documents: 'Document Requests', appointments: 'Appointments', activity: 'Activity Logs' }
const idLabels = { national_id: 'National ID', drivers_license: "Driver’s License", postal_id: 'Postal ID' }

export default function DemoAccounts() {
  const [batch, setBatch] = useState('')
  const [view, setView] = useState('accounts')
  const [q, setQ] = useState('')
  const [page, setPage] = useState(1)
  const [retry, setRetry] = useState(0)
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [selected, setSelected] = useState(null)
  const generation = useRef(0)
  useEffect(() => {
    const request = ++generation.current
    const controller = new AbortController()
    api.get('/admin/demo-batches', { params: { ...(batch ? { batch } : {}), view, q, page }, signal: controller.signal })
      .then(({ data: result }) => {
        if (request !== generation.current) return
        if (!result?.success || !Array.isArray(result.data?.items)) throw new Error(result?.message || 'Invalid demo response.')
        setData(result.data)
      })
      .catch(err => { if (request === generation.current && !controller.signal.aborted) setError(err.response?.data?.message || err.message || 'Demo data unavailable.') })
      .finally(() => { if (request === generation.current) setLoading(false) })
    return () => { generation.current += 1; controller.abort() }
  }, [batch, view, q, page, retry])
  const change = (setter, value) => {
    // Invalidate immediately, before the next effect; a late response cannot replace the selection.
    generation.current += 1
    setter(value); setPage(1); setSelected(null); setData(null); setError(''); setLoading(true)
  }
  return <section className="space-y-4 p-4">
    <h1 className="text-2xl font-bold">DEMO Linked Accounts</h1>
    <p className="rounded bg-amber-100 p-3">Synthetic simulations only. Login is disabled. These are not human participants, operational bookings, issued documents, or SUS responses.</p>
    <p>Fabricated DEMO identities live outside the Resident Masterlist and real user accounts. They do not reserve Android registration links. ID types are simulation labels, not verified government IDs.</p>
    <p><Link to="/residents" className="underline">All residents and normal linked accounts</Link> · Demo requests and appointments stay outside operational totals.</p>
    <div className="flex flex-wrap gap-3">
      <label>Demo batch <select disabled={data?.configuration_available === false} aria-label="Demo batch" value={batch || data?.batch_id || ''} onChange={e => change(setBatch, e.target.value)}>
        {!data?.batches?.length && <option value="">No batches</option>}
        {data?.batches?.map(b => <option key={b.batch_id} value={b.batch_id}>{b.batch_id} ({b.status})</option>)}
      </select></label>
      <label>Search <input disabled={data?.configuration_available === false} aria-label="Search demo accounts" value={q} onChange={e => change(setQ, e.target.value)} placeholder="DEMO label or identifier" className="border p-1" /></label>
    </div>
    <nav aria-label="Demo views" className="flex flex-wrap gap-3">{Object.entries(tabs).map(([key, label]) => <button type="button" disabled={data?.configuration_available === false} key={key} aria-pressed={view === key} onClick={() => change(setView, key)} className="rounded border p-2 disabled:opacity-50">{label}</button>)}</nav>
    {loading && <p role="status">Loading demo records…</p>}
    {error && <div role="alert">{error} <button type="button" onClick={() => { setError(''); setLoading(true); setRetry(n => n + 1) }}>Retry</button></div>}
    {!loading && !error && data?.configuration_available === false && <p role="status" className="rounded-lg border border-slate-200 bg-white p-4">Synthetic demonstration data is not installed in this production database. Operational resident and service records are unchanged. No simulated accounts or bookings have been created.</p>}
    {!loading && !error && data && data.configuration_available !== false && <>
      <p>Demo accounts: {data.summary?.accounts ?? 0} · Simulated documents: {data.summary?.documents ?? 0} · Simulated appointments: {data.summary?.appointments ?? 0} · Simulated events: {data.summary?.events ?? 0}</p>
      <p>{data.total} matching records</p>
      {data.items.length === 0 ? <p>No demo records found.</p> : <div className="overflow-x-auto"><table className="w-full text-left"><thead><tr>{['Resident ID', 'Account', 'ID type', 'Demo activity', 'Details'].map(h => <th key={h}>{h}</th>)}</tr></thead>
        <tbody>{data.items.map(r => <tr key={r.event_id || r.operation_id || r.demo_account_id} className="border-t">
          <td>{r.demo_resident_id}</td><td><span>{r.display_name}</span><br />{r.account_label}<br /><span>DEMO association · Login disabled</span></td><td>{idLabels[r.id_type] || 'Unknown'}</td>
          <td><span>{r.action || r.details?.document_type || r.details?.reason || 'Linked demo account'}</span><br />{r.document_count ?? 0} documents · {r.appointment_count ?? 0} appointments · {r.activity_count ?? 0} events</td>
          <td><button type="button" onClick={() => setSelected(r)} className="underline">View details</button></td>
        </tr>)}</tbody></table></div>}
      <div className="flex gap-3"><button type="button" disabled={page <= 1} onClick={() => { setData(null); setLoading(true); setPage(p => p - 1) }}>Previous</button><span>Page {data.page} of {Math.max(1, data.pages)}</span><button type="button" disabled={page >= data.pages} onClick={() => { setData(null); setLoading(true); setPage(p => p + 1) }}>Next</button></div>
    </>}
    {selected && <aside aria-label="Demo record details" className="rounded border p-4"><h2>Simulated record</h2><p>Identity {selected.demo_resident_id} · Account {selected.demo_account_id} · Batch {selected.batch_id}</p><p>Generated at {selected.created_at}. Simulation recorded by administrator {selected.actor_user_id}; no resident action asserted.</p><pre className="whitespace-pre-wrap">{JSON.stringify(selected.details || { source: selected.source, action: selected.action, login_enabled: false }, null, 2)}</pre><button type="button" onClick={() => setSelected(null)}>Close details</button></aside>}
  </section>
}
