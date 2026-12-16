/**
 * Barangay announcements — GET /admin/announcements, POST /admin/announcement/create|update|status.
 * Fields: title, message, is_active, created_at. No type, schedule, or delete
 * endpoints exist. Same endpoints, payloads and rules; presentation only.
 */
import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  FiBell,
  FiCheckCircle,
  FiChevronDown,
  FiChevronLeft,
  FiChevronRight,
  FiEdit2,
  FiEye,
  FiInfo,
  FiVolume2,
  FiPower,
  FiSearch,
  FiSend,
  FiXCircle,
} from 'react-icons/fi'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import Modal from '../components/Modal.jsx'
import StatusBadge from '../components/StatusBadge.jsx'

const emptyForm = { title: '', message: '' }
const TITLE_MAX = 160
const MSG_MAX = 5000
const PAGE_SIZE = 8

function errorMessage(error) {
  return error.response?.data?.message || error.message || 'Request failed.'
}

function postedFmt(value) {
  const d = value instanceof Date ? value : new Date(value)
  if (Number.isNaN(d.getTime())) return '—'
  const date = new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }).format(d)
  const time = new Intl.DateTimeFormat('en-PH', { hour: 'numeric', minute: '2-digit' }).format(d)
  return { date, time }
}

const isActive = (row) => Number(row?.is_active) === 1

