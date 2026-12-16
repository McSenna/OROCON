import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { FiActivity, FiCalendar, FiChevronLeft, FiChevronRight, FiClock, FiEye, FiFilter, FiRefreshCw, FiSearch, FiShield, FiUsers } from 'react-icons/fi'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import Card from '../components/Card.jsx'
import Modal from '../components/Modal.jsx'
import StatCard from '../components/StatCard.jsx'

const MODULES = ['', 'authentication', 'residents', 'verification', 'documents', 'appointments', 'complaints', 'announcements', 'notifications', 'system', 'other']
const LIMITS = [10, 20, 50, 100]

function errorMessage(error) {
  return error?.response?.data?.message || error?.message || 'Could not load activity logs.'
}

function formatWhen(value) {
  const raw = String(value || '')
  const date = new Date(raw.includes('T') ? raw : `${raw.replace(' ', 'T')}+08:00`)
  if (Number.isNaN(date.getTime())) return raw || '—'
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Manila' }).format(date)
}

function label(value) {
  return String(value || 'other').replaceAll('_', ' ').replace(/\b\w/g, (part) => part.toUpperCase())
}

function ResultBadge({ value }) {
  const denied = value === 'denied'
  return <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-semibold ${denied ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'}`}>{denied ? 'Denied' : 'Recorded'}</span>
}

function Detail({ item, onClose }) {
  const metadata = Object.entries(item?.metadata || {})
  return (
    <Modal open={Boolean(item)} title="Activity details" subtitle="Only approved audit fields are shown." onClose={onClose}>
      {item ? <dl className="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
        <div><dt className="text-slate-500">Event ID</dt><dd className="font-semibold text-navy-900">#{item.id}</dd></div>
        <div><dt className="text-slate-500">Date & time</dt><dd className="font-medium text-navy-900">{formatWhen(item.created_at)}</dd></div>
        <div><dt className="text-slate-500">Administrator</dt><dd className="font-medium text-navy-900">{item.actor?.name || '—'}</dd></div>
        <div><dt className="text-slate-500">Activity</dt><dd className="font-medium text-navy-900">{label(item.action)}</dd></div>
        <div><dt className="text-slate-500">Module</dt><dd className="font-medium text-navy-900">{label(item.module)}</dd></div>
        <div><dt className="text-slate-500">Result</dt><dd><ResultBadge value={item.result} /></dd></div>
        {item.target?.id ? <div><dt className="text-slate-500">Related record</dt><dd className="font-medium text-navy-900">{label(item.target.type)} #{item.target.id}</dd></div> : null}
        <div className="sm:col-span-2"><dt className="text-slate-500">Description</dt><dd className="font-medium text-navy-900">{item.description}</dd></div>
        {metadata.length ? <div className="sm:col-span-2"><dt className="mb-1 text-slate-500">Safe event data</dt><dd className="flex flex-wrap gap-2">{metadata.map(([key, value]) => <span key={key} className="rounded bg-slate-100 px-2 py-1 text-xs text-slate-700">{label(key)}: {String(value)}</span>)}</dd></div> : null}
      </dl> : null}
    </Modal>
  )
}

export default function ActivityLogs() {
  const [rows, setRows] = useState([])
  const [summary, setSummary] = useState({ total: 0, today: 0, last_seven_days: 0 })
  const [pagination, setPagination] = useState({ page: 1, limit: 20, total: 0, pages: 1 })
  const [draft, setDraft] = useState({ search: '', actor_id: '', action: '', module: '', date_from: '', date_to: '' })
  const [applied, setApplied] = useState(draft)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [detail, setDetail] = useState(null)
  const [detailError, setDetailError] = useState('')
  const requestVersion = useRef(0)

  const paramsFor = useCallback((page, filters, limit) => {
    const params = { page, limit }
    for (const [key, value] of Object.entries(filters)) if (value !== '') params[key] = value
    return params
  }, [])

  const load = useCallback(async (page = 1, filters = {}, limit = 20) => {
    const version = ++requestVersion.current
    setLoading(true); setError('')
    try {
      const [listResponse, summaryResponse] = await Promise.all([
        api.get('/admin/activity-logs', { params: paramsFor(page, filters, limit) }),
        api.get('/admin/activity-logs/summary'),
      ])
      if (version !== requestVersion.current) return
      if (!listResponse.data?.success) throw new Error(listResponse.data?.message || 'Could not load activity logs.')
      if (!summaryResponse.data?.success) throw new Error(summaryResponse.data?.message || 'Could not load activity summary.')
      setRows(Array.isArray(listResponse.data?.data?.items) ? listResponse.data.data.items : [])
      setPagination(listResponse.data?.data?.pagination || { page, limit, total: 0, pages: 1 })
      setSummary(summaryResponse.data?.data?.summary || { total: 0, today: 0, last_seven_days: 0 })
    } catch (err) {
      if (version !== requestVersion.current) return
      setRows([]); setError(errorMessage(err))
    } finally {
      if (version === requestVersion.current) setLoading(false)
    }
  }, [paramsFor])

  useEffect(() => { load(1, {}, 20) }, [load])
  useEffect(() => () => { requestVersion.current += 1 }, [])

  const apply = (event) => { event.preventDefault(); setApplied(draft); load(1, draft, pagination.limit) }
  const clear = () => { const empty = { search: '', actor_id: '', action: '', module: '', date_from: '', date_to: '' }; setDraft(empty); setApplied(empty); load(1, empty, pagination.limit) }
  const showDetail = async (id) => {
    setDetailError('')
    try {
      const response = await api.get(`/admin/activity-logs/${id}`)
      if (!response.data?.success) throw new Error(response.data?.message || 'Could not load activity details.')
      setDetail(response.data.data?.item || null)
    } catch (err) { setDetailError(errorMessage(err)) }
  }

  const activeFilterCount = useMemo(() => Object.values(applied).filter(Boolean).length, [applied])
  const isEmpty = !loading && !error && rows.length === 0
  const page = Number(pagination.page || 1)
  const pages = Math.max(1, Number(pagination.pages || 1))

  return <div className="space-y-5">
    <div className="flex flex-wrap items-start justify-between gap-3">
      <div><h1 className="text-xl font-bold text-navy-900">Activity Logs</h1><p className="mt-1 text-sm text-slate-600">Monitor administrator actions, system activities, and important changes across OroConnect.</p></div>
      <button type="button" onClick={() => load(page, applied, pagination.limit)} disabled={loading} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-navy-800 hover:bg-slate-50 disabled:opacity-60"><FiRefreshCw className={loading ? 'animate-spin' : ''} /> Refresh</button>
    </div>

    <div className="grid gap-3 sm:grid-cols-3">
      <StatCard label="Total Activities" value={loading ? '…' : summary.total} icon={FiActivity} tone="navy" />
      <StatCard label="Activities Today" value={loading ? '…' : summary.today} icon={FiClock} tone="gold" />
      <StatCard label="Last 7 Days" value={loading ? '…' : summary.last_seven_days} icon={FiCalendar} tone="blue" />
    </div>

    <Card title="Search and filters" subtitle={activeFilterCount ? `${activeFilterCount} active filter${activeFilterCount === 1 ? '' : 's'}` : 'Searches apply to the complete activity history.'}>
      <form onSubmit={apply} className="grid gap-3 md:grid-cols-2 xl:grid-cols-6">
        <label className="xl:col-span-2"><span className="text-xs font-semibold text-slate-600">Search</span><span className="relative mt-1 block"><FiSearch className="absolute left-3 top-3 text-slate-400" /><input aria-label="Search activity logs" value={draft.search} onChange={(e) => setDraft({ ...draft, search: e.target.value })} className="oc-input w-full pl-9" placeholder="Activity, administrator, or ID" /></span></label>
        <label><span className="text-xs font-semibold text-slate-600">Module</span><select aria-label="Module" value={draft.module} onChange={(e) => setDraft({ ...draft, module: e.target.value })} className="oc-input mt-1 w-full">{MODULES.map((module) => <option key={module} value={module}>{module ? label(module) : 'All modules'}</option>)}</select></label>
        <label><span className="text-xs font-semibold text-slate-600">Action</span><input aria-label="Action" value={draft.action} onChange={(e) => setDraft({ ...draft, action: e.target.value })} className="oc-input mt-1 w-full" placeholder="e.g. document_request_created" /></label>
        <label><span className="text-xs font-semibold text-slate-600">From</span><input aria-label="Start date" type="date" value={draft.date_from} onChange={(e) => setDraft({ ...draft, date_from: e.target.value })} className="oc-input mt-1 w-full" /></label>
        <label><span className="text-xs font-semibold text-slate-600">To</span><input aria-label="End date" type="date" value={draft.date_to} onChange={(e) => setDraft({ ...draft, date_to: e.target.value })} className="oc-input mt-1 w-full" /></label>
        <label><span className="text-xs font-semibold text-slate-600">Administrator ID</span><input aria-label="Administrator ID" inputMode="numeric" value={draft.actor_id} onChange={(e) => setDraft({ ...draft, actor_id: e.target.value })} className="oc-input mt-1 w-full" placeholder="Optional" /></label>
        <div className="flex items-end gap-2"><button type="submit" className="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700"><FiFilter /> Apply</button><button type="button" onClick={clear} className="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Clear</button></div>
      </form>
    </Card>

    {error ? <Alert>{error}</Alert> : null}
    {detailError ? <Alert>{detailError}</Alert> : null}
    <Card title="Activity history" subtitle="Newest events first. Timestamps use Asia/Manila.">
      <div className="mb-3 flex items-center justify-between gap-3"><p className="text-sm text-slate-500">{loading ? 'Loading activity history…' : `${pagination.total || 0} matching event${Number(pagination.total) === 1 ? '' : 's'}`}</p><label className="text-sm text-slate-600">Rows <select aria-label="Rows per page" value={pagination.limit} onChange={(e) => { const limit = Number(e.target.value); setPagination({ ...pagination, limit }); load(1, applied, limit) }} className="ml-1 rounded border border-slate-300 px-1 py-0.5">{LIMITS.map((limit) => <option key={limit}>{limit}</option>)}</select></label></div>
      <div className="overflow-x-auto"><table className="min-w-full text-left text-sm"><thead className="border-y border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th className="px-3 py-2">Date & time</th><th className="px-3 py-2">Administrator</th><th className="px-3 py-2">Activity</th><th className="px-3 py-2">Module</th><th className="px-3 py-2">Result</th><th className="px-3 py-2"><span className="sr-only">Details</span></th></tr></thead><tbody>{rows.map((row) => <tr key={row.id} className="border-b border-slate-100 text-slate-700"><td className="whitespace-nowrap px-3 py-3">{formatWhen(row.created_at)}</td><td className="px-3 py-3 font-medium text-navy-900">{row.actor?.name || '—'}</td><td className="max-w-[280px] px-3 py-3"><p className="font-medium text-navy-900">{row.description}</p><p className="truncate text-xs text-slate-500">{row.action}</p></td><td className="px-3 py-3">{label(row.module)}</td><td className="px-3 py-3"><ResultBadge value={row.result} /></td><td className="px-3 py-3"><button type="button" aria-label={`View activity ${row.id}`} onClick={() => showDetail(row.id)} className="rounded p-1.5 text-brand-700 hover:bg-brand-50"><FiEye /></button></td></tr>)}</tbody></table></div>
      {isEmpty ? <div className="py-10 text-center"><FiShield className="mx-auto h-7 w-7 text-slate-400" /><p className="mt-2 font-medium text-navy-900">No activity logs found.</p><p className="mt-1 text-sm text-slate-500">Try clearing filters or return after an administrator action is recorded.</p></div> : null}
      <div className="mt-4 flex flex-wrap items-center justify-between gap-3"><p className="text-sm text-slate-500">Page {page} of {pages}</p><div className="flex gap-2"><button type="button" aria-label="Previous page" disabled={loading || page <= 1} onClick={() => load(page - 1, applied, pagination.limit)} className="rounded border border-slate-300 p-2 disabled:opacity-50"><FiChevronLeft /></button><button type="button" aria-label="Next page" disabled={loading || page >= pages} onClick={() => load(page + 1, applied, pagination.limit)} className="rounded border border-slate-300 p-2 disabled:opacity-50"><FiChevronRight /></button></div></div>
    </Card>
    <Detail item={detail} onClose={() => setDetail(null)} />
  </div>
}
