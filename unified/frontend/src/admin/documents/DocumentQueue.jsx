import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import useLinkedTransaction, { linkedTransactionId } from '../residents/useLinkedTransaction.js'
import { FiChevronDown, FiChevronLeft, FiChevronRight, FiFileText, FiFilter, FiMoreVertical, FiPlus } from 'react-icons/fi'
import api from '../../api/axios.js'
import { Alert } from '../../components/Alert.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import Modal from '../../components/Modal.jsx'
import DocumentDetailModal from './DocumentDetailModal.jsx'
import DocumentPdfReview from './DocumentPdfReview.jsx'
import DocumentPriceManagement from './DocumentPriceManagement.jsx'
import WalkInDocumentModal from './WalkInDocumentModal.jsx'
import { currentQueueLoader, latestQueueRequest, queueParams, statusMutation } from './documentWorkflow.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function fmt(value) {
  if (!value) return '—'
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return '—'
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(d)
}

function normStatus(r) {
  return String(r?.status ?? '').toLowerCase().trim()
}

/** Inline approve/reject only for actionable rows; the modal still governs all transitions. */
function isActionable(r) {
  return r.document_actions_available !== false && !r.automatic_approval_required && ['pending', 'in_progress'].includes(normStatus(r))
}

const PAGE_SIZE = 8

const FILTER_OPTIONS = [
  { value: 'queue', label: 'Preparation and exceptions' },
  { value: 'pending', label: 'Pending' },
  { value: 'in_progress', label: 'In Progress' },
  { value: 'approved', label: 'Approved' },
  { value: 'rejected', label: 'Rejected' },
  { value: 'ready_for_pickup', label: 'Ready for Pickup' },
  { value: 'released', label: 'Released' },
  { value: 'all', label: 'All' },
]

const TABS = [
  { key: 'all', label: 'All', filter: 'all', dot: 'bg-gold-500', active: 'border-gold-500 bg-gold-50' },
  { key: 'pending', label: 'Pending', filter: 'pending', dot: 'bg-amber-500', active: 'border-amber-400 bg-amber-50' },
  { key: 'in_progress', label: 'In Progress', filter: 'in_progress', dot: 'bg-blue-600', active: 'border-blue-400 bg-blue-50' },
  { key: 'approved', label: 'Approved', filter: 'approved', dot: 'bg-green-600', active: 'border-green-400 bg-green-50' },
  { key: 'rejected', label: 'Rejected', filter: 'rejected', dot: 'bg-red-600', active: 'border-red-400 bg-red-50' },
]

async function decodeBlobError(err, fallback) {
  let message = errMsg(err)
  if (err.response?.data instanceof Blob && String(err.response?.headers?.['content-type'] || '').includes('application/json')) {
    try {
      const parsed = JSON.parse(await err.response.data.text())
      const missing = Array.isArray(parsed.data?.missing_fields) ? parsed.data.missing_fields.join(', ') : ''
      message = missing ? `${parsed.message || fallback} Missing: ${missing}.` : (parsed.message || message)
    } catch {
      // Keep the normal request error when the response is not JSON.
    }
  }
  return message
}

function releaseDocument(resource) {
  resource.generation += 1
  resource.controller?.abort()
  resource.controller = null
  if (resource.url) URL.revokeObjectURL(resource.url)
  resource.url = ''
}

