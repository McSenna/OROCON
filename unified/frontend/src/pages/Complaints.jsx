/**
 * Complaints — GET /complaints, POST /complaint/update-status, POST /complaint/respond,
 * GET /complaint/image/:id (blob). Automatically received, staff review/handling,
 * documented resolution/closure; legacy pending/rejected rows remain readable.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import useLinkedTransaction from '../admin/residents/useLinkedTransaction.js'
import { Link } from 'react-router-dom'
import {
  FiCalendar,
  FiCheckCircle,
  FiChevronDown,
  FiChevronLeft,
  FiChevronRight,
  FiClipboard,
  FiClock,
  FiEdit2,
  FiEye,
  FiMoreVertical,
  FiRefreshCw,
  FiSearch,
} from 'react-icons/fi'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import Modal from '../components/Modal.jsx'
import StatusBadge from '../components/StatusBadge.jsx'
import { complaintMutation,complaintTransitions } from '../utils/complaintWorkflow.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function normStatus(r) {
  return String(r?.status ?? '').toLowerCase().trim()
}

function initials(name) {
  const parts = String(name ?? '').trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0) return '?'
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
}

function fmtSubmitted(value) {
  const utc=typeof value==='string'&&/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/.test(value)?value.replace(' ','T')+'Z':value
  const d = value instanceof Date ? value : new Date(utc)
  if (Number.isNaN(d.getTime())) return { date: '—', time: '',ymd:'' }
  const parts=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Manila',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(d)
  const part=t=>parts.find(v=>v.type===t).value
  return {
    date: new Intl.DateTimeFormat('en-PH', {timeZone:'Asia/Manila', month: 'short', day: 'numeric', year: 'numeric' }).format(d),
    time: new Intl.DateTimeFormat('en-PH', {timeZone:'Asia/Manila', hour: 'numeric', minute: '2-digit' }).format(d),ymd:`${part('year')}-${part('month')}-${part('day')}`,
  }
}

/** Deterministic soft palette per category (presentation only; values untouched). */
const CAT_TONES = [
  'bg-blue-100 text-blue-700',
  'bg-amber-100 text-amber-800',
  'bg-green-100 text-green-700',
  'bg-purple-100 text-purple-700',
  'bg-slate-100 text-slate-600',
]

function catTone(category) {
  const s = String(category ?? '')
  let h = 0
  for (let i = 0; i < s.length; i += 1) h = (h * 31 + s.charCodeAt(i)) >>> 0
  return CAT_TONES[h % CAT_TONES.length]
}

const PAGE_SIZE = 8

const STATUS_OPTIONS = [
  { value: 'all', label: 'All Statuses' },
  { value: 'received', label: 'Received' },
  { value: 'under_review', label: 'Under Review' },
  { value: 'pending', label: 'Legacy Pending' },
  { value: 'in_progress', label: 'In Progress' },
  { value: 'resolved', label: 'Resolved' },
  { value: 'closed', label: 'Closed' },
  { value: 'rejected', label: 'Legacy Rejected' },
]

function ComplaintThumb({ complaint, url, onLoad, onOpen, error }) {
  useEffect(() => { if (complaint.image) void onLoad(complaint) }, [complaint, onLoad])
  if (!complaint.image) return <span className="text-xs text-slate-400">No image</span>
  if (!url) {
    if (error) return <button type="button" className="text-xs underline" onClick={() => void onLoad(complaint)}>Retry photo</button>
    return <span className="inline-block h-12 w-16 animate-pulse rounded-md bg-slate-100" aria-label="Loading photo" />
  }
  return (
    <button type="button" onClick={() => onOpen(complaint)} aria-label={`View photo for complaint ${complaint.id}`} className="inline-block">
      <img src={url} alt="" loading="lazy" className="h-12 w-16 rounded-md object-cover ring-1 ring-slate-200 hover:ring-gold-500" />
    </button>
  )
}

