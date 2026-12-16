import AppointmentReschedule from './AppointmentReschedule.jsx'
import useLinkedTransaction from '../admin/residents/useLinkedTransaction.js'
/**
 * Appointments — GET /appointments (grouped by date), POST /appointment/update-status.
 * Viewing/filtering redesign only. Slot generation, 30-minute rules, working
 * hours and status-transition rules are untouched; same API calls/payloads.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  FiCalendar,
  FiCheck,
  FiCheckCircle,
  FiChevronDown,
  FiChevronLeft,
  FiChevronRight,
  FiClock,
  FiEye,
  FiMoreVertical,
  FiSearch,
  FiUser,
  FiX,
  FiXCircle,
} from 'react-icons/fi'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import Modal from '../components/Modal.jsx'
import StatusBadge from '../components/StatusBadge.jsx'
import { appointmentStatusPayload } from './appointmentPolicy.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function asDate(value) {
  if (!value) return null
  const d = new Date(value)
  return Number.isNaN(d.getTime()) ? null : d
}

function localYmd(d) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function shortDate(value) {
  const d = value instanceof Date ? value : asDate(value)
  if (!d) return '—'
  return new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }).format(d)
}

function timeFmt(r) {
  const direct = asDate(r?.start_time)
  if (direct && String(r?.start_time).includes('T')) {
    return new Intl.DateTimeFormat('en-PH', { hour: '2-digit', minute: '2-digit' }).format(direct)
  }
  const m = String(r?.start_time ?? '').match(/(\d{1,2}):(\d{2})/)
  if (m) {
    const d = new Date()
    d.setHours(Number(m[1]), Number(m[2]), 0, 0)
    return new Intl.DateTimeFormat('en-PH', { hour: '2-digit', minute: '2-digit' }).format(d)
  }
  return String(r?.start_time ?? '').slice(0, 5) || '—'
}

function normStatus(r) {
  return String(r?.status ?? '').toLowerCase().trim()
}

/** Admin transitions: approve/reject pending; complete approved; cancel only active bookings. */
const canApprove = () => false
const canComplete = (r) => normStatus(r) === 'approved'
const canReject = () => false
const canCancel = (r) => ['pending', 'approved'].includes(normStatus(r))

const PAGE_SIZE = 8
const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']

const TABS = [
  { key: 'all', label: 'All', filter: '', dot: 'bg-gold-500', active: 'border-gold-500 bg-gold-50' },
  { key: 'pending', label: 'Pending', filter: 'pending', dot: 'bg-amber-500', active: 'border-amber-400 bg-amber-50' },
  { key: 'approved', label: 'Approved', filter: 'approved', dot: 'bg-green-600', active: 'border-green-400 bg-green-50' },
  { key: 'completed', label: 'Completed', filter: 'completed', dot: 'bg-blue-600', active: 'border-blue-400 bg-blue-50' },
  { key: 'cancelled', label: 'Cancelled', filter: 'cancelled', dot: 'bg-red-600', active: 'border-red-400 bg-red-50' },
  { key: 'no_show', label: 'No-show', filter: 'no_show', dot: 'bg-slate-700', active: 'border-slate-400 bg-slate-50' },
  { key: 'rejected', label: 'Rejected', filter: 'rejected', dot: 'bg-red-700', active: 'border-red-500 bg-red-50' },
]

function monthCells(year, month) {
  const first = new Date(year, month, 1)
  const startOffset = first.getDay()
  const cells = []
  for (let i = startOffset - 1; i >= 0; i -= 1) cells.push(new Date(year, month, -i))
  const daysInMonth = new Date(year, month + 1, 0).getDate()
  for (let d = 1; d <= daysInMonth; d += 1) cells.push(new Date(year, month, d))
  while (cells.length % 7 !== 0) {
    const last = cells[cells.length - 1]
    cells.push(new Date(last.getFullYear(), last.getMonth(), last.getDate() + 1))
  }
  return cells
}

