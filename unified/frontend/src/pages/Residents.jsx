/**
 * Barangay Resident Masterlist — admin CRUD over residents.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  FiCheckCircle,
  FiChevronDown,
  FiChevronLeft,
  FiChevronRight,
  FiClock,
  FiDownload,
  FiEye,
  FiEdit2,
  FiPlus,
  FiSearch,
  FiUserCheck,
  FiUsers,
  FiXCircle,
} from 'react-icons/fi'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import Modal from '../components/Modal.jsx'
import StatusBadge from '../components/StatusBadge.jsx'
import ResidentFormModal from '../admin/residents/ResidentFormModal.jsx'
import ResidentRecords from '../admin/residents/ResidentRecords.jsx'
import { buildResidentUpdate } from '../admin/residents/residentUpdatePayload.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function normStatus(r) {
  return String(r?.masterlist_status ?? 'active').toLowerCase().trim()
}

function initials(name) {
  const parts = String(name ?? '').trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0) return '?'
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
}

const PAGE_SIZE = 8

const STATUS_OPTIONS = [
  { value: 'all', label: 'All Status' },
  { value: 'active', label: 'Active' },
  { value: 'inactive', label: 'Inactive' },
  { value: 'moved_out', label: 'Moved out' },
  { value: 'deceased', label: 'Deceased' },
]

const ACCOUNT_OPTIONS = [
  { value: 'all', label: 'All Accounts' },
  { value: 'linked', label: 'Linked Account' },
  { value: 'unlinked', label: 'No Account' },
  { value: 'demo', label: 'Demo Accounts' },
  { value: 'real', label: 'Normal Linked Accounts' },
]

const SORT_OPTIONS = [
  { value: 'name-asc', label: 'Name A–Z' },
  { value: 'name-desc', label: 'Name Z–A' },
]

export default function Residents() {
  const [rows, setRows] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('all')
  const [purokFilter, setPurokFilter] = useState('')
  const [accountFilter, setAccountFilter] = useState('all')
  const [sort, setSort] = useState('name-asc')
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState(null)
  const [editor, setEditor] = useState(null)
  const [editorKey, setEditorKey] = useState(0)
  const editorRequest = useRef(0)
  const [formLoading, setFormLoading] = useState(false)
  const [formError, setFormError] = useState('')
  const [formFieldErrors, setFormFieldErrors] = useState({})
  const [duplicateCandidate, setDuplicateCandidate] = useState(null)
  const [exporting, setExporting] = useState(false)
  const [exportError, setExportError] = useState('')

  useEffect(() => () => { editorRequest.current += 1 }, [])

  const downloadMasterlist = useCallback(async () => {
    if (exporting) return
    setExporting(true)
    setExportError('')
    try {
      const res = await api.get('/admin/masterlist/export', { responseType: 'blob', params: { q: search, status: statusFilter, purok: purokFilter } })
      const disposition = String(res.headers?.['content-disposition'] || '')
      const match = /filename="([^"]+)"/.exec(disposition)
      const filename = match ? match[1] : 'oroconnect-masterlist.xlsx'
      const url = window.URL.createObjectURL(new Blob([res.data], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      }))
      const link = document.createElement('a')
      link.href = url
      link.download = filename
      document.body.appendChild(link)
      link.click()
      link.remove()
      window.URL.revokeObjectURL(url)
    } catch (err) {
      setExportError(errMsg(err))
    } finally {
      setExporting(false)
    }
  }, [exporting, search, statusFilter, purokFilter])

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get('/residents')
      if (!data?.success) {
        setError(data?.message || 'Could not load residents.')
        setRows([])
        return
      }
      setPage(1)
      setRows(Array.isArray(data.data?.residents) ? data.data.residents : [])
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
  }, [search, statusFilter, purokFilter, accountFilter, sort])

  const counts = useMemo(() => {
    const c = { total: rows.length, active: 0, inactive: 0, moved_out: 0, deceased: 0 }
    for (const r of rows) {
      const s = normStatus(r)
      if (s in c) c[s] += 1
    }
    return c
  }, [rows])

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase()
    const list = rows.filter((r) => {
      if (statusFilter !== 'all' && normStatus(r) !== statusFilter) return false
      if (purokFilter && String(r.purok ?? '') !== purokFilter) return false
      if (accountFilter === 'linked' && r.user_id == null) return false
      if (accountFilter === 'unlinked' && r.user_id != null) return false
      if (accountFilter === 'demo' && !r.has_demo_association && !r.account_is_demo) return false
      if (accountFilter === 'real' && (r.user_id == null || r.account_is_demo)) return false
      if (!q) return true
      return (
        String(r.display_name ?? r.account_name ?? '').toLowerCase().includes(q) ||
        String(r.account_email ?? '').toLowerCase().includes(q) ||
        String(r.contact_number ?? '').toLowerCase().includes(q) ||
        String(r.address ?? '').toLowerCase().includes(q) ||
        String(r.purok ?? '').toLowerCase().includes(q)
      )
    })
    return [...list].sort((a, b) => {
      // Sort by the displayed resident name (official masterlist name for
      // unlinked records). The raw `name` field is the linked account name
      // and is NULL for unlinked residents, so sorting by it is a no-op.
      const nameOf = (r) => String(r.display_name ?? r.account_name ?? '');
      return sort === 'name-desc'
        ? nameOf(b).localeCompare(nameOf(a))
        : nameOf(a).localeCompare(nameOf(b));
    })
  }, [rows, search, statusFilter, purokFilter, accountFilter, sort])

  const totalPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE))
  const safePage = Math.min(page, totalPages)
  // Compact page window: with ~250 pages a button per page would flood the
  // DOM. Always show first/last and a ±2 window around the current page.
  const pageWindow = useMemo(() => {
    const windowed = new Set([1, totalPages, safePage - 2, safePage - 1, safePage, safePage + 1, safePage + 2])
    return [...windowed].filter((n) => n >= 1 && n <= totalPages).sort((a, b) => a - b)
  }, [safePage, totalPages])
  const pageRows = filtered.slice((safePage - 1) * PAGE_SIZE, safePage * PAGE_SIZE)
  const rangeStart = filtered.length === 0 ? 0 : (safePage - 1) * PAGE_SIZE + 1
  const rangeEnd = Math.min(safePage * PAGE_SIZE, filtered.length)

  function openCreate() {
    editorRequest.current += 1
    setFormError('')
    setFormFieldErrors({})
    setDuplicateCandidate(null)
    setEditorKey((key) => key + 1)
    setEditor({})
  }

  async function openEdit(row) {
    const request = ++editorRequest.current
    setFormError('')
    setFormFieldErrors({})
    setDuplicateCandidate(null)
    try {
      const { data } = await api.get(`/resident/${row.id}`)
      if (request !== editorRequest.current) return
      if (!data?.success) throw new Error(data?.message || 'Could not load resident.')
      setEditorKey((key) => key + 1)
      setEditor(data.data?.resident ?? row)
    } catch (err) {
      if (request === editorRequest.current) setError(errMsg(err))
    }
  }

  function closeEditor() {
    editorRequest.current += 1
    setEditor(null)
  }

  async function saveResident(form, allowDuplicate = false) {
    setFormLoading(true)
    setFormError('')
    setFormFieldErrors({})
    setDuplicateCandidate(null)
    try {
      const editing = editor?.id != null
      const body = editing ? buildResidentUpdate(editor, form) : { ...form, allow_duplicate: allowDuplicate }
      const { data } = await api.post(editing ? '/admin/resident/update' : '/admin/resident/create', body)
      if (!data?.success) throw new Error(data?.message || 'Could not save resident.')
      if (editing && selected?.id === editor.id) setSelected(data.data?.resident ?? null)
      setEditor(null)
      await load()
    } catch (err) {
      const response = err.response?.data
      setFormFieldErrors(response?.data?.errors ?? {})
      if (response?.data?.duplicate_warning) {
        setDuplicateCandidate(response.data.candidate)
      }
      setFormError(errMsg(err))
    } finally {
      setFormLoading(false)
    }
  }

  async function changeStatus(row) {
    const next = window.prompt('Enter status: active, inactive, moved_out, or deceased.', normStatus(row))
    if (!next || next === normStatus(row)) return
    const reason = window.prompt('Enter the reason for this masterlist status change.')
    if (!reason?.trim()) return
    try {
      const { data } = await api.post('/admin/resident/status', {
        id: row.id, masterlist_status: next, reason: reason.trim(), update_token: row.update_token,
      })
      if (!data?.success) throw new Error(data?.message || 'Could not update resident status.')
      await load()
      if (selected?.id === row.id) setSelected(data.data?.resident ?? null)
    } catch (err) {
      setError(errMsg(err))
    }
  }

  return (
    <div className="space-y-4">
      {/* Breadcrumb */}
      <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-[13px]">
        <Link to="/dashboard" className="font-medium text-slate-500 hover:text-navy-800 hover:underline">
          Home
        </Link>
        <span aria-hidden className="text-slate-400">›</span>
        <span className="text-slate-500">Residents</span>
      </nav>

      {/* Header */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex min-w-0 items-center gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900" aria-hidden>
            <FiUsers className="h-6 w-6" />
          </span>
          <div className="min-w-0">
            <h2 className="text-xl font-bold tracking-tight text-navy-900 sm:text-2xl">Barangay Resident Masterlist</h2>
            <p className="mt-0.5 text-[13px] text-slate-500">Manage resident records with or without an OroConnect account.</p>
          </div>
        </div>
        <button type="button" onClick={openCreate} className="inline-flex items-center gap-2 rounded-lg bg-gold-500 px-4 py-2 text-sm font-bold text-navy-900 shadow-sm hover:bg-gold-400">
          <FiPlus className="h-4 w-4" /> Add Resident
        </button>
        <button
          type="button"
          onClick={downloadMasterlist}
          disabled={exporting}
          className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-bold text-navy-900 shadow-sm hover:bg-slate-50 disabled:opacity-60"
        >
          <FiDownload className="h-4 w-4" /> {exporting ? 'Preparing…' : 'Download Updated Masterlist'}
        </button>
          {exportError ? <Alert tone="error">{exportError}</Alert> : null}
          <span className="text-xs text-slate-500">XLSX: eligible official active records only, filtered by name/contact/address, status and purok. Account-association filters apply to this screen, not the official export.</span>
        <p className="border-l-2 border-gold-500 pl-4 text-right text-[15px] font-semibold italic leading-snug text-navy-800">
          “Tuloy sa
          <br />
          Mas Maunlad na Bukas.”
        </p>
      </div>

      {error ? <Alert tone="error">{error}</Alert> : null}

      {/* KPI cards */}
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700" aria-hidden>
            <FiUsers className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Total Residents</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{loading ? '…' : counts.total}</p>
            <p className="text-xs text-slate-500">All masterlist records</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-600" aria-hidden>
            <FiClock className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Active Residents</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{loading ? '…' : counts.active}</p>
            <p className="text-xs text-slate-500">Current masterlist records</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-green-100 text-green-700" aria-hidden>
            <FiCheckCircle className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">No Account</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{loading ? '…' : rows.filter((r) => r.user_id == null).length}</p>
            <p className="text-xs text-slate-500">Records without login</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-red-100 text-red-600" aria-hidden>
            <FiXCircle className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Needs Attention</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{loading ? '…' : counts.inactive + counts.moved_out + counts.deceased}</p>
            <p className="text-xs text-slate-500">Inactive or closed records</p>
          </div>
        </div>
      </div>

      {/* Table card */}
      <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
        {/* Toolbar */}
        <div className="flex flex-wrap items-center gap-2">
          <label>Purok<select aria-label="Filter residents by purok" value={purokFilter} onChange={e => setPurokFilter(e.target.value)}><option value="">All puroks</option>{[...new Set(rows.map(r => r.purok).filter(Boolean))].sort().map(p => <option key={p}>{p}</option>)}</select></label>
          <span className="relative inline-flex min-w-0 flex-1 items-center sm:max-w-xs">
            <FiSearch className="pointer-events-none absolute left-2.5 h-4 w-4 text-slate-400" aria-hidden />
            <input
              type="search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search name, email, or contact..."
              aria-label="Search residents"
              className="h-9 w-full rounded-lg border border-slate-300 bg-white pl-8 pr-2.5 text-[13px] text-navy-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
            />
          </span>
          <span className="relative inline-flex items-center">
            <select
              value={accountFilter}
              onChange={(e) => setAccountFilter(e.target.value)}
              aria-label="Filter by account"
              className="h-9 appearance-none rounded-lg border border-slate-300 bg-white pl-3 pr-8 text-[13px] font-medium text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
            >
              {ACCOUNT_OPTIONS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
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
            <select
              value={sort}
              onChange={(e) => setSort(e.target.value)}
              aria-label="Sort residents"
              className="h-9 appearance-none rounded-lg border border-slate-300 bg-white pl-3 pr-8 text-[13px] font-medium text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
            >
              {SORT_OPTIONS.map((o) => (
                <option key={o.value} value={o.value}>{o.label}</option>
              ))}
            </select>
            <FiChevronDown className="pointer-events-none absolute right-2 h-4 w-4 text-navy-900" aria-hidden />
          </span>
        </div>

        {/* Table */}
        <div className="mt-3 overflow-x-auto">
          <table className="min-w-full text-left text-[13px]">
            <thead>
              <tr className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">#</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Resident</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Purok</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Address</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Account</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Status</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <tr>
                  <td colSpan={7} className="px-3 py-8 text-center text-slate-500">Loading residents…</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-3 py-8 text-center text-slate-500">
                    {rows.length === 0 ? 'No residents found.' : 'No residents match your search.'}
                  </td>
                </tr>
              ) : (
                pageRows.map((r, i) => (
                  <tr key={r.id} className="transition-colors hover:bg-slate-50">
                    <td className="whitespace-nowrap px-3 py-2.5 text-slate-500">{(safePage - 1) * PAGE_SIZE + i + 1}</td>
                    <td className="whitespace-nowrap px-3 py-2.5">
                      <span className="inline-flex items-center gap-2.5">
                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-navy-800" aria-hidden>
                          {initials(r.display_name ?? r.account_name)}
                        </span>
                        <span className="font-medium text-navy-900">{r.display_name ?? r.account_name ?? '—'}</span>
                      </span>
                    </td>
                    <td className="whitespace-nowrap px-3 py-2.5 text-slate-600">{r.purok ?? '—'}</td>
                    <td className="max-w-[180px] truncate px-3 py-2.5 text-slate-600">{r.address ?? '—'}</td>
                    <td className="whitespace-nowrap px-3 py-2.5">
                      <span className={`inline-flex items-center gap-1.5 text-xs font-semibold ${r.user_id != null ? 'text-green-700' : 'text-slate-500'}`}>
                        {r.user_id != null ? <FiUserCheck className="h-3.5 w-3.5" /> : null}
                        {r.account_is_demo ? 'Legacy demo ownership · Login disabled' : r.user_id != null ? 'Real account linked' : 'No Account'}
                        {r.has_demo_association && <span className="block">DEMO association · Login disabled</span>}
                      </span>
                    </td>
                    <td className="whitespace-nowrap px-3 py-2.5">
                      <StatusBadge status={r.masterlist_status ?? 'active'} />
                    </td>
                    <td className="whitespace-nowrap px-3 py-2.5 text-right">
                      <button
                        type="button"
                        onClick={() => setSelected(r)}
                        aria-label={`View resident ${r.display_name ?? r.account_name ?? r.id}`}
                        className="inline-flex rounded-lg border border-slate-200 p-1.5 text-slate-500 hover:bg-slate-50 hover:text-navy-800"
                      >
                        <FiEye className="h-4 w-4" />
                      </button>
                      <button type="button" onClick={() => openEdit(r)} aria-label="Edit resident" className="ml-1 inline-flex rounded-lg border border-slate-200 p-1.5 text-slate-500 hover:bg-slate-50 hover:text-navy-800">
                        <FiEdit2 className="h-4 w-4" />
                      </button>
                      <button type="button" onClick={() => changeStatus(r)} aria-label="Change resident status" className="ml-1 inline-flex rounded-lg border border-slate-200 p-1.5 text-slate-500 hover:bg-slate-50 hover:text-navy-800">
                        <FiUserCheck className="h-4 w-4" />
                      </button>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        {/* Pagination */}
        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2.5">
          <p className="text-xs text-slate-500">
            Showing {rangeStart} to {rangeEnd} of {filtered.length} residents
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
            {pageWindow.map((n, i) => (
              <span key={n} className="inline-flex items-center gap-1">
                {i > 0 && n - pageWindow[i - 1] > 1 ? (
                  <span aria-hidden className="px-1 text-xs text-slate-400">…</span>
                ) : null}
                <button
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
              </span>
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

      {/* Detail modal — read-only view over the already-loaded row */}
      <Modal
        open={selected != null}
        title={selected?.display_name ?? selected?.account_name ?? 'Resident details'}
        subtitle="Masterlist record and account summary."
        onClose={() => setSelected(null)}
        footer={
          <button
            type="button"
            onClick={() => setSelected(null)}
            className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-navy-800 hover:bg-slate-50"
          >
            Close
          </button>
        }
      >
        {selected ? (
          <dl className="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
            <div className="flex items-center gap-3 sm:col-span-2">
              <span className="flex h-11 w-11 items-center justify-center rounded-full bg-blue-100 text-sm font-bold text-navy-800" aria-hidden>
                {initials(selected.display_name ?? selected.account_name)}
              </span>
              <div>
                <dt className="sr-only">Name</dt>
                <dd className="font-semibold text-navy-900">{selected.display_name ?? selected.account_name ?? '—'}</dd>
                <dd className="mt-0.5"><StatusBadge status={selected.masterlist_status ?? 'active'} /></dd>
              </div>
            </div>
            <div>
              <dt className="text-xs font-medium text-slate-500">Account</dt>
              <dd className="mt-0.5 text-navy-900">{selected.account_is_demo ? 'Legacy demo ownership · Login disabled · ' : ''}{selected.user_id != null ? `Real account linked${selected.account_email ? ` · ${selected.account_email}` : ''}` : 'No Account'}{selected.has_demo_association && <div>Separate DEMO association · Real account ownership unchanged</div>}</dd>
            </div>
            <div>
              <dt className="text-xs font-medium text-slate-500">Contact</dt>
              <dd className="mt-0.5 text-navy-900">{selected.contact_number ?? '—'}</dd>
            </div>
            <div className="sm:col-span-2">
              <dt className="text-xs font-medium text-slate-500">Address</dt>
              <dd className="mt-0.5 text-navy-900">{selected.address ?? '—'}</dd>
            </div>
            <div>
              <dt className="text-xs font-medium text-slate-500">Purok</dt>
              <dd className="mt-0.5 text-navy-900">{selected.purok ?? '—'}</dd>
            </div>
            <div>
              <dt className="text-xs font-medium text-slate-500">Verification</dt>
              <dd className="mt-0.5"><StatusBadge status={selected.verification_status} /></dd>
            </div>
          </dl>
        ) : null}
        {selected && <ResidentRecords key={selected.id} residentId={selected.id} />}
      </Modal>

      <ResidentFormModal
        key={editorKey}
        open={editor != null}
        resident={editor}
        loading={formLoading}
        error={formError}
        fieldErrors={formFieldErrors}
        duplicateCandidate={duplicateCandidate}
        onClose={closeEditor}
        onSubmit={saveResident}
        onAllowDuplicate={(form) => saveResident(form, true)}
      />
    </div>
  )
}