export default function Complaints() {
  const mutationLock = useRef(false)
  const inFlightImages = useRef(new Set())
  const mounted = useRef(true)
  const [imageErrors, setImageErrors] = useState({})
  const [rows, setRows] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [draft, setDraft] = useState({})
  const [savingId, setSavingId] = useState(null)
  const [busyId, setBusyId] = useState(null)
  const [imageBlobUrls, setImageBlobUrls] = useState({})
  const imageBlobUrlsRef = useRef({})
  const [search, setSearch] = useState('')
  const [categoryFilter, setCategoryFilter] = useState('all')
  const [statusFilter, setStatusFilter] = useState('all')
  const [dayFilter, setDayFilter] = useState('')
  const [page, setPage] = useState(1)
  const [menuId, setMenuId] = useState(null)
  const [selected, setSelected] = useState(null)
  const [handling,setHandling]=useState({target:'',reason:'',resolution:'',closure_reason:''})

  const openComplaint = (row) => { setDraft((current) => ({ ...current, [row.id]: row.response ?? '' })); setHandling({target:'',reason:'',resolution:'',closure_reason:row.status==='resolved'?'resolved':''});setSelected(row) }
  useLinkedTransaction(rows, loading, openComplaint, setError)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get('/complaints')
      if (!data?.success) {
        setError(data?.message || 'Could not load complaints.')
        setRows([])
        return
      }
      const list = Array.isArray(data.data?.complaints) ? data.data.complaints : []
      setRows(list)
      setDraft((prev) => {
        const next = { ...prev }
        for (const r of list) {
          if (next[r.id] === undefined && r.response) next[r.id] = r.response
        }
        return next
      })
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
    mounted.current = true
    return () => {
      mounted.current = false
      Object.values(imageBlobUrlsRef.current).forEach((url) => {
        if (url?.startsWith('blob:')) URL.revokeObjectURL(url)
      })
    }
  }, [])

  useEffect(() => {
    setPage(1)
    setMenuId(null)
  }, [search, categoryFilter, statusFilter, dayFilter, rows.length])

  const loadImage = useCallback(async (complaint) => {
    if (!complaint?.image || imageBlobUrlsRef.current[complaint.id] || inFlightImages.current.has(complaint.id)) return
    inFlightImages.current.add(complaint.id)
    setImageErrors((current) => ({ ...current, [complaint.id]: false }))
    try {
      const { data, headers } = await api.get(`/complaint/image/${complaint.id}`, {
        responseType: 'blob',
      })
      if (!mounted.current) return
      if (!['image/jpeg','image/png'].includes(String(headers?.['content-type'] || '').split(';')[0])) throw new Error('Unsupported image response.')
      const url = URL.createObjectURL(data)
      const previousUrl = imageBlobUrlsRef.current[complaint.id]
      if (previousUrl && previousUrl !== url) URL.revokeObjectURL(previousUrl)
      const next = { ...imageBlobUrlsRef.current, [complaint.id]: url }
      imageBlobUrlsRef.current = next
      setImageBlobUrls(next)
      setImageErrors((current) => ({ ...current, [complaint.id]: false }))
    } catch {
      if (mounted.current) setImageErrors((current) => ({ ...current, [complaint.id]: true }))
    } finally { inFlightImages.current.delete(complaint.id) }
  }, [])

  const updateStatus = async (id, status) => {
    if (mutationLock.current) return
    mutationLock.current = true
    setBusyId(id)
    setError('')
    try {
      const { data } = await api.post('/complaint/update-status', complaintMutation(selected?.id === id ? selected : rows.find((row) => row.id === id), 'status', status,handling))
      if (!data?.success) {
        setError(data?.message || 'Update failed.')
        return
      }
      setSelected(null)
      setMenuId(null)
      await load()
    } catch (err) {
      if (err.response?.status === 409) { setSelected(null); await load() }
      setError(errMsg(err))
    } finally {
      mutationLock.current = false
      setBusyId(null)
    }
  }

  const saveResponse = async (id) => {
    const response = String(draft[id] ?? '').trim()
    if (!response) {
      setError('Enter a response message first.')
      return
    }
    if (mutationLock.current) return
    mutationLock.current = true
    setSavingId(id)
    setError('')
    try {
      const { data } = await api.post('/complaint/respond', complaintMutation(selected?.id === id ? selected : rows.find((row) => row.id === id), 'response', response))
      if (!data?.success) {
        setError(data?.message || 'Could not save response.')
        return
      }
      setSelected(null)
      setDraft((current) => { const next = { ...current }; delete next[id]; return next })
      await load()
    } catch (err) {
      if (err.response?.status === 409) { setSelected(null); setDraft((current) => { const next = { ...current }; delete next[id]; return next }); await load() }
      setError(errMsg(err))
    } finally {
      mutationLock.current = false
      setSavingId(null)
    }
  }

  const counts = useMemo(() => {
    const c = { total: rows.length, received:0,under_review:0,closed:0,pending: 0, in_progress: 0, resolved: 0 }
    for (const r of rows) {
      const s = normStatus(r)
      if(Object.hasOwn(c,s))c[s]+=1
    }
    return c
  }, [rows])

  const categories = useMemo(() => {
    const set = new Set()
    for (const r of rows) {
      if (r.category) set.add(r.category)
    }
    return [...set].sort((a, b) => String(a).localeCompare(String(b)))
  }, [rows])

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase()
    return rows.filter((r) => {
      if (categoryFilter !== 'all' && r.category !== categoryFilter) return false
      if (statusFilter !== 'all' && normStatus(r) !== statusFilter) return false
      if (dayFilter) {
        if (fmtSubmitted(r.created_at).ymd !== dayFilter) return false
      }
      if (!q) return true
      return (
        String(r.resident_name ?? '').toLowerCase().includes(q) ||
        String(r.user_name ?? '').toLowerCase().includes(q) ||
        String(r.user_email ?? '').toLowerCase().includes(q) ||
        String(r.complaint_text ?? '').toLowerCase().includes(q) ||
        String(r.reference ?? '').toLowerCase().includes(q) || String(r.subject ?? '').toLowerCase().includes(q) ||
        String(r.category ?? '').toLowerCase().includes(q)
      )
    })
  }, [rows, search, categoryFilter, statusFilter, dayFilter])

  const totalPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE))
  const safePage = Math.min(page, totalPages)
  const pageRows = filtered.slice((safePage - 1) * PAGE_SIZE, safePage * PAGE_SIZE)
  const rangeStart = filtered.length === 0 ? 0 : (safePage - 1) * PAGE_SIZE + 1
  const rangeEnd = Math.min(safePage * PAGE_SIZE, filtered.length)

  const display = (v) => (loading ? '…' : v)

  const transitionItems = (r) => {
    return complaintTransitions(r).map(([target,label])=>({label,run:()=>{openComplaint(r);setHandling({target,reason:'',resolution:'',closure_reason:r.status==='resolved'?'resolved':''});setMenuId(null)}}))
  }

  return (
    <div className="space-y-4">
      {/* Breadcrumb */}
      <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-[13px]">
        <Link to="/dashboard" className="font-medium text-slate-500 hover:text-navy-800 hover:underline">
          Home
        </Link>
        <span aria-hidden className="text-slate-400">›</span>
        <span className="text-slate-500">Complaints</span>
      </nav>

      {/* Header */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex min-w-0 items-center gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900" aria-hidden>
            <FiClipboard className="h-6 w-6" />
          </span>
          <div className="min-w-0">
            <h2 className="text-xl font-bold tracking-tight text-navy-900 sm:text-2xl">Complaints</h2>
            <p className="mt-0.5 text-[13px] text-slate-500">Automatically received → under review → in progress → resolved → closed. Receipt does not validate allegations.</p>
          </div>
        </div>
        <p className="border-l-2 border-gold-500 pl-4 text-right text-[15px] font-semibold italic leading-snug text-navy-800">
          “Tuloy sa
          <br />
          Mas Maunlad na Bukas.”
        </p>
      </div>

      {error&&!selected ? <Alert tone="error">{error}</Alert> : null}

      {/* KPI cards */}
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700" aria-hidden>
            <FiClipboard className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Total Complaints</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{display(counts.total)}</p>
            <p className="text-xs text-slate-500">All complaints</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-600" aria-hidden>
            <FiClock className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Received</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{display(counts.received)}</p>
            <p className="text-xs text-slate-500">For initial review</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700" aria-hidden>
            <FiRefreshCw className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">In Progress</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{display(counts.in_progress)}</p>
            <p className="text-xs text-slate-500">Being handled</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-green-100 text-green-700" aria-hidden>
            <FiCheckCircle className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Resolved</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{display(counts.resolved)}</p>
            <p className="text-xs text-slate-500">Completed</p>
          </div>
        </div>
      </div>

      {/* Table card */}
      <p className="text-sm text-slate-600">Under review: {display(counts.under_review)} · Closed: {display(counts.closed)} · Legacy pending: {display(counts.pending)}</p>
      <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
        {/* Toolbar */}
        <div className="flex flex-wrap items-center gap-2">
          <span className="relative inline-flex min-w-0 flex-1 items-center sm:max-w-xs">
            <FiSearch className="pointer-events-none absolute left-2.5 h-4 w-4 text-slate-400" aria-hidden />
            <input
              type="search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search resident, complaint, or category..."
              aria-label="Search complaints"
              className="h-9 w-full rounded-lg border border-slate-300 bg-white pl-8 pr-2.5 text-[13px] text-navy-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
            />
          </span>
          <span className="relative inline-flex items-center">
            <select
              value={categoryFilter}
              onChange={(e) => setCategoryFilter(e.target.value)}
              aria-label="Filter by category"
              className="h-9 appearance-none rounded-lg border border-slate-300 bg-white pl-3 pr-8 text-[13px] font-medium text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
            >
              <option value="all">All Categories</option>
              {categories.map((c) => (
                <option key={c} value={c}>{c}</option>
              ))}
            </select>
            <FiChevronDown className="pointer-events-none absolute right-2 h-4 w-4 text-navy-900" aria-hidden />
          </span>
          <span className="relative inline-flex items-center">
            <select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              aria-label="Filter by status"
              className="h-9 appearance-none rounded-lg border border-slate-300 bg-white pl-3 pr-8 text-[13px] font-medium text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
            >
              {STATUS_OPTIONS.map((o) => (
                <option key={o.value} value={o.value}>{o.label}</option>
              ))}
            </select>
            <FiChevronDown className="pointer-events-none absolute right-2 h-4 w-4 text-navy-900" aria-hidden />
          </span>
          <span className="relative inline-flex items-center">
            <FiCalendar className="pointer-events-none absolute left-2.5 h-4 w-4 text-slate-400" aria-hidden />
            <input
              type="date"
              value={dayFilter}
              onChange={(e) => setDayFilter(e.target.value)}
              aria-label="Filter by submitted date"
              className="h-9 rounded-lg border border-slate-300 bg-white pl-8 pr-2.5 text-[13px] text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
            />
          </span>
        </div>

        {/* Table */}
        <div className="mt-3 overflow-x-auto">
          <table className="min-w-full text-left text-[13px]">
            <thead>
              <tr className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">#</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Resident</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Category</th>
                <th scope="col" className="bg-slate-50 px-3 py-2.5">Complaint Details</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Image</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Status</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Date Submitted</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <tr>
                  <td colSpan={8} className="px-3 py-8 text-center text-slate-500">Loading complaints…</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-3 py-8 text-center text-slate-500">
                    {rows.length === 0 ? 'No complaints.' : 'No complaints match your filters.'}
                  </td>
                </tr>
              ) : (
                pageRows.map((r) => {
                  const menuOpen = menuId === r.id
                  const submitted = fmtSubmitted(r.created_at)
                  return (
                    <tr key={r.id} className="transition-colors hover:bg-slate-50">
                      <td className="whitespace-nowrap px-3 py-2.5 text-slate-500">{r.reference??`C-${String(r.id).padStart(8,'0')}`}</td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <span className="inline-flex items-center gap-2.5">
                          <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-navy-800" aria-hidden>
                            {initials(r.resident_name ?? r.user_name)}
                          </span>
                          <span>
                            <span className="block font-medium text-navy-900">{r.resident_name ?? r.user_name ?? 'Unknown Resident'}</span>
                            <span className="block max-w-44 truncate text-xs text-slate-500">{r.user_email ?? ''}</span>
                          </span>
                        </span>
                      </td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <span className={`inline-flex items-center whitespace-nowrap rounded-md px-2 py-1 text-xs font-semibold ${catTone(r.category)}`}>
                          {r.category ?? '—'}
                        </span>
                      </td>
                      <td className="min-w-56 max-w-xs px-3 py-2.5 text-slate-600">
                        <span className="line-clamp-2">{r.complaint_text ?? ''}</span>
                      </td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <ComplaintThumb error={imageErrors[r.id]} complaint={r} url={imageBlobUrls[r.id]} onLoad={loadImage} onOpen={openComplaint} />
                      </td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <StatusBadge status={r.status} />
                      </td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <p className="text-slate-600">{submitted.date}</p>
                        <p className="text-xs text-slate-400">{submitted.time}</p>
                      </td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <div className="flex items-center justify-end gap-1.5">
                          <button
                            type="button"
                            onClick={() => openComplaint(r)}
                            aria-label={`View complaint ${r.id}`}
                            className="rounded-lg border border-slate-200 p-1.5 text-slate-500 hover:bg-slate-50 hover:text-navy-800"
                          >
                            <FiEye className="h-4 w-4" />
                          </button>
                          <button
                            type="button"
                            onClick={() => openComplaint(r)}
                            aria-label={`Respond to complaint ${r.id}`}
                            className="rounded-lg border border-slate-200 p-1.5 text-slate-500 hover:bg-slate-50 hover:text-navy-800"
                          >
                            <FiEdit2 className="h-4 w-4" />
                          </button>
                          <span className="relative">
                            <button
                              type="button"
                              aria-label={`More actions for complaint ${r.id}`}
                              aria-expanded={menuOpen}
                              onClick={() => setMenuId(menuOpen ? null : r.id)}
                              className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-navy-800"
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
                                <span className="absolute right-0 z-20 w-44 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
                                  <button
                                    type="button"
                                    onClick={() => {
                                      setMenuId(null)
                                      openComplaint(r)
                                    }}
                                    className="block w-full px-3 py-2 text-left text-xs font-medium text-navy-900 hover:bg-slate-50"
                                  >
                                    View details
                                  </button>
                                  {transitionItems(r).map((item) => (
                                    <button
                                      key={item.label}
                                      type="button"
                                      disabled={busyId === r.id}
                                      onClick={() => item.run()}
                                      className={`block w-full px-3 py-2 text-left text-xs font-medium hover:bg-slate-50 disabled:opacity-50 ${
                                        item.danger ? 'text-red-600' : 'text-navy-900'
                                      }`}
                                    >
                                      {item.label}
                                    </button>
                                  ))}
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

        {/* Pagination */}
        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2.5">
          <p className="text-xs text-slate-500">
            Showing {rangeStart} to {rangeEnd} of {filtered.length} complaints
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
      </div>

      {/* Detail modal — full text, photo, response editor and valid status actions */}
      <Modal
        open={selected != null}
        title={`Complaint ${selected?.reference ?? `C-${String(selected?.id ?? '').padStart(8, '0')}`}`}
        subtitle={selected ? `${selected.category ?? 'Complaint'} · ${fmtSubmitted(selected.created_at).date}` : undefined}
        onClose={() => setSelected(null)}
        wide
        footer={
          <>
            {selected?complaintTransitions(selected).map(([target,label])=><button key={target} type="button" disabled={busyId!==null||savingId!==null} onClick={()=>setHandling(v=>({...v,target,closure_reason:selected.status==='resolved'?'resolved':''}))} className="rounded-lg border p-2 text-sm">{label}</button>):null}
            {selected&&handling.target?<button type="button" disabled={busyId!==null||savingId!==null||!handling.reason.trim()} onClick={()=>updateStatus(selected.id,handling.target)} className="rounded-lg bg-navy-800 p-2 text-white">Save handling update</button>:null}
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
          <div className="space-y-4 text-sm">
            <div className="flex flex-wrap items-center gap-3">
              <span className="flex h-10 w-10 items-center justify-center rounded-full bg-blue-100 text-sm font-bold text-navy-800" aria-hidden>
                {initials(selected.resident_name ?? selected.user_name)}
              </span>
              <div>
                <p className="font-semibold text-navy-900">{selected.resident_name ?? selected.user_name ?? 'Unknown Resident'}</p>
                <p className="text-xs text-slate-500">{selected.user_email ?? ''}</p>
              </div>
              <span className="ml-auto"><StatusBadge status={selected.status} /></span>
            </div>
            <div>
              <p className="text-xs font-medium text-slate-500">Complaint</p>
              {selected.subject?<p className="font-semibold">{selected.subject}</p>:null}
              <p className="mt-1 whitespace-pre-wrap leading-relaxed text-navy-900">{selected.complaint_text ?? ''}</p>
            </div>
            {handling.target?<section className="space-y-2 rounded border p-3"><p>Proposed handling status: {handling.target.replaceAll('_',' ')}</p><label className="block">Handling reason<textarea aria-label="Handling reason" maxLength={2000} value={handling.reason} onChange={e=>setHandling(v=>({...v,reason:e.target.value}))} className="oc-input"/></label>
              {handling.target==='resolved'?<label className="block">Actual resolution<textarea aria-label="Actual resolution" maxLength={10000} value={handling.resolution} onChange={e=>setHandling(v=>({...v,resolution:e.target.value}))} className="oc-input"/></label>:null}
              {handling.target==='closed'?<label className="block">Closure reason<select aria-label="Closure reason" value={handling.closure_reason} disabled={selected.status==='resolved'} onChange={e=>setHandling(v=>({...v,closure_reason:e.target.value}))}><option value="">Select a reason</option>{(selected.status==='resolved'?['resolved']:['spam','invalid_submission','abuse','duplicate','outside_jurisdiction']).map(r=><option value={r} key={r}>{r.replaceAll('_',' ')}</option>)}</select></label>:null}
            </section>:null}
            {selected.resolution?<section><h3 className="font-semibold">Recorded resolution</h3><p className="whitespace-pre-wrap">{selected.resolution}</p></section>:null}
            {selected.closure_reason?<p>Closure: {selected.closure_reason.replaceAll('_',' ')}</p>:null}
            <section><h3 className="font-semibold">Recorded handling history</h3>{(selected.history??[]).map(e=><div key={e.event_id} className="my-2 rounded border p-2"><p>{e.recorded_at} · {e.staff_name??'Resident submission'} · {(e.status??e.event).replaceAll('_',' ')}</p>{e.reason?<p>{e.reason}</p>:null}{e.response?<p className="whitespace-pre-wrap">{e.response}</p>:null}{e.resolution?<p className="whitespace-pre-wrap">{e.resolution}</p>:null}</div>)}{selected.history_truncated?<p>Showing the latest 50 recorded events; older audit evidence is retained.</p>:null}</section>
            {selected.image ? (
              <div>
                <p className="text-xs font-medium text-slate-500">Photo evidence</p>
                {imageBlobUrls[selected.id] ? (
                  <img src={imageBlobUrls[selected.id]} alt="" className="mt-1 max-h-72 w-auto rounded-lg object-contain ring-1 ring-slate-200" />
                ) : (
                  <span className="mt-1 inline-block h-24 w-36 animate-pulse rounded-lg bg-slate-100" aria-label="Loading photo" />
                )}
              </div>
            ) : null}
            <div>
              <label htmlFor="complaint-response" className="text-xs font-medium text-slate-500">
                Official response to resident
              </label>
              <textarea
                id="complaint-response"
                maxLength={10000}
                className="oc-input mt-1 min-h-20"
                placeholder="Official reply to resident…"
                value={draft[selected.id] ?? ''}
                disabled={savingId !== null || busyId !== null}
                onChange={(e) => setDraft((prev) => ({ ...prev, [selected.id]: e.target.value }))}
              />
              <button
                type="button"
                disabled={savingId === selected.id}
                onClick={() => saveResponse(selected.id)}
                className="mt-2 rounded-lg bg-navy-800 px-4 py-2 text-xs font-semibold text-white hover:bg-navy-700 disabled:opacity-50"
              >
                {savingId === selected.id ? 'Saving…' : 'Save response'}
              </button>
              {selected.response && draft[selected.id] === selected.response ? (
                <p className="mt-1 text-xs text-slate-400">Previously responded — editing and saving will update it.</p>
              ) : null}
            </div>
          </div>
        ) : null}
      </Modal>
    </div>
  )
}