// A mounted selection owns its requests and object URLs. Cancellation saves work;
// generation checks also protect against responses that arrive despite abort.
function useDocumentBlob(endpoint, defaultType, fallback) {
  const [state, setState] = useState({ url: '', error: '', loading: false })
  const resource = useRef({ active: false, generation: 0, controller: null, url: '' })

  useLayoutEffect(() => {
    const current = resource.current
    current.active = true
    return () => {
      current.active = false
      releaseDocument(current)
    }
  }, [])

  const clear = () => {
    releaseDocument(resource.current)
    setState({ url: '', error: '', loading: false })
  }

  const generate = async () => {
    const current = resource.current
    if (!current.active) return
    releaseDocument(current)
    const generation = current.generation
    const controller = new AbortController()
    current.controller = controller
    const isCurrent = () => current.active && current.generation === generation
    setState({ url: '', error: '', loading: true })
    try {
      const response = await api.get(endpoint, { responseType: 'blob', signal: controller.signal })
      if (!isCurrent()) return
      const contentType = String(response.headers?.['content-type'] || defaultType).split(';')[0].trim()
      const url = URL.createObjectURL(new Blob([response.data], { type: contentType || defaultType }))
      if (!isCurrent()) {
        URL.revokeObjectURL(url)
        return
      }
      current.url = url
      setState({ url, error: '', loading: false })
      return url
    } catch (err) {
      if (!isCurrent()) return
      const message = await decodeBlobError(err, fallback)
      if (isCurrent()) setState({ url: '', error: message, loading: false })
    } finally {
      if (isCurrent()) {
        current.controller = null
        setState((value) => ({ ...value, loading: false }))
      }
    }
  }

  const owns = (url) => Boolean(url) && resource.current.active && resource.current.url === url
  return { ...state, clear, generate, owns }
}

function DocumentSelection({ request, processing, actionError, onClose, onAction }) {
  const [retainedOpen, setRetainedOpen] = useState(false)
  const normalizedType = request.document_type?.toLowerCase()
  const retainedSupported = request.retained_pdf_workflow_available === true && ['certification', 'barangay certification', 'certificate of indigency', 'barangay business clearance'].includes(normalizedType)
  const type = normalizedType === 'certification' || normalizedType === 'barangay certification' ? 'certification' : normalizedType === 'certificate of indigency' ? 'indigency' : normalizedType === 'barangay business clearance' ? 'business-clearance' : 'clearance'
  const supportsClearancePreview = normalizedType === 'barangay clearance'
  const preview = useDocumentBlob(`/admin/document-request/${request.id}/clearance-preview`, 'image/svg+xml', 'Preview unavailable')
  const pdf = useDocumentBlob(`/admin/document-request/${request.id}/${type}-pdf`, 'application/pdf', 'PDF unavailable')

  const printPdf = async () => {
    const url = pdf.url || await pdf.generate()
    if (pdf.owns(url)) window.open(url, '_blank', 'noopener,noreferrer')
  }

  return (
    <>
      <DocumentDetailModal
        open
        request={request}
        processing={processing}
        actionError={actionError}
        previewLoading={preview.loading}
        previewError={preview.error}
        pdfLoading={pdf.loading}
        pdfError={pdf.error}
        onClose={onClose}
        onPreview={request.document_actions_available !== false && supportsClearancePreview ? preview.generate : undefined}
        onPdfPreview={request.document_actions_available !== false ? pdf.generate : undefined}
        onPdfPrint={request.document_actions_available !== false ? printPdf : undefined}
        onAction={onAction}
        onRetainedPdfReview={retainedSupported ? () => setRetainedOpen(true) : undefined}
      />
      {retainedOpen && <DocumentPdfReview requestId={Number(request.id)} onClose={() => setRetainedOpen(false)} />}
      <Modal open={preview.url !== ''} title="Barangay Clearance Preview" subtitle="Template preview only. PDF and printing are not enabled." onClose={preview.clear} wide>
        <div className="max-h-[68vh] overflow-auto bg-slate-100 p-2">
          <object data={preview.url} type="image/svg+xml" aria-label="Barangay Clearance preview" className="mx-auto block aspect-[1448/2046] h-auto w-full max-w-[724px] bg-white shadow-sm">
            <img src={preview.url} alt="Barangay Clearance preview" className="block h-auto w-full" />
          </object>
        </div>
      </Modal>
      <Modal open={pdf.url !== ''} title={`${request.document_type || 'Document'} PDF`} subtitle="Print-ready PDF generated from the official template." onClose={pdf.clear} wide>
        <div className="h-[76vh] overflow-hidden bg-slate-100 p-2">
          <object data={pdf.url} type="application/pdf" aria-label="Barangay Clearance PDF" className="h-full w-full bg-white">
            <a href={pdf.url} target="_blank" rel="noreferrer" className="text-sm font-semibold text-blue-700 underline">Open PDF</a>
          </object>
        </div>
        <div className="mt-3 flex justify-end">
          <button type="button" onClick={printPdf} className="rounded-lg bg-navy-800 px-3 py-2 text-sm font-semibold text-white hover:bg-navy-900">Print</button>
        </div>
      </Modal>
    </>
  )
}

