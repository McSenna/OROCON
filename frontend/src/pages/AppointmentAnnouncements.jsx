/**
 * Appointment date notices — GET /appointment/announcements, POST /appointment/announcement/create.
 * Fields: date, message, type (info|warning|unavailable). Type "unavailable" blocks
 * new bookings for that date (backend-enforced). No edit/delete/status endpoints
 * exist, so this page offers create, search, type filter and client pagination.
 * Same endpoints, payloads and rules; presentation only.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  FiBell,
  FiCalendar,
  FiCheckCircle,
  FiChevronDown,
  FiChevronLeft,
  FiChevronRight,
  FiInfo,
  FiSearch,
  FiSlash,
} from 'react-icons/fi'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import { documentRequestKey } from '../admin/documents/documentWorkflow.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function shortDate(value) {
  const d = value instanceof Date ? value : new Date(value)
  if (Number.isNaN(d.getTime())) return String(value ?? '—')
  return new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }).format(d)
}

/** Real backend values; display labels only (API still receives the raw value). */
const TYPES = [
  { value: 'info', label: 'Info' },
  { value: 'warning', label: 'Warning' },
  { value: 'unavailable', label: 'Office Closed' },
]

const TYPE_BADGE = {
  unavailable: 'bg-red-100 text-red-700',
  warning: 'bg-amber-100 text-amber-800',
  info: 'bg-blue-100 text-blue-700',
}

function typeLabel(value) {
  return TYPES.find((t) => t.value === value)?.label ?? value
}

const PAGE_SIZE = 8

function manilaDate() {
  const parts = new Intl.DateTimeFormat('en', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date())
  const value = (type) => parts.find((part) => part.type === type).value
  return [value('year'), value('month'), value('day')].join('-')
}

