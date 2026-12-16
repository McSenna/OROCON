/**
 * Dashboard — OroConnect reference layout.
 * API calls: /documents, /appointments, /complaints, /residents,
 * /admin/announcements, /face/queue, /ocr/analytics, /notifications/analytics.
 * All values are live backend data; the reference defines appearance only.
 */
import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  FiBell,
  FiCalendar,
  FiFileText,
  FiMoreVertical,
  FiTool,
  FiUsers,
} from 'react-icons/fi'
import {
  Area,
  AreaChart,
  CartesianGrid,
  Cell,
  Pie,
  PieChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import StatCard from '../components/StatCard.jsx'
import StatusBadge from '../components/StatusBadge.jsx'
import { useAuth } from '../context/useAuth.jsx'
import { readDashboardResponses } from './dashboardData.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function asDate(value) {
  if (!value) return null
  const d = new Date(value)
  return Number.isNaN(d.getTime()) ? null : d
}

function pickDate(item) {
  return (
    asDate(item?.created_at) ||
    asDate(item?.updated_at) ||
    asDate(item?.appointment_date) ||
    asDate(item?.date) ||
    null
  )
}

function shortDate(value) {
  const d = value instanceof Date ? value : asDate(value)
  if (!d) return '—'
  return new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }).format(d)
}

function apptDateOf(r) {
  return asDate(r?.appointment_date) || asDate(r?.date) || asDate(r?.slot_date) || pickDate(r)
}

function apptTimeOf(r) {
  const t = r?.start_time ?? r?.time ?? r?.slot_time
  if (typeof t === 'string' && t.length >= 5) {
    const [h, m] = t.split(':').map(Number)
    if (Number.isFinite(h) && Number.isFinite(m)) {
      const d = new Date()
      d.setHours(h, m, 0, 0)
      return new Intl.DateTimeFormat('en-PH', { hour: '2-digit', minute: '2-digit' }).format(d)
    }
    return String(t).slice(0, 5)
  }
  const d = apptDateOf(r)
  if (!d) return ''
  return new Intl.DateTimeFormat('en-PH', { hour: '2-digit', minute: '2-digit' }).format(d)
}

function localYmd(d) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function last7Days() {
  const out = []
  for (let i = 6; i >= 0; i -= 1) {
    const d = new Date()
    d.setHours(0, 0, 0, 0)
    d.setDate(d.getDate() - i)
    out.push(d)
  }
  return out
}

function pendingCount(list) {
  return list.filter((r) => String(r?.status ?? '').toLowerCase() === 'pending').length
}

const APPROVED = new Set(['approved', 'completed', 'resolved', 'verified', 'manually_approved', 'ready_for_release', 'ready_for_pickup', 'released', 'active'])
const REJECTED = new Set(['rejected', 'cancelled', 'failed', 'manually_rejected', 'inactive'])

function bucket(status) {
  const s = String(status ?? '').toLowerCase().trim()
  if (APPROVED.has(s)) return 'approved'
  if (REJECTED.has(s)) return 'rejected'
  return 'pending'
}

const ANNOUNCE_ICONS = [FiBell, FiTool, FiFileText]