export default function DocumentQueue() {
  const linkedId = linkedTransactionId(useLocation().search)
  const [pricesOpen, setPricesOpen] = useState(false)
  const [rows, setRows] = useState([])
  const [counts, setCounts] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [filter, setFilter] = useState(() => linkedId === null ? 'queue' : 'all')
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [pagination, setPagination] = useState({ page: 1, total: 0, total_pages: 1 })
  const [latestLoad] = useState(latestQueueRequest)
  const [currentLoader] = useState(currentQueueLoader)
  const actionLock = useRef(false)
  const [menuId, setMenuId] = useState(null)
  const [selection, setSelection] = useState(null)
  const selected = selection?.request
  const selectionRef = useRef(null)
  const selectionCounter = useRef(0)
  const mounted = useRef(false)
  const [processing, setProcessing] = useState(false)
  const [walkInOpen, setWalkInOpen] = useState(false)
  const [policyRestricted, setPolicyRestricted] = useState(false)

  useLayoutEffect(() => {
    mounted.current = true
    return () => {
      mounted.current = false
      selectionRef.current = null
    }
  }, [])

  const selectRequest = (request) => {
    const next = request ? { request, key: ++selectionCounter.current } : null
    selectionRef.current = next
    setSelection(next)
    setError('')
  }
  useLinkedTransaction(rows, loading, selectRequest, setError)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    setMenuId(null)
    try {
      const params = queueParams(filter, page, search)
      if (linkedId !== null) params.request_id = linkedId
      const response = await latestLoad(() => api.get('/admin/documents/queue', { params }))
      if (!response) return
      const { data } = response
      if (!data?.success) throw new Error(data?.message || 'Could not load queue.')
      setRows(Array.isArray(data.data?.requests) ? data.data.requests : [])
      setPolicyRestricted(data.data?.document_policy_configured === false)
      setCounts(data.data.counts)
      setPagination(data.data.pagination)
      setLoading(false)
    } catch (err) {
      setError(errMsg(err))
      setRows([])
      setCounts(null)
      setPagination({ page: 1, total: 0, total_pages: 1 })
      setLoading(false)
    }
  }, [filter, page, search, latestLoad, linkedId])

  useEffect(() => {
    currentLoader.update(load)
    void load()
  }, [load, currentLoader])

  const changeFilter = (value) => {
    setFilter(value)
    setPage(1)
    setMenuId(null)
  }

  const runAction = async (id, mode, status = '', adminNotes = '') => {
    if (actionLock.current) return
    if ((selected?.id === id ? selected : rows.find(row => row.id === id))?.document_actions_available === false) {
      setError('Document decisions require an approved policy. Existing requests remain available for review.')
      return
    }
    if (status === 'released' && !window.confirm('Mark this document as Released? This is the final lifecycle action.')) return
    const owner = selectionRef.current?.request.id === id ? selectionRef.current : null
    const isCurrent = () => mounted.current && selectionRef.current === owner
    actionLock.current = true
    setProcessing(true)
    setError('')
    try {
      const request = selected?.id === id ? selected : rows.find((row) => row.id === id)
      const body = statusMutation(request, mode, status, adminNotes)
      const action = mode === 'approve' || mode === 'reject' ? mode : 'update-status'
      const { data } = await api.post(`/admin/documents/${id}/${action}`, body)
      if (!data?.success) throw new Error(data?.message || 'Could not update request.')
      if (!mounted.current) return
      if (owner && isCurrent()) selectRequest(null)
      setMenuId(null)
      await currentLoader.reload()
    } catch (err) {
      if (!mounted.current) return
      const message = errMsg(err)
      const showError = isCurrent()
      if (err.response?.status === 409) {
        if (owner && isCurrent()) selectRequest(null)
        await currentLoader.reload()
      }
      if (showError && mounted.current && (!selectionRef.current || selectionRef.current === owner)) setError(message)
    } finally {
      actionLock.current = false
      if (mounted.current) setProcessing(false)
    }
  }

  const totalPages = pagination.total_pages
  const safePage = pagination.page
  const total = pagination.total
  const pageRows = loading ? [] : rows
  const rangeStart = total === 0 ? 0 : (safePage - 1) * PAGE_SIZE + 1
  const rangeEnd = Math.min(safePage * PAGE_SIZE, total)
  const pendingInView = counts?.pending ?? 0
  const activeTab = TABS.find((t) => t.filter === filter)?.key ?? null

  return (
    <div className="space-y-3">
      {/* Breadcrumb */}
      <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-[13px]">
        <Link to="/dashboard" className="font-semibold text-navy-900 hover:underline">
          Home
        </Link>
        <span aria-hidden className="text-slate-400">/</span>
        <span className="text-slate-500">Documents</span>
      </nav>

      {/* Header */}
      <div className="flex flex-wrap items-stretch justify-between gap-3">
        <div className="flex min-w-0 items-center gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900" aria-hidden>
            <FiFileText className="h-6 w-6" />
          </span>
          <div className="min-w-0">
            <h2 className="text-xl font-bold tracking-tight text-navy-900 sm:text-2xl">Document Request Queue</h2>
            <p className="mt-0.5 text-[13px] text-slate-500">Admin workflow board for resident document processing.</p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <button className="oc-btn-secondary" type="button" onClick={() => setPricesOpen(open => !open)} aria-expanded={pricesOpen}>Manage document prices</button>
          <button
            type="button"
            onClick={() => setWalkInOpen(true)}
            disabled={policyRestricted}
            className="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-3 py-2.5 text-sm font-semibold text-white shadow-soft hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50"
          >
            <FiPlus className="h-4 w-4" aria-hidden />
            New Walk-in Request
          </button>
          <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-2.5 shadow-soft">
          <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-gold-100 text-gold-600" aria-hidden>
            <FiFileText className="h-5 w-5" />
          </span>
          <div>
            <p className="text-xs text-slate-500">Total Requests</p>
            <p className="text-lg font-bold leading-tight text-navy-900">
              {loading ? '…' : counts?.all ?? 0}
              <span className="ml-2 align-middle text-xs font-normal text-slate-500">
                {pendingInView} pending review
              </span>
            </p>
          </div>
          </div>
        </div>
      </div>

      {pricesOpen && <DocumentPriceManagement />}
      {policyRestricted && <p role="status">Existing requests are available for review. New requests, decisions and generation require the approved document policy.</p>}
      <label className="block text-sm text-slate-600">
        Search requests
        <input type="search" value={search} maxLength={150}
          onChange={(event) => { setSearch(event.target.value); setPage(1) }}
          className="oc-input mt-1" placeholder="Resident, document type, or purpose" />
      </label>
      {/* Status tabs + filter */}
      <div className="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-soft">
        <div className="flex flex-1 flex-wrap items-center gap-2" role="tablist" aria-label="Filter by status">
          {TABS.map((t) => {
            const active = activeTab === t.key
            const count = counts ? counts[t.key] : null
            return (
              <button
                key={t.key}
                type="button"
                role="tab"
                aria-selected={active}
                onClick={() => changeFilter(t.filter)}
                className={`inline-flex items-center gap-2 rounded-lg border px-3 py-1.5 text-[13px] font-medium transition ${
                  active ? t.active : 'border-slate-200 bg-white hover:bg-slate-50'
                } text-navy-900`}
              >
                {t.key === 'all' ? (
                  <span className="font-semibold">All</span>
                ) : (
                  <>
                    <span className={`h-2.5 w-2.5 rounded-full ${t.dot}`} aria-hidden />
                    {t.label}
                  </>
                )}
                <span className={`rounded-full px-1.5 py-0.5 text-xs font-semibold ${active ? 'bg-gold-500 text-navy-900' : 'bg-slate-100 text-slate-500'}`}>
                  {count ?? '·'}
                </span>
              </button>
            )
          })}
        </div>
        <label className="inline-flex items-center gap-2 text-[13px] text-slate-500">
          <FiFilter className="h-4 w-4" aria-hidden />
          Filter by
          <span className="relative inline-flex items-center">
            <select
              value={filter}
              onChange={(e) => changeFilter(e.target.value)}
              aria-label="Queue filter"
              className="appearance-none rounded-lg border border-slate-300 bg-white py-1.5 pl-3 pr-8 text-[13px] font-semibold text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50"
            >
              {FILTER_OPTIONS.map((o) => (
                <option key={o.value || 'all'} value={o.value}>
                  {o.label}
                </option>
              ))}
            </select>
            <FiChevronDown className="pointer-events-none absolute right-2 h-4 w-4 text-navy-900" aria-hidden />
          </span>
        </label>
      </div>

      {error ? <Alert tone="error">{error} <button type="button" className="underline" onClick={() => void load()}>Reload requests</button></Alert> : null}

      {/* Table */}
      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft">
        <div className="overflow-x-auto">
          <table className="min-w-full text-left text-[13px]">
            <thead>
              <tr className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">#</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Resident Name</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Document Type</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Purpose</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Status</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5">Date Requested</th>
                <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {pageRows.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-3 py-8 text-center text-slate-500">
                    {loading ? 'Loading requests…' : 'No document requests.'}
                  </td>
                </tr>
              ) : (
                pageRows.map((r) => {
                  const actionable = isActionable(r)
                  const menuOpen = menuId === r.id
                  return (
                    <tr key={r.id} className="transition-colors hover:bg-slate-50">
                      <td className="whitespace-nowrap px-3 py-2.5 text-slate-500">{r.id}</td>
                      <td className="max-w-[180px] truncate px-3 py-2.5 font-medium text-navy-900">
                        {r.resident_name ?? r.user_name ?? 'Unknown Resident'}
                      </td>
                      <td className="max-w-[180px] truncate px-3 py-2.5 text-slate-600">{r.document_type ?? '—'}</td>
                      <td className="max-w-[240px] truncate px-3 py-2.5 text-slate-600" title={r.purpose}>
                        {r.purpose ?? '—'}
                      </td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <div className="flex items-center gap-1.5">
                          <StatusBadge status={r.status} />
                          <span className={`rounded-full px-2 py-0.5 text-[10px] font-medium ${r.request_source === 'walk_in' ? 'bg-slate-100 text-slate-600' : 'bg-blue-50 text-blue-700'}`}>
                            {r.request_source === 'walk_in' ? 'Walk-in' : 'Online'}
                          </span>
                        </div>
                      </td>
                      <td className="whitespace-nowrap px-3 py-2.5 text-slate-600">{fmt(r.created_at)}</td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <div className="flex items-center justify-end gap-1.5">
                          <button
                            type="button"
                            onClick={() => selectRequest(r)}
                            className="rounded-md border border-brand-600/40 px-2.5 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-50"
                          >
                            View
                          </button>
                          {actionable ? (
                            <>
                              <button
                                type="button"
                                disabled={processing}
                                onClick={() => runAction(r.id, 'approve')}
                                className="rounded-md bg-brand-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-brand-700 disabled:opacity-50"
                              >
                                Approve
                              </button>
                              <button
                                type="button"
                                disabled={processing}
                                onClick={() => runAction(r.id, 'reject')}
                                className="rounded-md bg-red-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-red-500 disabled:opacity-50"
                              >
                                Reject
                              </button>
                            </>
                          ) : null}
                          <span className="relative">
                            <button
                              type="button"
                              aria-label={`More actions for request ${r.id}`}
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
                                <span className="absolute right-0 z-20 w-44 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
                                  <button
                                    type="button"
                                    onClick={() => {
                                      setMenuId(null)
                                      selectRequest(r)
                                    }}
                                    className="block w-full px-3 py-2 text-left text-xs font-medium text-navy-900 hover:bg-slate-50"
                                  >
                                    View details
                                  </button>
                                  {actionable ? (
                                    <button
                                      type="button"
                                      disabled={processing}
                                      onClick={() => runAction(r.id, 'status', 'in_progress')}
                                      className="block w-full px-3 py-2 text-left text-xs font-medium text-navy-900 hover:bg-slate-50 disabled:opacity-50"
                                    >
                                      Mark In Progress
                                    </button>
                                  ) : null}
                                  {r.document_actions_available !== false && ['approved', 'in_progress'].includes(normStatus(r)) ? (
                                    <button
                                      type="button"
                                      disabled={processing}
                                      onClick={() => runAction(r.id, 'status', 'ready_for_pickup')}
                                      className="block w-full px-3 py-2 text-left text-xs font-medium text-navy-900 hover:bg-slate-50 disabled:opacity-50"
                                    >
                                      Mark Ready for Pickup
                                    </button>
                                  ) : null}
                                  {r.document_actions_available !== false && normStatus(r) === 'ready_for_pickup' ? (
                                    <button
                                      type="button"
                                      disabled={processing}
                                      onClick={() => runAction(r.id, 'status', 'released')}
                                      className="block w-full px-3 py-2 text-left text-xs font-medium text-navy-900 hover:bg-slate-50 disabled:opacity-50"
                                    >
                                      Mark Released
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

        {/* Pagination — client-side over the loaded queue page */}
        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-4 py-2.5">
          <p className="text-xs text-slate-500">
            Showing {rangeStart} to {rangeEnd} of {total} requests
          </p>
          <div className="flex items-center gap-1">
            <button
              type="button"
              aria-label="Previous page"
              disabled={loading || safePage <= 1}
              onClick={() => setPage(Math.max(1, safePage - 1))}
              className="rounded-lg border border-slate-200 p-1.5 text-slate-500 hover:bg-slate-50 disabled:opacity-40"
            >
              <FiChevronLeft className="h-4 w-4" />
            </button>
            {Array.from({ length: Math.min(7, totalPages) }, (_, i) => Math.max(1, Math.min(safePage - 3, totalPages - 6)) + i).map((n) => (
              <button
                key={n}
                type="button"
                aria-label={`Page ${n}`}
                disabled={loading}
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
              disabled={loading || safePage >= totalPages}
              onClick={() => setPage(Math.min(totalPages, safePage + 1))}
              className="rounded-lg border border-slate-200 p-1.5 text-slate-500 hover:bg-slate-50 disabled:opacity-40"
            >
              <FiChevronRight className="h-4 w-4" />
            </button>
          </div>
        </div>
      </div>

      {selection ? <DocumentSelection
        key={selection.key}
        request={selected}
        processing={processing}
        actionError={error}
        onClose={() => selectRequest(null)}
        onAction={async (mode, status, adminNotes) => {
          if (!selected?.id) return
          await runAction(selected.id, mode, status, adminNotes)
        }}
      /> : null}
      <WalkInDocumentModal
        open={walkInOpen}
        onClose={() => setWalkInOpen(false)}
        onCreated={async () => {
          await currentLoader.reload()
        }}
      />
    </div>
  )
}