export default function AppointmentAnnouncements() {
  const inFlight = useRef(false)
  const retry = useRef(null)
  const [rows, setRows] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [date, setDate] = useState(() => manilaDate())
  const [message, setMessage] = useState('')
  const [type, setType] = useState('info')
  const [saving, setSaving] = useState(false)
  const [search, setSearch] = useState('')
  const [typeFilter, setTypeFilter] = useState('all')
  const [page, setPage] = useState(1)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get('/appointment/announcements')
      if (!data?.success) {
        setError(data?.message || 'Could not load announcements.')
        setRows([])
        return
      }
      setRows(Array.isArray(data.data?.announcements) ? data.data.announcements : [])
    } catch (err) {
      setError(errMsg(err))
      setRows([])
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    load()
  }, [load])

  useEffect(() => {
    setPage(1)
  }, [search, typeFilter, rows.length])

  const create = async (e) => {
    e.preventDefault()
    if (inFlight.current) return
    if (!message.trim()) {
      setError('Enter a message.')
      return
    }
    inFlight.current = true
    setSaving(true)
    setError('')
    setNotice('')
    try {
      const payload = { date, message: message.trim(), type }
      const signature = JSON.stringify(payload)
      if (retry.current?.signature !== signature) retry.current = { signature, key: documentRequestKey() }
      const { data } = await api.post('/appointment/announcement/create', { ...payload, request_key: retry.current.key })
      if (!data?.success) {
        setError(data?.message || 'Create failed.')
        return
      }
      retry.current = null
      setMessage('')
      setNotice(`${date}: ${data?.message || 'Announcement added.'} ${data.data?.existing_bookings ?? 0} existing appointments retained.`)
      await load()
    } catch (err) {
      setError(errMsg(err))
    } finally {
      inFlight.current = false
      setSaving(false)
    }
  }

  const clearForm = () => {
    setMessage('')
    setType('info')
    setDate(manilaDate())
    setError('')
  }

  const total = rows.length
  const unavailableDates = useMemo(
    () => new Set(rows.filter((r) => r.type === 'unavailable').map((r) => r.date)).size,
    [rows]
  )
  const informational = useMemo(() => rows.filter((r) => r.type !== 'unavailable').length, [rows])

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase()
    const list = rows.filter((r) => {
      if (typeFilter !== 'all' && r.type !== typeFilter) return false
      if (!q) return true
      return (
        String(r.message ?? '').toLowerCase().includes(q) ||
        String(r.type ?? '').toLowerCase().includes(q) ||
        String(r.date ?? '').toLowerCase().includes(q)
      )
    })
    return [...list].sort((a, b) => String(b.date ?? '').localeCompare(String(a.date ?? '')) || (b.id ?? 0) - (a.id ?? 0))
  }, [rows, search, typeFilter])

  const totalPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE))
  const safePage = Math.min(page, totalPages)
  const pageRows = filtered.slice((safePage - 1) * PAGE_SIZE, safePage * PAGE_SIZE)
  const rangeStart = filtered.length === 0 ? 0 : (safePage - 1) * PAGE_SIZE + 1
  const rangeEnd = Math.min(safePage * PAGE_SIZE, filtered.length)

  const display = (v) => (loading ? '…' : v)
  const blockingSelected = type === 'unavailable'

  return (
    <div className="space-y-4">
      {/* Breadcrumb */}
      <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-[13px]">
        <Link to="/dashboard" className="font-medium text-slate-500 hover:text-navy-800 hover:underline">
          Home
        </Link>
        <span aria-hidden className="text-slate-400">›</span>
        <span className="text-slate-500">Appointment Announcements</span>
      </nav>

      {/* Header */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex min-w-0 items-center gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900" aria-hidden>
            <FiBell className="h-6 w-6" />
          </span>
          <div className="min-w-0">
            <h2 className="text-xl font-bold tracking-tight text-navy-900 sm:text-2xl">Appointment Announcements</h2>
            <p className="mt-0.5 text-[13px] text-slate-500">Set unavailable dates and share important announcements for appointment scheduling.</p>
          </div>
        </div>
        <p className="border-l-2 border-gold-500 pl-4 text-right text-[15px] font-semibold italic leading-snug text-navy-800">
          “Tuloy sa
          <br />
          Mas Maunlad na Bukas.”
        </p>
      </div>

      {error ? <Alert tone="error">{error}</Alert> : null}
      {notice ? <Alert tone="success">{notice}</Alert> : null}

      {/* KPI cards */}
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700" aria-hidden>
            <FiCalendar className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Total Announcements</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{display(total)}</p>
            <p className="text-xs text-slate-500">All announcements</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-red-100 text-red-600" aria-hidden>
            <FiSlash className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Unavailable Dates</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{display(unavailableDates)}</p>
            <p className="text-xs text-slate-500">No booking allowed</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-green-100 text-green-700" aria-hidden>
            <FiCheckCircle className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Informational Notices</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{display(informational)}</p>
            <p className="text-xs text-slate-500">Bookings still allowed</p>
          </div>
        </div>
      </div>

      {/* Two-column content */}
      <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-3">
        {/* Form */}
        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-soft">
          <h3 className="text-[15px] font-bold text-navy-900">Add Announcement</h3>
          <p className="mt-0.5 text-[13px] text-slate-500">Block a date or post an important notice for residents.</p>
          <form onSubmit={create} className="mt-4 space-y-4">
            <div>
              <label htmlFor="aa-date" className="mb-1 block text-[13px] font-semibold text-navy-900">
                Date <span aria-hidden className="text-red-600">*</span>
              </label>
              <input
                id="aa-date"
                type="date"
                required
                value={date}
                onChange={(e) => setDate(e.target.value)}
                disabled={saving}
                className="oc-input h-11"
              />
            </div>
            <div>
              <label htmlFor="aa-type" className="mb-1 block text-[13px] font-semibold text-navy-900">
                Type <span aria-hidden className="text-red-600">*</span>
              </label>
              <span className="relative block">
                <select
                  id="aa-type"
                  value={type}
                  onChange={(e) => setType(e.target.value)}
                  disabled={saving}
                  className="oc-input h-11 appearance-none pr-9"
                >
                  <option value="unavailable">Office Closed / Holiday</option>
                  <option value="warning">Warning</option>
                  <option value="info">Info</option>
                </select>
                <FiChevronDown className="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-navy-900" aria-hidden />
              </span>
            </div>
            <div>
              <label htmlFor="aa-message" className="mb-1 block text-[13px] font-semibold text-navy-900">
                Message <span aria-hidden className="text-red-600">*</span>
              </label>
              <textarea
                id="aa-message"
                value={message}
                onChange={(e) => setMessage(e.target.value)} maxLength={5000}
                rows={4}
                required
                disabled={saving}
                placeholder="e.g. Barangay Captain on leave — front desk only."
                className="oc-input resize-none"
              />
            </div>
            <div className="flex flex-wrap gap-2">
              <button
                type="submit"
                disabled={saving}
                className="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg border border-gold-500 bg-gold-500 px-4 py-2.5 text-sm font-bold text-navy-900 transition hover:bg-gold-400 disabled:cursor-not-allowed disabled:opacity-60"
              >
                <FiBell className="h-4 w-4" aria-hidden />
                {saving ? 'Saving…' : 'Add Announcement'}
              </button>
              <button
                type="button"
                onClick={clearForm}
                disabled={saving}
                className="rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-navy-900 transition hover:bg-slate-50 disabled:opacity-50"
              >
                Clear
              </button>
            </div>
          </form>
          <div className="mt-4 flex gap-2.5 rounded-lg border border-blue-200 bg-blue-50 px-3.5 py-3">
            <FiInfo className="mt-0.5 h-4 w-4 shrink-0 text-blue-600" aria-hidden />
            <p className="text-xs leading-relaxed text-blue-900">
              {blockingSelected
                ? 'Office Closed will prevent new bookings for the selected date.'
                : 'Info and Warning notices keep bookings available for the selected date.'}
            </p>
          </div>
        </section>

        {/* Table */}
        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-soft lg:col-span-2">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h3 className="text-[15px] font-bold text-navy-900">Recent Announcements</h3>
              <p className="mt-0.5 text-[13px] text-slate-500">View and manage all announcements.</p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <span className="relative inline-flex items-center">
                <FiSearch className="pointer-events-none absolute left-2.5 h-4 w-4 text-slate-400" aria-hidden />
                <input
                  type="search"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Search announcements..."
                  aria-label="Search announcements"
                  className="h-9 w-52 rounded-lg border border-slate-300 bg-white pl-8 pr-2.5 text-[13px] text-navy-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
                />
              </span>
              <span className="relative inline-flex items-center">
                <select
                  value={typeFilter}
                  onChange={(e) => setTypeFilter(e.target.value)}
                  aria-label="Filter by type"
                  className="h-9 appearance-none rounded-lg border border-slate-300 bg-white pl-3 pr-8 text-[13px] font-medium text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
                >
                  <option value="all">All Types</option>
                  {TYPES.map((t) => (
                    <option key={t.value} value={t.value}>{t.label}</option>
                  ))}
                </select>
                <FiChevronDown className="pointer-events-none absolute right-2 h-4 w-4 text-navy-900" aria-hidden />
              </span>
            </div>
          </div>

          <div className="mt-3 overflow-x-auto">
            <table className="min-w-full text-left text-[13px]">
              <thead>
                <tr className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">#</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Date</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Type</th>
                  <th scope="col" className="bg-slate-50 px-3 py-2.5">Message</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td colSpan={4} className="px-3 py-8 text-center text-slate-500">Loading announcements…</td>
                  </tr>
                ) : pageRows.length === 0 ? (
                  <tr>
                    <td colSpan={4} className="px-3 py-8 text-center text-slate-500">
                      {rows.length === 0 ? 'No announcements yet.' : 'No announcements match your search.'}
                    </td>
                  </tr>
                ) : (
                  pageRows.map((r, i) => (
                    <tr key={r.id} className="transition-colors hover:bg-slate-50">
                      <td className="whitespace-nowrap px-3 py-2.5 text-slate-500">{(safePage - 1) * PAGE_SIZE + i + 1}</td>
                      <td className="whitespace-nowrap px-3 py-2.5 text-slate-600">{shortDate(r.date)}</td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <span className={`inline-flex items-center whitespace-nowrap rounded-md px-2 py-1 text-xs font-semibold ${TYPE_BADGE[r.type] ?? 'bg-slate-100 text-slate-600'}`}>
                          {typeLabel(r.type)}
                        </span>
                      </td>
                      <td className="min-w-60 px-3 py-2.5 text-slate-600">
                        <span className="line-clamp-2">{r.message}</span>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>

          <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2.5">
            <p className="text-xs text-slate-500">
              Showing {rangeStart} to {rangeEnd} of {filtered.length} announcements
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
    </div>
  )
}
