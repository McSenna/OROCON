import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  FiCheckCircle,
  FiChevronDown,
  FiChevronLeft,
  FiChevronRight,
  FiFileText,
  FiInfo,
  FiPlus,
  FiSearch,
  FiXCircle,
} from 'react-icons/fi'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import StatusBadge from '../components/StatusBadge.jsx'

const blank = { name: '', description: '' }
const errorMessage = (error) => error.response?.data?.message || error.message || 'Request failed.'
const isActive = (type) => Number(type?.is_active) === 1

const PAGE_SIZE = 8
const DESC_MAX = 5000

export default function DocumentTypes() {
  const [types, setTypes] = useState([])
  const [supportedServices, setSupportedServices] = useState([])
  const [form, setForm] = useState(blank)
  const [editingId, setEditingId] = useState(null)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('all')
  const [page, setPage] = useState(1)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const { data } = await api.get('/admin/document-types')
      if (!data?.success) throw new Error(data?.message || 'Could not load document types.')
      setTypes(Array.isArray(data.data?.document_types) ? data.data.document_types : [])
      setSupportedServices(Array.isArray(data.data?.supported_services) ? data.data.supported_services : [])
    } catch (error) {
      setError(errorMessage(error))
      setTypes([])
      setSupportedServices([])
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    setPage(1)
  }, [search, statusFilter, types.length])

  async function save(event) {
    event.preventDefault()
    if (!editingId && !supportedServices.includes(form.name)) return
    setSaving(true)
    setError('')
    try {
      const endpoint = editingId ? '/admin/document-type/update' : '/admin/document-type/create'
      const { data } = await api.post(endpoint, editingId ? { id: editingId, description: form.description } : form)
      if (!data?.success) throw new Error(data?.message || 'Could not save document type.')
      setForm(blank)
      setEditingId(null)
      await load()
    } catch (error) {
      setError(errorMessage(error))
    } finally {
      setSaving(false)
    }
  }

  async function toggle(type) {
    try {
      const { data } = await api.post('/admin/document-type/status', { id: type.id, is_active: !Number(type.is_active) })
      if (!data?.success) throw new Error(data?.message || 'Could not update document type.')
      await load()
    } catch (error) {
      setError(errorMessage(error))
    }
  }

  function clearForm() {
    setForm(blank)
    setEditingId(null)
  }

  const total = types.length
  const activeCount = types.filter(isActive).length
  const inactiveCount = total - activeCount
  const requestableCount = types.filter((type) => type.is_requestable === true).length

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase()
    return types.filter((t) => {
      if (statusFilter === 'active' && !isActive(t)) return false
      if (statusFilter === 'inactive' && isActive(t)) return false
      if (!q) return true
      return (
        String(t.name ?? '').toLowerCase().includes(q) ||
        String(t.description ?? '').toLowerCase().includes(q)
      )
    })
  }, [types, search, statusFilter])

  const totalPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE))
  const safePage = Math.min(page, totalPages)
  const pageRows = filtered.slice((safePage - 1) * PAGE_SIZE, safePage * PAGE_SIZE)
  const rangeStart = filtered.length === 0 ? 0 : (safePage - 1) * PAGE_SIZE + 1
  const rangeEnd = Math.min(safePage * PAGE_SIZE, filtered.length)

  return (
    <div className="space-y-4">
      {/* Breadcrumb */}
      <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-[13px]">
        <Link to="/dashboard" className="font-medium text-slate-500 hover:text-navy-800 hover:underline">
          Home
        </Link>
        <span aria-hidden className="text-slate-400">›</span>
        <span className="text-slate-500">Document Types</span>
      </nav>

      {/* Header */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex min-w-0 items-center gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900" aria-hidden>
            <FiFileText className="h-6 w-6" />
          </span>
          <div className="min-w-0">
            <h2 className="text-xl font-bold tracking-tight text-navy-900 sm:text-2xl">Document Types</h2>
            <p className="mt-0.5 text-[13px] text-slate-500">Manage supported services and historical document types.</p>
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
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700" aria-hidden>
            <FiFileText className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Total Document Types</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{loading ? '…' : total}</p>
            <p className="text-xs text-slate-500">Available in system</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-green-100 text-green-700" aria-hidden>
            <FiCheckCircle className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Requestable Services</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{loading ? '…' : requestableCount}</p>
            <p className="text-xs text-slate-500">Supported and active for new requests</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-red-100 text-red-600" aria-hidden>
            <FiXCircle className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Inactive Types</p>
            <p className="text-[26px] font-bold leading-tight text-navy-900">{loading ? '…' : inactiveCount}</p>
            <p className="text-xs text-slate-500">Hidden from residents</p>
          </div>
        </div>
      </div>

      {/* Two-column content */}
      <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-3">
        {/* Form */}
        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-soft">
          <h3 className="text-[15px] font-bold text-navy-900">{editingId ? 'Edit Document Type' : 'Add Document Type'}</h3>
          <p className="mt-0.5 text-[13px] text-slate-500">
            {editingId ? 'Edit the description. Existing document type names are fixed.' : 'Add one of the three supported services if it is missing.'}
          </p>
          <form onSubmit={save} className="mt-4 space-y-4">
            <div>
              <label htmlFor="doc-type-name" className="mb-1 block text-[13px] font-semibold text-navy-900">
                Document type name <span aria-hidden className="text-red-600">*</span>
              </label>
              {editingId ? <input
                id="doc-type-name"
                value={form.name}
                readOnly
                aria-describedby="doc-type-policy"
                disabled={saving}
                className="oc-input h-11"
              /> : <select
                id="doc-type-name"
                value={form.name}
                onChange={(event) => setForm((value) => ({ ...value, name: event.target.value }))}
                required
                aria-describedby="doc-type-policy"
                disabled={saving || loading || supportedServices.length === 0}
                className="oc-input h-11"
              >
                <option value="">Select a supported service</option>
                {supportedServices.map((name) => <option key={name} value={name}>{name}</option>)}
              </select>}
            </div>
            <div>
              <label htmlFor="doc-type-desc" className="mb-1 block text-[13px] font-semibold text-navy-900">
                Description <span className="font-normal text-slate-400">(optional)</span>
              </label>
              <textarea
                id="doc-type-desc"
                value={form.description}
                onChange={(event) => setForm((value) => ({ ...value, description: event.target.value }))}
                maxLength={DESC_MAX}
                rows={4}
                placeholder="Provide a short description..."
                disabled={saving}
                className="oc-input resize-none"
              />
              <p className="mt-1 text-right text-xs text-slate-400">
                {form.description.length}/{DESC_MAX}
              </p>
            </div>
            <div className="flex flex-wrap gap-2">
              <button
                type="submit"
                disabled={saving || (!editingId && (loading || !supportedServices.includes(form.name)))}
                className="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg border border-gold-500 bg-gold-500 px-4 py-2.5 text-sm font-bold text-navy-900 transition hover:bg-gold-400 disabled:cursor-not-allowed disabled:opacity-60"
              >
                <FiPlus className="h-4 w-4" aria-hidden />
                {saving ? 'Saving...' : editingId ? 'Save changes' : 'Add Document Type'}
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
            <p id="doc-type-policy" className="text-xs leading-relaxed text-blue-900">
              New requests support Barangay Business Clearance, Barangay Certification, and Certificate of Indigency only.
              {' '}Deactivating a supported service hides it from new requests; reactivating it restores availability.
              {' '}Other types remain historical only, even when active. Existing requests remain unchanged.
            </p>
          </div>
        </section>

        {/* Table */}
        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-soft lg:col-span-2">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h3 className="text-[15px] font-bold text-navy-900">All Document Types</h3>
              <p className="mt-0.5 text-[13px] text-slate-500">Manage and organize document types.</p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <span className="relative inline-flex items-center">
                <FiSearch className="pointer-events-none absolute left-2.5 h-4 w-4 text-slate-400" aria-hidden />
                <input
                  type="search"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Search document types..."
                  aria-label="Search document types"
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
                  <option value="all">All status</option>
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
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Document Type</th>
                  <th scope="col" className="bg-slate-50 px-3 py-2.5">Description</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Status</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td colSpan={5} className="px-3 py-8 text-center text-slate-500">Loading document types…</td>
                  </tr>
                ) : pageRows.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-3 py-8 text-center text-slate-500">
                      {types.length === 0 ? 'No document types yet.' : 'No document types match your search.'}
                    </td>
                  </tr>
                ) : (
                  pageRows.map((type, i) => {
                    const active = isActive(type)
                    return (
                      <tr key={type.id} className="transition-colors hover:bg-slate-50">
                        <td className="whitespace-nowrap px-3 py-2.5 text-slate-500">{(safePage - 1) * PAGE_SIZE + i + 1}</td>
                        <td className="px-3 py-2.5 font-medium text-navy-900">
                          {type.name}
                          <p className="mt-1 text-xs font-normal text-slate-500">
                            {type.is_supported !== true ? 'Historical type only' : type.is_requestable === true ? 'Available for new requests' : 'Hidden from new requests'}
                          </p>
                        </td>
                        <td className="max-w-[280px] px-3 py-2.5 text-slate-600">
                          <span className="line-clamp-2">{type.description || '—'}</span>
                        </td>
                        <td className="whitespace-nowrap px-3 py-2.5">
                          <StatusBadge status={active ? 'active' : 'inactive'} />
                        </td>
                        <td className="whitespace-nowrap px-3 py-2.5">
                          <div className="flex items-center justify-end gap-1.5">
                            <button
                              type="button"
                              onClick={() => { setEditingId(type.id); setForm({ name: type.name, description: type.description || '' }) }}
                              className="rounded-md border border-brand-600/40 px-2.5 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-50"
                            >
                              Edit
                            </button>
                            <button
                              type="button"
                              onClick={() => void toggle(type)}
                              className={`rounded-md border px-2.5 py-1 text-xs font-semibold ${
                                active
                                  ? 'border-red-500/50 text-red-600 hover:bg-red-50'
                                  : 'border-green-600/50 text-green-700 hover:bg-green-50'
                              }`}
                            >
                              {active ? 'Deactivate' : 'Activate'}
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
              Showing {rangeStart} to {rangeEnd} of {filtered.length} document types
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