export default function Appointments() {
  const [byDate, setByDate] = useState({})
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [busyId, setBusyId] = useState(null)
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('')
  const [dateFilter, setDateFilter] = useState(null)
  const [page, setPage] = useState(1)
  const [menuId, setMenuId] = useState(null)
  const [selected, setSelected] = useState(null)
  const [rejecting, setRejecting] = useState(null)
  const [rejectionReason, setRejectionReason] = useState('')
  const statusLock = useRef(false)

  const today = useMemo(() => {
    const d = new Date()
    d.setHours(0, 0, 0, 0)
    return d
  }, [])
  const [selectedDate, setSelectedDate] = useState(today)
  const [viewYear, setViewYear] = useState(today.getFullYear())
  const [viewMonth, setViewMonth] = useState(today.getMonth())

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get('/appointments')
      if (!data?.success) {
        setError(data?.message || 'Could not load appointments.')
        setByDate({})
        return
      }
      setByDate(data.data?.by_date && typeof data.data.by_date === 'object' ? data.data.by_date : {})
    } catch (err) {
      setError(errMsg(err))
      setByDate({})
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    load()
  }, [load])

  useEffect(() => {
    setPage(1)
    setMenuId(null)
  }, [search, statusFilter, dateFilter])

  const postStatus = async (id, status, reason = '') => {
    if (statusLock.current) return
    statusLock.current = true
    setBusyId(id)
    setError('')
    try {
      const request = selected?.id === id ? selected : Object.values(byDate).flat().find((row) => row.id === id)
      if (!request) throw new Error('Reload the appointment before deciding.')
      const payload = appointmentStatusPayload(request, status, reason)
      const { data } = await api.post('/appointment/update-status', payload)
      if (!data?.success) {
        setError(data?.message || 'Update failed.')
        return
      }
      setSelected(null)
      setRejecting(null)
      setRejectionReason('')
      setMenuId(null)
      await load()
    } catch (err) {
      if (err.response?.status === 409) { setSelected(null); await load() }
      setError(errMsg(err))
    } finally {
      statusLock.current = false
      setBusyId(null)
    }
  }

  const all = useMemo(() => {
    const list = []
    for (const [dateKey, arr] of Object.entries(byDate)) {
      for (const r of arr ?? []) list.push({ ...r, _dateKey: dateKey, _date: asDate(dateKey) || asDate(r?.appointment_date) })
    }
    return list.sort((a, b) => {
      const dd = (a._date?.getTime() ?? 0) - (b._date?.getTime() ?? 0)
      if (dd !== 0) return dd
      return String(a.start_time ?? '').localeCompare(String(b.start_time ?? ''))
    })
  }, [byDate])

  const dateKeys = useMemo(() => new Set(all.map((r) => (r._date ? localYmd(r._date) : null)).filter(Boolean)), [all])
  useLinkedTransaction(all, loading, setSelected, setError)

  const counts = useMemo(() => {
    const c = { total: all.length, pending: 0, approved: 0, completed: 0, cancelled: 0, rejected: 0 }
    for (const r of all) {
      const s = normStatus(r)
      if (s === 'pending') c.pending += 1
      else if (s === 'approved') c.approved += 1
      else if (s === 'completed') c.completed += 1
      else if (s === 'cancelled') c.cancelled += 1
      else if (s === 'rejected') c.rejected += 1
    }
    return c
  }, [all])

  const selectedYmd = localYmd(selectedDate)
  const summary = useMemo(() => {
    const c = { pending: 0, approved: 0, completed: 0, cancelled: 0, rejected: 0 }
    for (const r of all) {
      if (!r._date || localYmd(r._date) !== selectedYmd) continue
      const s = normStatus(r)
      if (s === 'pending') c.pending += 1
      else if (s === 'approved') c.approved += 1
      else if (s === 'completed') c.completed += 1
      else if (s === 'cancelled') c.cancelled += 1
      else if (s === 'rejected') c.rejected += 1
    }
    return c
  }, [all, selectedYmd])

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase()
    return all.filter((r) => {
      if (statusFilter && normStatus(r) !== statusFilter) return false
      if (dateFilter && (!r._date || localYmd(r._date) !== dateFilter)) return false
      if (!q) return true
      return (
        String(r.resident_name ?? '').toLowerCase().includes(q) ||
        String(r.user_name ?? '').toLowerCase().includes(q) ||
        String(r.reason ?? '').toLowerCase().includes(q) ||
        String(r.user_phone ?? '').toLowerCase().includes(q) ||
        String(r.user_email ?? '').toLowerCase().includes(q)
      )
    })
  }, [all, search, statusFilter, dateFilter])

  const totalPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE))
  const safePage = Math.min(page, totalPages)
  const pageRows = filtered.slice((safePage - 1) * PAGE_SIZE, safePage * PAGE_SIZE)
  const rangeStart = filtered.length === 0 ? 0 : (safePage - 1) * PAGE_SIZE + 1
  const rangeEnd = Math.min(safePage * PAGE_SIZE, filtered.length)

  const activeTab = TABS.find((t) => t.filter === statusFilter)?.key ?? 'all'
  const monthLabel = new Intl.DateTimeFormat('en-PH', { month: 'long', year: 'numeric' }).format(new Date(viewYear, viewMonth, 1))
  const cells = useMemo(() => monthCells(viewYear, viewMonth), [viewYear, viewMonth])

  const pickDay = (d) => {
    setSelectedDate(d)
    setViewYear(d.getFullYear())
    setViewMonth(d.getMonth())
    setDateFilter(localYmd(d))
  }

  const resetFilters = () => {
    setSearch('')
    setStatusFilter('')
    setDateFilter(null)
  }

  const display = (v) => (loading ? '…' : v)

  return (
    <div className="space-y-4">
      {/* Breadcrumb */}
      <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-[13px]">
        <Link to="/dashboard" className="font-medium text-slate-500 hover:text-navy-800 hover:underline">
          Home
        </Link>
        <span aria-hidden className="text-slate-400">›</span>
        <span className="text-slate-500">Appointments</span>
      </nav>

      {/* Header */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex min-w-0 items-center gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900" aria-hidden>
            <FiCalendar className="h-6 w-6" />
          </span>
          <div className="min-w-0">
            <h2 className="text-xl font-bold tracking-tight text-navy-900 sm:text-2xl">Appointments</h2>
            <p className="mt-0.5 text-[13px] text-slate-500">Valid bookings are automatically confirmed. Record attendance, cancellations and authorized rescheduling.</p>
          </div>
        </div>
        <p className="border-l-2 border-gold-500 pl-4 text-right text-[15px] font-semibold italic leading-snug text-navy-800">
          “Tuloy sa
          <br />
          Mas Maunlad na Bukas.”
        </p>
      </div>

      {error ? <Alert tone="error">{error}</Alert> : null}

      {/* KPI cards */}
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3.5 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700" aria-hidden>
            <FiCalendar className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Total Appointments</p>
            <p className="text-2xl font-bold leading-tight text-navy-900">{display(counts.total)}</p>
            <p className="text-xs text-slate-500">All appointments</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3.5 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-600" aria-hidden>
            <FiClock className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Pending</p>
            <p className="text-2xl font-bold leading-tight text-navy-900">{display(counts.pending)}</p>
            <p className="text-xs text-slate-500">Legacy pending records; new valid bookings confirm automatically</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3.5 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-green-100 text-green-700" aria-hidden>
            <FiCheckCircle className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Approved</p>
            <p className="text-2xl font-bold leading-tight text-navy-900">{display(counts.approved)}</p>
            <p className="text-xs text-slate-500">Confirmed records across all dates</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3.5 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700" aria-hidden>
            <FiUser className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Completed</p>
            <p className="text-2xl font-bold leading-tight text-navy-900">{display(counts.completed)}</p>
            <p className="text-xs text-slate-500">Finished</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3.5 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-red-100 text-red-600" aria-hidden>
            <FiXCircle className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Cancelled</p>
            <p className="text-2xl font-bold leading-tight text-navy-900">{display(counts.cancelled)}</p>
            <p className="text-xs text-slate-500">Cancelled</p>
          </div>
        </div>
      </div>

      {/* Workspace */}
      <div className="grid grid-cols-1 items-start gap-4 xl:grid-cols-[240px_minmax(0,1fr)]">
        {/* Calendar panel */}
        <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <h3 className="text-[15px] font-bold text-navy-900">Select Date</h3>
          <div className="mt-2 flex items-center justify-between">
            <button
              type="button"
              aria-label="Previous month"
              onClick={() => {
                const d = new Date(viewYear, viewMonth - 1, 1)
                setViewYear(d.getFullYear())
                setViewMonth(d.getMonth())
              }}
              className="rounded-lg p-1.5 text-navy-900 hover:bg-slate-100"
            >
              <FiChevronLeft className="h-4 w-4" />
            </button>
            <p className="text-[13px] font-bold text-navy-900">{monthLabel}</p>
            <button
              type="button"
              aria-label="Next month"
              onClick={() => {
                const d = new Date(viewYear, viewMonth + 1, 1)
                setViewYear(d.getFullYear())
                setViewMonth(d.getMonth())
              }}
              className="rounded-lg p-1.5 text-navy-900 hover:bg-slate-100"
            >
              <FiChevronRight className="h-4 w-4" />
            </button>
          </div>
          <div className="mt-1 grid grid-cols-7 text-center text-[11px] font-medium text-slate-400">
            {WEEKDAYS.map((w) => (
              <span key={w} className="py-1">{w}</span>
            ))}
          </div>
          <div className="grid grid-cols-7 text-center text-[13px]">
            {cells.map((d, i) => {
              const ymd = localYmd(d)
              const inMonth = d.getMonth() === viewMonth
              const isSelected = ymd === selectedYmd
              const isToday = ymd === localYmd(today)
              const hasAppts = dateKeys.has(ymd)
              return (
                <button
                  key={`${ymd}-${i}`}
                  type="button"
                  onClick={() => pickDay(d)}
                  aria-label={`Filter ${ymd}`}
                  aria-pressed={isSelected}
                  className={`relative mx-auto flex h-8 w-8 flex-col items-center justify-center rounded-full transition ${
                    isSelected
                      ? 'bg-gold-500 font-bold text-navy-900'
                      : inMonth
                        ? 'text-navy-900 hover:bg-slate-100'
                        : 'text-slate-300 hover:bg-slate-50'
                  } ${isToday && !isSelected ? 'ring-1 ring-inset ring-gold-500' : ''}`}
                >
                  {d.getDate()}
                  {hasAppts && !isSelected ? <span className="absolute bottom-1 h-1 w-1 rounded-full bg-gold-500" aria-hidden /> : null}
                </button>
              )
            })}
          </div>

          <div className="mt-3 border-t border-slate-100 pt-3">
            <div className="flex items-baseline justify-between gap-2">
              <h4 className="text-[13px] font-bold text-navy-900">
                Appointments for {new Intl.DateTimeFormat('en-PH', { month: 'long', day: 'numeric', year: 'numeric' }).format(selectedDate)}
              </h4>
              <button type="button" onClick={() => setDateFilter(null)} className="shrink-0 text-xs font-semibold text-brand-600 hover:text-brand-700">
                View All
              </button>
            </div>
            <ul className="mt-2 space-y-1.5 text-[13px] font-medium">
              <li className="flex items-center gap-2 rounded-lg bg-amber-50 px-2.5 py-1.5 text-amber-800">
                <FiCalendar className="h-4 w-4" aria-hidden /> {summary.pending} Pending
              </li>
              <li className="flex items-center gap-2 rounded-lg bg-green-50 px-2.5 py-1.5 text-green-800">
                <FiCalendar className="h-4 w-4" aria-hidden /> {summary.approved} Approved
              </li>
              <li className="flex items-center gap-2 rounded-lg bg-blue-50 px-2.5 py-1.5 text-blue-800">
                <FiCheck className="h-4 w-4" aria-hidden /> {summary.completed} Completed
              </li>
              <li className="flex items-center gap-2 rounded-lg bg-red-50 px-2.5 py-1.5 text-red-700">
                <FiX className="h-4 w-4" aria-hidden /> {summary.cancelled} Cancelled
              </li>
              <li className="flex items-center gap-2 rounded-lg bg-red-50 px-2.5 py-1.5 text-red-800">
                <FiXCircle className="h-4 w-4" aria-hidden /> {summary.rejected} Rejected
              </li>
            </ul>
          </div>
        </section>

        {/* Queue */}
        <section className="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <div className="flex flex-wrap items-center gap-2" role="tablist" aria-label="Filter by status">
            {TABS.map((t) => {
              const active = activeTab === t.key
              const count = t.key === 'all' ? counts.total : counts[t.key]
              return (
                <button
                  key={t.key}
                  type="button"
                  role="tab"
                  aria-selected={active}
                  onClick={() => setStatusFilter(t.filter)}
                  className={`inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition ${
                    active ? t.active : 'border-slate-200 bg-white hover:bg-slate-50'
                  } text-navy-900`}
                >
                  {t.key === 'all' ? <FiCalendar className="h-3.5 w-3.5" aria-hidden /> : <span className={`h-2 w-2 rounded-full ${t.dot}`} aria-hidden />}
                  {t.label}
                  <span className={`rounded-full px-1.5 py-0.5 text-[11px] font-semibold ${active ? 'bg-gold-500 text-navy-900' : 'bg-slate-100 text-slate-500'}`}>
                    {display(count)}
                  </span>
                </button>
              )
            })}
          </div>

          <div className="mt-3 flex flex-wrap items-center gap-2">
            <span className="relative inline-flex min-w-0 flex-1 items-center sm:max-w-xs">
              <FiSearch className="pointer-events-none absolute left-2.5 h-4 w-4 text-slate-400" aria-hidden />
              <input
                type="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search resident name, service, or contact..."
                aria-label="Search appointments"
                className="h-9 w-full rounded-lg border border-slate-300 bg-white pl-8 pr-2.5 text-[13px] text-navy-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
              />
            </span>
            <span className="relative inline-flex items-center">
              <select
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value)}
                aria-label="Filter by status"
                className="h-9 appearance-none rounded-lg border border-slate-300 bg-white pl-3 pr-8 text-[13px] font-medium text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
              >
                <option value="">All Status</option>
                <option value="pending">Pending</option>
                <option value="approved">Approved</option>
                <option value="completed">Completed</option><option value="no_show">No-show</option>
                <option value="cancelled">Cancelled</option>
              </select>
              <FiChevronDown className="pointer-events-none absolute right-2 h-4 w-4 text-navy-900" aria-hidden />
            </span>
            <span className="relative inline-flex items-center">
              <FiCalendar className="pointer-events-none absolute left-2.5 h-4 w-4 text-slate-400" aria-hidden />
              <select
                value={dateFilter ?? ''}
                onChange={(e) => setDateFilter(e.target.value || null)}
                aria-label="Filter by date"
                className="h-9 appearance-none rounded-lg border border-slate-300 bg-white pl-8 pr-8 text-[13px] font-medium text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
              >
                <option value="">Select date</option>
                {Object.keys(byDate).sort().map((d) => (
                  <option key={d} value={localYmd(asDate(d) ?? new Date(d))}>{shortDate(d)}</option>
                ))}
              </select>
              <FiChevronDown className="pointer-events-none absolute right-2 h-4 w-4 text-navy-900" aria-hidden />
            </span>
            <button
              type="button"
              onClick={resetFilters}
              className="h-9 rounded-lg border border-slate-300 px-3.5 text-[13px] font-semibold text-navy-900 hover:bg-slate-50"
            >
              Reset
            </button>
          </div>

          <div className="mt-3 overflow-x-auto">
            <table className="min-w-full text-left text-[13px]">
              <thead>
                <tr className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Reference</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Date &amp; Time</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Resident</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Service / Purpose</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Status</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td colSpan={6} className="px-3 py-8 text-center text-slate-500">Loading appointments…</td>
                  </tr>
                ) : pageRows.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="px-3 py-8 text-center text-slate-500">
                      {all.length === 0 ? 'No appointments.' : 'No appointments match your filters.'}
                    </td>
                  </tr>
                ) : (
                  pageRows.map((r) => {
                    const busy = busyId === r.id
                    const menuOpen = menuId === r.id
                    return (
                      <tr key={r.id} className="transition-colors hover:bg-slate-50" data-appointment-reference={r.reference ?? `APT-${String(r.id).padStart(8, '0')}`}>
                        <td className="whitespace-nowrap px-3 py-2.5 font-medium text-navy-900">{r.reference ?? `APT-${String(r.id).padStart(8, '0')}`}</td>
                        <td className="whitespace-nowrap px-3 py-2.5">
                          <p className="font-medium text-navy-900">{shortDate(r._date ?? r._dateKey)}</p>
                          <p className="text-xs text-slate-500">{timeFmt(r)}</p>
                        </td>
                        <td className="whitespace-nowrap px-3 py-2.5">
                          <p className="font-medium text-navy-900">{r.resident_name ?? r.user_name ?? 'Unknown Resident'}</p>
                          <p className="text-xs text-slate-500">{r.user_phone ?? r.user_email ?? ''}</p>
                        </td>
                        <td className="max-w-[220px] px-3 py-2.5">
                          <p className="truncate font-medium text-navy-900">{r.reason ?? '—'}</p>
                          {r.official_name_snapshot ? <p className="mt-1 text-xs text-slate-500">{r.official_name_snapshot} · {r.official_position_snapshot}</p> : null}
                          {r.rejection_reason ? <p className="mt-1 text-xs font-medium text-red-700">Reason: {r.rejection_reason}</p> : null}
                        </td>
                        <td className="whitespace-nowrap px-3 py-2.5">
                          <div className="flex items-center gap-1.5">
                            <StatusBadge status={r.status} tone={normStatus(r) === 'completed' ? 'blue' : undefined} />
                            {r.request_source === 'walk_in' ? (
                              <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">Walk-in</span>
                            ) : null}
                          </div>
                        </td>
                        <td className="whitespace-nowrap px-3 py-2.5">
                          <div className="flex items-center justify-end gap-1.5">
                            <button
                              type="button"
                              onClick={() => setSelected(r)}
                              className="rounded-md border border-brand-600/40 px-2.5 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-50"
                            >
                              View
                            </button>
                            {canApprove(r) ? (
                              <button
                                type="button"
                                disabled={busy}
                                onClick={() => postStatus(r.id, 'approved')}
                                className="rounded-md bg-green-700 px-2.5 py-1 text-xs font-semibold text-white hover:bg-green-600 disabled:opacity-50"
                              >
                                Approve
                              </button>
                            ) : null}
                            {canReject(r) ? (
                              <button type="button" disabled={busy} onClick={() => { setRejecting(r); setRejectionReason('') }} className="rounded-md border border-red-300 px-2.5 py-1 text-xs font-semibold text-red-700 hover:bg-red-50 disabled:opacity-50">Reject</button>
                            ) : null}
                            {canComplete(r) ? <button type="button" disabled={busy} onClick={() => postStatus(r.id,'no_show')}>No-show</button> : null}
                            {canComplete(r) ? (
                              <button
                                type="button"
                                disabled={busy}
                                onClick={() => postStatus(r.id, 'completed')}
                                className="rounded-md bg-brand-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-brand-700 disabled:opacity-50"
                              >
                                Complete
                              </button>
                            ) : null}
                            <span className="relative">
                              <button
                                type="button"
                                aria-label={`More actions for appointment ${r.id}`}
                                aria-expanded={menuOpen}
                                onClick={() => setMenuId(menuOpen ? null : r.id)}
                                className="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-navy-800"
                              >
                                <FiMoreVertical className="h-4 w-4" />
                              </button>
                              {menuOpen ? (
                                <>
                                  <button
                                    type="button"
                                    aria-label="Close menu"
                                    onClick={() => setMenuId(null)}
                                    className="fixed inset-0 z-10 cursor-default"
                                  />
                                  <span className="absolute right-0 z-20 w-40 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
                                    <button
                                      type="button"
                                      onClick={() => {
                                        setMenuId(null)
                                        setSelected(r)
                                      }}
                                      className="block w-full px-3 py-2 text-left text-xs font-medium text-navy-900 hover:bg-slate-50"
                                    >
                                      View details
                                    </button>
                                    {canCancel(r) ? (
                                      <button
                                        type="button"
                                        disabled={busy}
                                        onClick={() => postStatus(r.id, 'cancelled')}
                                        className="block w-full px-3 py-2 text-left text-xs font-medium text-red-600 hover:bg-red-50 disabled:opacity-50"
                                      >
                                        Cancel appointment
                                      </button>
                                    ) : null}
                                  </span>
                                </>
                              ) : null}
                            </span>
                          </div>
                        </td>
                      </tr>
                    )
                  })
                )}
              </tbody>
            </table>
          </div>

          <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2.5">
            <p className="text-xs text-slate-500">
              Showing {rangeStart} to {rangeEnd} of {filtered.length} appointments
            </p>
            <div className="flex items-center gap-1">
              <button
                type="button"
                aria-label="Previous page"
                disabled={safePage <= 1}
                onClick={() => setPage((p) => Math.max(1, p - 1))}
                className="rounded-lg border border-slate-200 p-1.5 text-slate-500 hover:bg-slate-50 disabled:opacity-40"
              >
                <FiChevronLeft className="h-4 w-4" />
              </button>
              {Array.from({ length: totalPages }, (_, i) => i + 1).map((n) => (
                <button
                  key={n}
                  type="button"
                  aria-label={`Page ${n}`}
                  aria-current={n === safePage ? 'page' : undefined}
                  onClick={() => setPage(n)}
                  className={`min-w-8 rounded-lg border px-2 py-1.5 text-xs font-semibold ${
                    n === safePage
                      ? 'border-navy-800 bg-navy-800 text-white'
                      : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                  }`}
                >
                  {n}
                </button>
              ))}
              <button
                type="button"
                aria-label="Next page"
                disabled={safePage >= totalPages}
                onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
                className="rounded-lg border border-slate-200 p-1.5 text-slate-500 hover:bg-slate-50 disabled:opacity-40"
              >
                <FiChevronRight className="h-4 w-4" />
              </button>
            </div>
          </div>
        </section>
      </div>

      {/* Detail modal — read-only view over the loaded row; actions reuse postStatus */}
      <Modal
        open={selected != null}
        title="Appointment details"
        subtitle={selected ? `Appointment #${selected.id}` : undefined}
        onClose={() => setSelected(null)}
        footer={
          <>
            {selected && canCancel(selected) ? <AppointmentReschedule key={selected.id} row={selected} disabled={busyId !== null} onSaved={async()=>{setSelected(null);await load()}}/> : null}
            {selected && canApprove(selected) ? (
              <button
                type="button"
                disabled={busyId === selected.id}
                onClick={() => postStatus(selected.id, 'approved')}
                className="rounded-lg bg-green-700 px-4 py-2 text-sm font-semibold text-white hover:bg-green-600 disabled:opacity-50"
              >
                Approve
              </button>
            ) : null}
            {selected && canReject(selected) ? (
              <button type="button" disabled={busyId === selected.id} onClick={() => { setRejecting(selected); setRejectionReason('') }} className="rounded-lg border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50 disabled:opacity-50">Reject</button>
            ) : null}
            {selected && canComplete(selected) ? <button type="button" disabled={busyId === selected.id} onClick={() => postStatus(selected.id,'no_show')}>No-show</button> : null}
            {selected && canComplete(selected) ? (
              <button
                type="button"
                disabled={busyId === selected.id}
                onClick={() => postStatus(selected.id, 'completed')}
                className="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50"
              >
                Complete
              </button>
            ) : null}
            {selected && canCancel(selected) ? (
              <button
                type="button"
                disabled={busyId === selected.id}
                onClick={() => postStatus(selected.id, 'cancelled')}
                className="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-500 disabled:opacity-50"
              >
                Cancel
              </button>
            ) : null}
            <button
              type="button"
              onClick={() => setSelected(null)}
              className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-navy-800 hover:bg-slate-50"
            >
              Close
            </button>
          </>
        }
      >
        {error ? <Alert tone="error">{error}</Alert> : null}
        {selected ? (
          <dl className="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
            <div>
              <dt className="text-xs font-medium text-slate-500">Resident</dt>
              <dd className="mt-0.5 font-medium text-navy-900">{selected.resident_name ?? selected.user_name ?? 'Unknown Resident'}</dd>
            </div>
            <div>
              <dt className="text-xs font-medium text-slate-500">Contact</dt>
              <dd className="mt-0.5 text-navy-900">{selected.user_phone ?? selected.user_email ?? '—'}</dd>
            </div>
            <div>
              <dt className="text-xs font-medium text-slate-500">Date</dt>
              <dd className="mt-0.5 text-navy-900">{shortDate(selected._date ?? selected._dateKey)}</dd>
            </div>
            <div>
              <dt className="text-xs font-medium text-slate-500">Assigned time</dt>
              <dd className="mt-0.5 text-navy-900">
                {String(selected.start_time ?? '').slice(0, 5)}{selected.end_time ? ` – ${String(selected.end_time).slice(0, 5)}` : ''} (Asia/Manila)
              </dd>
            </div>
            <div className="sm:col-span-2">
              <dt className="text-xs font-medium text-slate-500">Appointment official</dt>
              <dd className="mt-0.5 text-navy-900">{selected.official_name_snapshot ? `${selected.official_name_snapshot} · ${selected.official_position_snapshot ?? ''}` : 'Not recorded for this appointment'}</dd>
            </div>
            {selected.rejection_reason ? <div className="sm:col-span-2"><dt className="text-xs font-medium text-slate-500">Rejection reason</dt><dd className="mt-0.5 whitespace-pre-wrap text-red-700">{selected.rejection_reason}</dd></div> : null}
            <div className="sm:col-span-2">
              <dt className="text-xs font-medium text-slate-500">Service / Purpose</dt>
              <dd className="mt-0.5 whitespace-pre-wrap text-navy-900">{selected.reason ?? '—'}</dd>
            </div>
            <div>
              <dt className="text-xs font-medium text-slate-500">Status</dt>
              <dd className="mt-1">
                <StatusBadge status={selected.status} tone={normStatus(selected) === 'completed' ? 'blue' : undefined} />
              </dd>
            </div>
            {selected.created_at ? (
              <div>
                <dt className="text-xs font-medium text-slate-500">Booked</dt>
                <dd className="mt-0.5 text-navy-900">{String(selected.created_at).replace('T', ' ').slice(0, 16)}</dd>
              </div>
            ) : null}
          </dl>
        ) : null}
      </Modal>
      <Modal open={rejecting != null} title="Reject appointment" subtitle={rejecting ? `Appointment #${rejecting.id}` : undefined} onClose={() => { setRejecting(null); setRejectionReason('') }} footer={<><button type="button" onClick={() => { setRejecting(null); setRejectionReason('') }} className="rounded-lg border border-slate-300 px-4 py-2 text-sm">Back</button><button type="button" disabled={!rejectionReason.trim() || busyId === rejecting?.id} onClick={() => rejecting && void postStatus(rejecting.id,'rejected',rejectionReason)} className="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Reject appointment</button></>}>
        <p className="mb-2 text-sm text-slate-600">A reason is required and will remain visible in the resident’s appointment history.</p>
        <label className="block text-sm font-medium text-slate-700">Reason<textarea required maxLength={1000} value={rejectionReason} onChange={(event)=>setRejectionReason(event.target.value)} rows={4} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" /></label>
        {error ? <Alert tone="error">{error}</Alert> : null}
      </Modal>
    </div>
  )
}