export default function Announcements() {
  const [rows, setRows] = useState([])
  const [form, setForm] = useState(emptyForm)
  const [editingId, setEditingId] = useState(null)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('all')
  const [page, setPage] = useState(1)
  const [viewing, setViewing] = useState(null)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get('/admin/announcements')
      if (!data?.success) throw new Error(data?.message || 'Could not load announcements.')
      setRows(Array.isArray(data.data?.announcements) ? data.data.announcements : [])
    } catch (error) {
      setError(errorMessage(error))
      setRows([])
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    setPage(1)
  }, [search, statusFilter, rows.length])

  async function submit(event) {
    event.preventDefault()
    if (!form.title.trim() || !form.message.trim()) return
    setSaving(true)
    setError('')
    setNotice('')
    try {
      const endpoint = editingId ? '/admin/announcement/update' : '/admin/announcement/create'
      const payload = editingId ? { ...form, id: editingId } : form
      const { data } = await api.post(endpoint, payload)
      if (!data?.success) throw new Error(data?.message || 'Could not save announcement.')
      setForm(emptyForm)
      setEditingId(null)
      setNotice(data?.message || (editingId ? 'Announcement updated.' : 'Announcement published.'))
      await load()
    } catch (error) {
      setError(errorMessage(error))
    } finally {
      setSaving(false)
    }
  }

  async function setStatus(row) {
    setError('')
    try {
      const { data } = await api.post('/admin/announcement/status', { id: row.id, is_active: !Number(row.is_active) })
      if (!data?.success) throw new Error(data?.message || 'Could not update announcement.')
      await load()
    } catch (error) {
      setError(errorMessage(error))
    }
  }

  function clearForm() {
    setForm(emptyForm)
    setEditingId(null)
  }

  const total = rows.length
  const activeCount = rows.filter(isActive).length
  const inactiveCount = total - activeCount

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase()
    const list = rows.filter((r) => {
      if (statusFilter === 'active' && !isActive(r)) return false
      if (statusFilter === 'inactive' && isActive(r)) return false
      if (!q) return true
      return (
        String(r.title ?? '').toLowerCase().includes(q) ||
        String(r.message ?? '').toLowerCase().includes(q)
      )
    })
    return [...list].sort((a, b) => new Date(b.created_at).getTime() - new Date(a.created_at).getTime())
  }, [rows, search, statusFilter])

  const totalPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE))
  const safePage = Math.min(page, totalPages)
  const pageRows = filtered.slice((safePage - 1) * PAGE_SIZE, safePage * PAGE_SIZE)
  const rangeStart = filtered.length === 0 ? 0 : (safePage - 1) * PAGE_SIZE + 1
  const rangeEnd = Math.min(safePage * PAGE_SIZE, filtered.length)

  const display = (v) => (loading ? '…' : v)

  return (
    <div className="space-y-4">
      {/* Breadcrumb */}
      <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-[13px]">
        <Link to="/dashboard" className="font-medium text-slate-500 hover:text-navy-800 hover:underline">
          Home
        </Link>
        <span aria-hidden className="text-slate-400">›</span>
        <span className="text-slate-500">Announcements</span>
      </nav>

      {/* Header */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex min-w-0 items-center gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900" aria-hidden>
            <FiBell className="h-6 w-6" />
          </span>
          <div className="min-w-0">
            <h2 className="text-xl font-bold tracking-tight text-navy-900 sm:text-2xl">Barangay Announcements</h2>
            <p className="mt-0.5 text-[13px] text-slate-500">Create and manage announcements for residents. Active notices appear on the resident dashboard.</p>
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
            <FiVolume2 className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Total Announcements</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{display(total)}</p>
            <p className="text-xs text-slate-500">All announcements</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-green-100 text-green-700" aria-hidden>
            <FiCheckCircle className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Active</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{display(activeCount)}</p>
            <p className="text-xs text-slate-500">Currently displayed</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-red-100 text-red-600" aria-hidden>
            <FiXCircle className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Inactive</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{display(inactiveCount)}</p>
            <p className="text-xs text-slate-500">No longer displayed</p>
          </div>
        </div>
      </div>

      {/* Two-column content */}
      <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-3">
        {/* Form */}
        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-soft">
          <h3 className="text-[15px] font-bold text-navy-900">{editingId ? 'Edit Announcement' : 'Add Announcement'}</h3>
          <p className="mt-0.5 text-[13px] text-slate-500">Post important updates, reminders, or advisory for residents.</p>
          <form onSubmit={submit} className="mt-4 space-y-4">
            <div>
              <label htmlFor="ann-title" className="mb-1 block text-[13px] font-semibold text-navy-900">
                Title <span aria-hidden className="text-red-600">*</span>
              </label>
              <input
                id="ann-title"
                value={form.title}
                onChange={(event) => setForm((current) => ({ ...current, title: event.target.value }))}
                maxLength={TITLE_MAX}
                required
                placeholder="e.g. Barangay Hall Closure"
                disabled={saving}
                className="oc-input h-11"
              />
            </div>
            <div>
              <label htmlFor="ann-message" className="mb-1 block text-[13px] font-semibold text-navy-900">
                Message <span aria-hidden className="text-red-600">*</span>
              </label>
              <textarea
                id="ann-message"
                value={form.message}
                onChange={(event) => setForm((current) => ({ ...current, message: event.target.value }))}
                maxLength={MSG_MAX}
                rows={4}
                required
                disabled={saving}
                placeholder="Write your announcement here..."
                className="oc-input resize-none"
              />
              <p className="mt-1 text-right text-xs text-slate-400">
                {form.message.length}/{MSG_MAX}
              </p>
            </div>
            <div className="flex flex-wrap gap-2">
              <button
                type="submit"
                disabled={saving}
                className="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg border border-gold-500 bg-gold-500 px-4 py-2.5 text-sm font-bold text-navy-900 transition hover:bg-gold-400 disabled:cursor-not-allowed disabled:opacity-60"
              >
                <FiSend className="h-4 w-4" aria-hidden />
                {saving ? 'Saving...' : editingId ? 'Save changes' : 'Publish Announcement'}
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
              Active announcements will appear on the resident dashboard. Use this to inform residents about holidays, office schedules, or important updates.
            </p>
          </div>
        </section>

        {/* Table */}
        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-soft lg:col-span-2">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h3 className="text-[15px] font-bold text-navy-900">All Announcements</h3>
              <p className="mt-0.5 text-[13px] text-slate-500">View, edit, or remove announcements.</p>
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
                  value={statusFilter}
                  onChange={(e) => setStatusFilter(e.target.value)}
                  aria-label="Filter by status"
                  className="h-9 appearance-none rounded-lg border border-slate-300 bg-white pl-3 pr-8 text-[13px] font-medium text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
                >
                  <option value="all">All Status</option>
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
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
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Title</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Date Posted</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Status</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td colSpan={5} className="px-3 py-8 text-center text-slate-500">Loading announcements…</td>
                  </tr>
                ) : pageRows.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-3 py-8 text-center text-slate-500">
                      {rows.length === 0 ? 'No announcements yet.' : 'No announcements match your search.'}
                    </td>
                  </tr>
                ) : (
                  pageRows.map((row, i) => {
                    const active = isActive(row)
                    const posted = postedFmt(row.created_at)
                    return (
                      <tr key={row.id} className="transition-colors hover:bg-slate-50">
                        <td className="whitespace-nowrap px-3 py-2.5 text-slate-500">{(safePage - 1) * PAGE_SIZE + i + 1}</td>
                        <td className="max-w-56 px-3 py-2.5 font-medium text-navy-900">
                          <span className="line-clamp-2">{row.title}</span>
                        </td>
                        <td className="whitespace-nowrap px-3 py-2.5">
                          <p className="text-slate-600">{posted.date}</p>
                          <p className="text-xs text-slate-400">{posted.time}</p>
                        </td>
                        <td className="whitespace-nowrap px-3 py-2.5">
                          <StatusBadge status={active ? 'active' : 'inactive'} />
                        </td>
                        <td className="whitespace-nowrap px-3 py-2.5">
                          <div className="flex items-center justify-end gap-1.5">
                            <button
                              type="button"
                              onClick={() => setViewing(row)}
                              aria-label={`View announcement ${row.title}`}
                              className="rounded-lg border border-slate-200 p-1.5 text-slate-500 hover:bg-slate-50 hover:text-navy-800"
                            >
                              <FiEye className="h-4 w-4" />
                            </button>
                            <button
                              type="button"
                              onClick={() => { setEditingId(row.id); setForm({ title: row.title, message: row.message }) }}
                              aria-label={`Edit announcement ${row.title}`}
                              className="rounded-lg border border-slate-200 p-1.5 text-slate-500 hover:bg-slate-50 hover:text-navy-800"
                            >
                              <FiEdit2 className="h-4 w-4" />
                            </button>
                            <button
                              type="button"
                              onClick={() => void setStatus(row)}
                              aria-label={`${active ? 'Deactivate' : 'Activate'} announcement ${row.title}`}
                              className={`rounded-lg border p-1.5 ${
                                active
                                  ? 'border-red-200 text-red-600 hover:bg-red-50'
                                  : 'border-green-200 text-green-700 hover:bg-green-50'
                              }`}
                            >
                              <FiPower className="h-4 w-4" />
                            </button>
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

      {/* Read-only view over the loaded row (no new endpoint) */}
      <Modal
        open={viewing != null}
        title={viewing?.title ?? 'Announcement'}
        subtitle={viewing ? postedFmt(viewing.created_at).date : undefined}
        onClose={() => setViewing(null)}
        footer={
          <button
            type="button"
            onClick={() => setViewing(null)}
            className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-navy-800 hover:bg-slate-50"
          >
            Close
          </button>
        }
      >
        {viewing ? (
          <div className="space-y-3 text-sm">
            <StatusBadge status={isActive(viewing) ? 'active' : 'inactive'} />
            <p className="whitespace-pre-wrap leading-relaxed text-navy-900">{viewing.message}</p>
          </div>
        ) : null}
      </Modal>
    </div>
  )
}
