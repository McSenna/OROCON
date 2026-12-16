import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/axios.js'
import StatusBadge from '../components/StatusBadge.jsx'

function manilaToday() {
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date())
  const part = key => parts.find(p => p.type === key).value
  return `${part('year')}-${part('month')}-${part('day')}`
}

/** Restore the original operational previews without deriving dashboard totals from lists. */
export default function DashboardOperations() {
  const [documents, setDocuments] = useState(null), [appointments, setAppointments] = useState(null)
  const [errors, setErrors] = useState({})
  useEffect(() => {
    let current = true
    const controller = new AbortController(), date = manilaToday()
    api.get('/admin/documents/queue', { params: { status: 'all', page: 1, per_page: 5 }, signal: controller.signal }).then(r => {
      if (!current) return
      if (r.data.success !== true || !Array.isArray(r.data.data?.requests)) throw Error('Invalid document queue')
      setDocuments(r.data.data.requests.slice(0, 5))
    }).catch(() => { if (current) setErrors(v => ({ ...v, documents: true })) })
    api.get('/appointments', { signal: controller.signal }).then(r => {
      if (!current) return
      const grouped = r.data.data?.by_date
      if (r.data.success !== true || !grouped || typeof grouped !== 'object' || (Array.isArray(grouped) && grouped.length !== 0)
        || (grouped[date] !== undefined && !Array.isArray(grouped[date]))) throw Error('Invalid appointment schedule')
      setAppointments([...(grouped[date] ?? [])].sort((a, b) => String(a.start_time).localeCompare(String(b.start_time))).slice(0, 5))
    }).catch(() => { if (current) setErrors(v => ({ ...v, appointments: true })) })
    return () => { current = false; controller.abort() }
  }, [])
  return <div className="m-4 grid gap-4 lg:grid-cols-2">
    <section className="overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
      <div className="mb-3 flex items-center justify-between"><h2 className="font-bold text-navy-900">Recent Document Requests</h2><Link to="/documents" className="text-xs font-semibold text-brand-600">View all document requests</Link></div>
      <p className="mb-2 text-xs text-slate-500">Latest five requests. Required document policies still govern every processing action.</p>
      {errors.documents ? <p role="alert">Recent document requests unavailable.</p> : documents === null ? <p role="status">Loading recent requests…</p> : documents.length ? <div className="overflow-x-auto"><table className="min-w-full text-left text-sm"><thead><tr>{['Request', 'Resident', 'Document', 'Status'].map(label => <th key={label} scope="col" className="bg-slate-50 p-2">{label}</th>)}</tr></thead><tbody>{documents.map(row => <tr key={row.id} className="border-t border-slate-100"><td className="p-2">#{row.id}</td><td className="p-2">{row.resident_name || row.user_name || 'Resident'}</td><td className="p-2">{row.document_type}</td><td className="p-2"><StatusBadge status={row.status} /></td></tr>)}</tbody></table></div> : <p>No document requests recorded.</p>}
    </section>
    <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
      <div className="mb-3 flex items-center justify-between"><h2 className="font-bold text-navy-900">Today's Appointments</h2><Link to="/appointments" className="text-xs font-semibold text-brand-600">View full appointment schedule</Link></div>
      <p className="mb-2 text-xs text-slate-500">Today in Asia/Manila. Up to five scheduled appointments; aggregate statistics remain separate.</p>
      {errors.appointments ? <p role="alert">Today's appointments unavailable.</p> : appointments === null ? <p role="status">Loading today's appointments…</p> : appointments.length ? <ul className="divide-y divide-slate-100">{appointments.map(row => <li key={row.id} className="flex items-start justify-between gap-2 py-2"><div><p className="text-xs text-slate-500">{String(row.start_time ?? '').slice(0, 5)}</p><p className="font-medium text-navy-900">{row.resident_name || row.user_name || 'Resident'}</p><p className="text-sm text-slate-600">{row.reason}</p></div><StatusBadge status={row.status} /></li>)}</ul> : <p>No appointments scheduled for today.</p>}
    </section>
  </div>
}
