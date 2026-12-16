import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/axios.js'

/** Preserve existing dashboard announcements/shortcuts; never use them as totals. */
export default function DashboardNotices() {
  const [rows, setRows] = useState(null), [error, setError] = useState(false)
  useEffect(() => {
    let current = true
    const controller = new AbortController()
    api.get('/admin/announcements', { signal: controller.signal }).then(r => {
      if (current) {
        if (r.data.success === false || !Array.isArray(r.data.data?.announcements)) throw Error('Unavailable announcements')
        setRows(r.data.data.announcements.filter(row => Number(row.is_active ?? 1) === 1)
          .sort((a, b) => String(b.created_at ?? '').localeCompare(String(a.created_at ?? '')) || Number(b.id) - Number(a.id)).slice(0, 3))
      }
    }).catch(() => { if (current) setError(true) })
    return () => { current = false; controller.abort() }
  }, [])
  return <section className="m-4 rounded-xl border border-slate-200 bg-white p-4"><h2 className="font-bold">Recent announcements</h2>
    {error ? <p>Announcements unavailable.</p> : rows === null ? <p>Loading announcements…</p> : rows.length ? rows.map(r => <article key={r.id}><h3>{r.title}</h3><p>{r.content ?? r.message}</p></article>) : <p>No announcements recorded.</p>}
    <nav className="flex gap-4"><Link to="/documents">Document Management</Link><Link to="/residents">Resident Management</Link><Link to="/appointments">Appointment schedule and available slots</Link></nav>
  </section>
}
export function DaySlotSummary({ date }) {
  const [state, setState] = useState(null), controller = useRef(null)
  useEffect(() => () => controller.current?.abort(), [date])
  const load = async () => {
    controller.current?.abort(); const c = new AbortController(); controller.current = c
    setState({ date, loading: true })
    try {
      const r = await api.get('/appointment/availability', { params: { date, timezone: 'Asia/Manila' }, signal: c.signal })
      if (c.signal.aborted) return
      const d = r.data.data
      if (r.data.success === false || d?.date !== date || !Number.isInteger(d.available_count) || !Number.isInteger(d.settings?.existing_bookings)) throw Error('Invalid schedule response')
      setState({ date, data: d })
    } catch { if (!c.signal.aborted) setState({ date, error: true }) }
  }
  const current = state?.date === date ? state : null
  return <section className="rounded-xl border border-slate-200 bg-white p-4"><h2 className="font-bold">Date-specific appointment slots</h2><p>Scheduled date: {date} (Manila), separate from creation-period charts.</p>
    <button disabled={current?.loading} onClick={load}>Read available and occupied slots</button>
    {current?.loading && <p role="status">Loading actual schedule…</p>}{current?.error && <p role="alert">Schedule unavailable; no slot capacity inferred.</p>}
    {current?.data && <p>Available slots: {current.data.available_count}; occupied bookings: {current.data.settings.existing_bookings}. Closed or elapsed slots are not counted as occupied.</p>}
  </section>
}