export default function Dashboard() {
  const { user } = useAuth()
  const [documents, setDocuments] = useState([])
  const [appointments, setAppointments] = useState([])
  const [complaints, setComplaints] = useState([])
  const [residents, setResidents] = useState([])
  const [announcements, setAnnouncements] = useState([])
  const [error, setError] = useState('')
  const [warning, setWarning] = useState('')
  const [loading, setLoading] = useState(true)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    setWarning('')
    try {
      const results = await Promise.allSettled([
        api.get('/documents'),
        api.get('/appointments'),
        api.get('/complaints'),
        api.get('/residents'),
        api.get('/admin/announcements'),
      ])
      const data = readDashboardResponses(results)
      setDocuments(data.documents)
      setAppointments(data.appointments)
      setComplaints(data.complaints)
      setResidents(data.residents)
      setWarning(data.warning)
      const allAnn = data.announcements
      setAnnouncements(
        allAnn
          .filter((a) => Number(a?.is_active ?? 1) === 1)
          .sort((a, b) => (asDate(b?.created_at)?.getTime() ?? 0) - (asDate(a?.created_at)?.getTime() ?? 0))
          .slice(0, 3)
      )
    } catch (err) {
      setError(errMsg(err))
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    load()
  }, [load])

  const today = useMemo(() => new Date(), [])
  const todayLabel = useMemo(
    () => new Intl.DateTimeFormat('en-PH', { month: 'long', day: 'numeric', year: 'numeric' }).format(today),
    [today]
  )
  const weekdayLabel = useMemo(() => new Intl.DateTimeFormat('en-PH', { weekday: 'long' }).format(today), [today])
  const todayYmd = useMemo(() => localYmd(today), [today])

  const stats = useMemo(
    () => ({
      residents: residents.length,
      residentsVerified: residents.filter((r) =>
        ['verified', 'active', 'approved'].includes(String(r?.verification_status ?? '').toLowerCase())
      ).length,
      documents: documents.length,
      documentsPending: pendingCount(documents),
      appointments: appointments.length,
      appointmentsPending: pendingCount(appointments),
      complaints: complaints.length,
      complaintsPending: pendingCount(complaints),
    }),
    [residents, documents, appointments, complaints]
  )

  const trendData = useMemo(() => {
    const days = last7Days()
    return days.map((d) => {
      const key = localYmd(d)
      const inDay = (r) => {
        const dt = pickDate(r) || apptDateOf(r)
        return dt ? localYmd(dt) === key : false
      }
      return {
        label: new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric' }).format(d),
        documents: documents.filter(inDay).length,
        appointments: appointments.filter(inDay).length,
        complaints: complaints.filter(inDay).length,
      }
    })
  }, [documents, appointments, complaints])

  const statusData = useMemo(() => {
    let approved = 0
    let pending = 0
    let rejected = 0
    for (const r of documents) {
      const b = bucket(r?.status)
      if (b === 'approved') approved += 1
      else if (b === 'rejected') rejected += 1
      else pending += 1
    }
    return { approved, pending, rejected, total: documents.length }
  }, [documents])

  const statusPie = useMemo(
    () => [
      { name: 'Approved', value: statusData.approved, color: '#16a34a' },
      { name: 'Pending', value: statusData.pending, color: '#eab308' },
      { name: 'Rejected', value: statusData.rejected, color: '#dc2626' },
    ],
    [statusData]
  )

  const recentDocs = useMemo(
    () =>
      [...documents]
        .sort((a, b) => (asDate(b?.created_at)?.getTime() ?? 0) - (asDate(a?.created_at)?.getTime() ?? 0))
        .slice(0, 6),
    [documents]
  )

  const todaysAppointments = useMemo(
    () =>
      appointments
        .filter((r) => {
          const d = apptDateOf(r)
          return d ? localYmd(d) === todayYmd : false
        })
        .sort((a, b) => String(a?.start_time ?? '')?.localeCompare(String(b?.start_time ?? '')))
        .slice(0, 5),
    [appointments, todayYmd]
  )

  const display = (v) => (loading ? '…' : v)
  const adminName = user?.name || 'Admin'

  return (
    <div className="space-y-4">
      {/* Welcome */}
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Welcome back,</p>
          <h2 className="text-3xl font-bold tracking-tight text-navy-900">{adminName}</h2>
          <p className="mt-1 text-sm text-slate-500">Here&apos;s what&apos;s happening in Barangay 34 Oro Site today.</p>
        </div>
        <div className="flex items-start gap-4 pt-1 text-right">
          <div>
            <p className="text-sm font-semibold text-navy-900">{todayLabel}</p>
            <p className="text-xs text-slate-500">{weekdayLabel}</p>
          </div>
          <p className="border-l-2 border-gold-500 pl-4 text-left text-[15px] font-semibold italic leading-snug text-navy-800">
            “Tuloy sa
            <br />
            Mas Maunlad na Bukas.”
          </p>
        </div>
      </div>

      {error ? <Alert tone="error">{error}</Alert> : null}
      {warning ? <Alert tone="warning">{warning}</Alert> : null}

      <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_300px]">
        {/* Main column */}
        <div className="min-w-0 space-y-4">
          {/* KPI cards */}
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 2xl:grid-cols-4">
            <StatCard
              label="Total Residents"
              value={display(stats.residents)}
              subtle={loading ? 'Loading…' : `${stats.residentsVerified} verified`}
              icon={FiUsers}
              tone="blue"
            />
            <StatCard
              label="Document Requests"
              value={display(stats.documents)}
              subtle={loading ? 'Loading…' : `${stats.documentsPending} pending`}
              icon={FiFileText}
              tone="gold"
            />
            <StatCard
              label="Appointments"
              value={display(stats.appointments)}
              subtle={loading ? 'Loading…' : `${stats.appointmentsPending} pending`}
              icon={FiCalendar}
              tone="red"
            />
            <StatCard
              label="Complaints"
              value={display(stats.complaints)}
              subtle={loading ? 'Loading…' : `${stats.complaintsPending} pending`}
              icon={FiBell}
              tone="red"
            />
          </div>

          {/* Analytics */}
          <div className="grid grid-cols-1 gap-4 2xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
              <div className="mb-2 flex items-center justify-between gap-2">
                <h3 className="text-[15px] font-bold text-navy-900">Service Requests Overview</h3>
                <span className="rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-[11px] font-medium text-slate-500">
                  Last 7 Days
                </span>
              </div>
              <div className="h-52">
                <ResponsiveContainer width="100%" height="100%">
                  <AreaChart data={trendData} margin={{ top: 8, right: 8, left: -18, bottom: 0 }}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#e5e7eb" vertical={false} />
                    <XAxis dataKey="label" tick={{ fontSize: 11, fill: '#64748b' }} axisLine={{ stroke: '#e5e7eb' }} tickLine={false} />
                    <YAxis tick={{ fontSize: 11, fill: '#64748b' }} axisLine={false} tickLine={false} allowDecimals={false} />
                    <Tooltip contentStyle={{ borderRadius: 8, borderColor: '#e5e7eb', fontSize: 12 }} />
                    <Area type="monotone" dataKey="documents" name="Document Requests" stroke="#d99a06" fill="#facc15" fillOpacity={0.14} strokeWidth={2} dot={{ r: 3, fill: '#d99a06' }} />
                    <Area type="monotone" dataKey="appointments" name="Appointments" stroke="#2563eb" fill="#93c5fd" fillOpacity={0.16} strokeWidth={2} dot={{ r: 3, fill: '#2563eb' }} />
                    <Area type="monotone" dataKey="complaints" name="Complaints" stroke="#dc2626" fill="#fca5a5" fillOpacity={0.16} strokeWidth={2} dot={{ r: 3, fill: '#dc2626' }} />
                  </AreaChart>
                </ResponsiveContainer>
              </div>
              <div className="mt-2 flex flex-wrap justify-center gap-5 text-xs text-slate-600">
                <span className="inline-flex items-center gap-1.5"><span className="h-2.5 w-2.5 rounded-full bg-[#d99a06]" /> Document Requests</span>
                <span className="inline-flex items-center gap-1.5"><span className="h-2.5 w-2.5 rounded-full bg-[#2563eb]" /> Appointments</span>
                <span className="inline-flex items-center gap-1.5"><span className="h-2.5 w-2.5 rounded-full bg-[#dc2626]" /> Complaints</span>
              </div>
            </section>

            <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
              <h3 className="text-[15px] font-bold text-navy-900">Request Status</h3>
              <div className="relative mx-auto h-44 w-44">
                <ResponsiveContainer width="100%" height="100%">
                  <PieChart>
                    <Pie data={statusPie} dataKey="value" nameKey="name" innerRadius={58} outerRadius={82} paddingAngle={2} strokeWidth={0}>
                      {statusPie.map((s) => (
                        <Cell key={s.name} fill={s.color} />
                      ))}
                    </Pie>
                    <Tooltip contentStyle={{ borderRadius: 8, borderColor: '#e5e7eb', fontSize: 12 }} />
                  </PieChart>
                </ResponsiveContainer>
                <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                  <p className="text-2xl font-bold text-navy-900">{display(statusData.total)}</p>
                  <p className="text-[11px] text-slate-500">Total Requests</p>
                </div>
              </div>
              <ul className="mx-auto mt-2 max-w-[220px] space-y-1.5 text-[13px]">
                {statusPie.map((s) => (
                  <li key={s.name} className="flex items-center gap-2">
                    <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: s.color }} />
                    <span className="font-medium text-navy-900">{s.name}</span>
                    <span className="ml-auto text-slate-500">
                      {display(s.value)} ({statusData.total ? `${Math.round((s.value / statusData.total) * 1000) / 10}%` : '0%'})
                    </span>
                  </li>
                ))}
              </ul>
            </section>
          </div>

          {/* Recent document requests */}
          <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft">
            <div className="flex items-center justify-between px-4 pt-3.5">
              <h3 className="text-[15px] font-bold text-navy-900">Recent Document Requests</h3>
              <Link to="/documents" className="text-xs font-semibold text-brand-600 hover:text-brand-700">
                View All
              </Link>
            </div>
            <div className="overflow-x-auto px-2 pb-2 pt-2">
              <table className="min-w-full text-left text-[13px]">
                <thead>
                  <tr className="text-xs text-slate-500">
                    <th scope="col" className="whitespace-nowrap rounded-l-lg bg-slate-50 px-3 py-2 font-medium">#</th>
                    <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Resident Name</th>
                    <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Document Type</th>
                    <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Date Requested</th>
                    <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Status</th>
                    <th scope="col" className="whitespace-nowrap rounded-r-lg bg-slate-50 px-3 py-2 text-right font-medium">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {recentDocs.length === 0 ? (
                    <tr>
                      <td colSpan={6} className="px-3 py-6 text-center text-slate-500">
                        {loading ? 'Loading requests…' : 'No document requests yet.'}
                      </td>
                    </tr>
                  ) : (
                    recentDocs.map((r) => (
                      <tr key={r.id} className="transition-colors hover:bg-slate-50">
                        <td className="whitespace-nowrap px-3 py-2.5 text-slate-500">{r.id}</td>
                        <td className="whitespace-nowrap px-3 py-2.5 font-medium text-navy-900">
                          {r.user_name ?? r.user_email ?? 'Resident'}
                        </td>
                        <td className="whitespace-nowrap px-3 py-2.5 text-slate-600">{r.document_type ?? 'Document'}</td>
                        <td className="whitespace-nowrap px-3 py-2.5 text-slate-600">{shortDate(r.created_at)}</td>
                        <td className="whitespace-nowrap px-3 py-2.5">
                          <StatusBadge status={r.status} />
                        </td>
                        <td className="whitespace-nowrap px-3 py-2.5 text-right">
                          <Link
                            to="/documents"
                            aria-label={`Open document request ${r.id}`}
                            className="inline-flex rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-800"
                          >
                            <FiMoreVertical className="h-4 w-4" />
                          </Link>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </section>
        </div>

        {/* Right column */}
        <div className="min-w-0 space-y-4">
          <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
            <div className="mb-3 flex items-center justify-between">
              <h3 className="text-[15px] font-bold text-navy-900">Announcements</h3>
              <Link to="/announcements" className="text-xs font-semibold text-brand-600 hover:text-brand-700">
                View All
              </Link>
            </div>
            {announcements.length === 0 ? (
              <p className="py-4 text-center text-[13px] text-slate-500">
                {loading ? 'Loading…' : 'No announcements yet.'}
              </p>
            ) : (
              <ul className="space-y-3">
                {announcements.map((a, i) => {
                  const Icon = ANNOUNCE_ICONS[i % ANNOUNCE_ICONS.length]
                  return (
                    <li key={a.id} className="flex gap-2.5">
                      <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700" aria-hidden>
                        <Icon className="h-4 w-4" />
                      </span>
                      <div className="min-w-0">
                        <p className="flex items-baseline justify-between gap-2 text-[13px] font-semibold text-navy-900">
                          <span className="truncate">{a.title}</span>
                          <span className="shrink-0 text-[11px] font-normal text-slate-400">{shortDate(a.created_at)}</span>
                        </p>
                        <p className="mt-0.5 line-clamp-3 text-xs leading-relaxed text-slate-500">{a.message}</p>
                      </div>
                    </li>
                  )
                })}
              </ul>
            )}
          </section>

          <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
            <div className="mb-3 flex items-center justify-between">
              <h3 className="text-[15px] font-bold text-navy-900">Today&apos;s Appointments</h3>
              <Link to="/appointments" className="text-xs font-semibold text-brand-600 hover:text-brand-700">
                View All
              </Link>
            </div>
            {todaysAppointments.length === 0 ? (
              <p className="py-4 text-center text-[13px] text-slate-500">
                {loading ? 'Loading…' : 'No appointments scheduled for today.'}
              </p>
            ) : (
              <ul className="divide-y divide-slate-100">
                {todaysAppointments.map((r) => (
                  <li key={r.id} className="flex items-start justify-between gap-2 py-2.5">
                    <div className="min-w-0">
                      <p className="text-xs text-slate-400">{apptTimeOf(r)}</p>
                      <p className="truncate text-[13px] font-semibold text-navy-900">
                        {r.user_name ?? r.user_email ?? 'Resident'}
                      </p>
                      <p className="truncate text-xs text-slate-500">{r.reason ?? r.purpose ?? r.document_type ?? 'Appointment'}</p>
                    </div>
                    <StatusBadge status={r.status} />
                  </li>
                ))}
              </ul>
            )}
          </section>
        </div>
      </div>

      {/* Footer */}
      <footer className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-3 text-xs text-slate-500">
        <p>© 2026 OroConnect. All rights reserved. | Barangay 34 Oro Site, Legazpi City</p>
        <p className="inline-flex items-center gap-2">
          <span aria-hidden className="inline-flex overflow-hidden rounded-full">
            <span className="h-1.5 w-8 bg-navy-800" />
            <span className="h-1.5 w-8 bg-gold-500" />
            <span className="h-1.5 w-8 bg-red-600" />
          </span>
          Serbisyong Tapat. Teknolohiyang Para sa Lahat.
        </p>
      </footer>
    </div>
  )
}
