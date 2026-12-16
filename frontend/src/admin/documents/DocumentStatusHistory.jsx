import { useEffect, useState } from 'react'
import api from '../../api/axios.js'
import StatusBadge from '../../components/StatusBadge.jsx'

function timestamp(value) {
  const date = new Date(String(value).replace(' ', 'T'))
  return Number.isNaN(date.getTime()) ? 'Time unavailable' : new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'medium' }).format(date)
}

export default function DocumentStatusHistory({ requestId, initialStatus, onCurrentStatus }) {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [retry, setRetry] = useState(0)
  useEffect(() => {
    let current = true
    const controller = new AbortController()
    setLoading(true)
    setData(null)
    setError('')
    async function load() {
      try {
        const response = await api.get('/admin/documents/history', { params: { request_id: requestId }, signal: controller.signal })
        if (!current) return
        const history = response.data?.data
        if (!response.data?.success || String(history?.request_id) !== String(requestId)
          || typeof history?.current_status !== 'string' || !Array.isArray(history?.history)) {
          throw new Error('Could not load status history for this request.')
        }
        setData(history)
        onCurrentStatus?.(history.current_status)
      } catch (e) {
        if (current) setError(e.response?.data?.message || e.message || 'Could not load status history.')
      } finally {
        if (current) setLoading(false)
      }
    }
    void load()
    return () => { current = false; controller.abort() }
  }, [requestId, initialStatus, retry, onCurrentStatus])

  return (
    <section aria-label="Document status history" className="mt-4 border-t border-slate-200 pt-4">
      <h4 className="text-sm font-semibold text-navy-900">Status history</h4>
      {loading ? <p role="status" className="mt-2 text-sm text-slate-600">Loading status history…</p> : null}
      {error ? <p role="alert" className="mt-2 text-sm text-red-700">{error}</p> : null}
      {data ? <>
        {data.current_status !== initialStatus ? <p className="mt-2 text-sm text-amber-900">The status changed since these request details loaded. Refresh the queue before taking action.</p> : null}
        {data.history.length === 0 ? <p className="mt-2 text-sm text-slate-600">No recorded status history is available for this request.</p> : <>
          <p className="mt-1 text-xs text-slate-500">Oldest first</p>
          <ol className="mt-3 space-y-3 border-l border-slate-200 pl-4">
            {data.history.map((event) => <li key={String(event.id)} className="flex flex-wrap items-center gap-2 text-sm">
              <StatusBadge status={event.status} />
              <time className="text-slate-600" dateTime={String(event.created_at).replace(' ', 'T')}>{timestamp(event.created_at)}</time>
            </li>)}
          </ol>
          {!data.history_matches_current_status ? <p className="mt-2 text-sm text-amber-900">Some status changes may not have been recorded. The current status is shown above.</p> : null}
        </>}
      </> : null}
      <button type="button" disabled={loading} onClick={() => setRetry((n) => n + 1)} className="mt-3 rounded border border-slate-300 px-3 py-2 text-xs font-semibold text-navy-800 disabled:opacity-50">
        {error ? 'Retry status history' : 'Refresh status history'}
      </button>
    </section>
  )
}
