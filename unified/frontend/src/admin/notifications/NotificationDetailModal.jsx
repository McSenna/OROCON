/**
 * OroConnect — full notification inspection + retry timeline (admin).
 * Logic unchanged: GET /notifications/detail/{id} → root_id + timeline.
 * Light-workspace styling only.
 */
import { useCallback, useEffect, useState } from 'react'
import api from '../../api/axios.js'

function fmtWhen(iso) {
  if (!iso) return '—'
  const s = String(iso).includes('T') ? String(iso) : `${String(iso).replace(' ', 'T')}`
  const d = new Date(s)
  if (Number.isNaN(d.getTime())) return '—'
  return new Intl.DateTimeFormat('en-PH', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(d)
}

function prettyJson(obj) {
  try {
    return JSON.stringify(obj, null, 2)
  } catch {
    return String(obj)
  }
}

export default function NotificationDetailModal({ notificationId, open, onClose }) {
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [rootId, setRootId] = useState(null)
  const [timeline, setTimeline] = useState([])

  const load = useCallback(async (signal) => {
    if (!notificationId || !open) return
    setLoading(true)
    setError('')
    setRootId(null)
    setTimeline([])
    try {
      const { data } = await api.get(`/notifications/detail/${notificationId}`, { signal })
      if (signal.aborted) return
      if (!data?.success) {
        throw new Error(data?.message || 'Could not load detail.')
      }
      setRootId(data?.data?.root_id ?? null)
      setTimeline(Array.isArray(data?.data?.timeline) ? data.data.timeline : [])
    } catch (e) {
      if (signal.aborted) return
      setError(e.response?.data?.message || e.message || 'Failed to load.')
      setTimeline([])
    } finally {
      if (!signal.aborted) setLoading(false)
    }
  }, [notificationId, open])

  useEffect(() => {
    const controller = new AbortController()
    if (open) load(controller.signal)
    return () => controller.abort()
  }, [open, load])

  useEffect(() => {
    if (!open) return undefined
    const onKey = (e) => {
      if (e.key === 'Escape') onClose?.()
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [open, onClose])

  if (!open) return null

  return (
    <div
      className="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="notif-detail-title"
    >
      <button
        type="button"
        className="absolute inset-0 bg-navy-950/50"
        aria-label="Close"
        onClick={onClose}
      />
      <div className="relative z-10 flex max-h-[92vh] w-full max-w-3xl flex-col overflow-hidden rounded-t-2xl border border-slate-200 bg-white shadow-xl sm:rounded-2xl">
        <div className="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4">
          <div>
            <h2 id="notif-detail-title" className="text-lg font-bold text-navy-900">
              Notification detail
            </h2>
            <p className="text-xs text-slate-500">
              Root #{rootId ?? '—'} · Operational audit & payload inspection
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-navy-800 transition hover:bg-slate-50"
          >
            Close
          </button>
        </div>

        <div className="min-h-0 flex-1 overflow-y-auto px-5 py-4">
          {loading ? (
            <p className="text-sm text-slate-500">Loading detail…</p>
          ) : null}
          {error ? (
            <div className="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{error}</div>
          ) : null}

          {!loading && !error && timeline.length === 0 ? (
            <p className="text-sm text-slate-500">No timeline data.</p>
          ) : null}

          {!loading && timeline.length > 0 ? (
            <div className="space-y-6">
              <div>
                <p className="mb-3 text-xs font-semibold uppercase tracking-wide text-gold-600">Retry history</p>
                <ol className="relative space-y-0 border-l border-slate-200 pl-5">
                  {timeline.map((step, idx) => {
                    const ok = String(step.status).toLowerCase() === 'success'
                    const isRetry = step.retry_of_id != null && Number(step.retry_of_id) > 0
                    return (
                      <li key={step.id} className="relative pb-6 last:pb-0">
                        <span className="absolute -left-[25px] top-1.5 h-2.5 w-2.5 rounded-full bg-gold-500 ring-4 ring-gold-100" />
                        <div className="rounded-lg border border-slate-200 bg-slate-50 p-3">
                          <div className="flex flex-wrap items-center gap-2">
                            <span className="font-mono text-xs text-slate-500">#{step.id}</span>
                            <span className="rounded bg-blue-50 px-2 py-0.5 text-[10px] font-bold uppercase text-blue-700 ring-1 ring-inset ring-blue-200">
                              {step.type}
                            </span>
                            <span
                              className={
                                ok
                                  ? 'rounded-full bg-green-50 px-2 py-0.5 text-[10px] font-semibold text-green-700 ring-1 ring-inset ring-green-200'
                                  : 'rounded-full bg-red-50 px-2 py-0.5 text-[10px] font-semibold text-red-700 ring-1 ring-inset ring-red-200'
                              }
                            >
                              {step.status}
                            </span>
                            {isRetry ? (
                              <span className="rounded-full bg-violet-50 px-2 py-0.5 text-[10px] font-semibold text-violet-700 ring-1 ring-inset ring-violet-200">
                                Retried
                              </span>
                            ) : idx === 0 ? (
                              <span className="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-semibold text-blue-700 ring-1 ring-inset ring-blue-200">
                                Original
                              </span>
                            ) : null}
                          </div>
                          <p className="mt-1 break-all font-mono text-xs text-slate-600">{step.recipient}</p>
                          <p className="mt-1 text-xs text-slate-500">{fmtWhen(step.created_at)}</p>
                          <p className="mt-2 text-xs text-slate-500">
                            Attempt {step.retry_count ?? 0}/{step.max_retries ?? 0}
                            {step.retry_of_id ? ` · parent #${step.retry_of_id}` : ''}
                          </p>
                          {step.provider_response ? (
                            <p className="mt-2 max-h-20 overflow-y-auto rounded bg-white p-2 font-mono text-[10px] text-slate-600 ring-1 ring-inset ring-slate-200">
                              {String(step.provider_response).slice(0, 2000)}
                            </p>
                          ) : null}
                        </div>
                        {idx < timeline.length - 1 ? (
                          <div className="my-1 pl-1 text-center text-gold-500">↓</div>
                        ) : null}
                      </li>
                    )
                  })}
                </ol>
              </div>

              {(() => {
                const focus =
                  timeline.find((t) => Number(t.id) === Number(notificationId)) ||
                  timeline[timeline.length - 1] ||
                  timeline[0]
                if (!focus) return null
                let parsed = null
                if (focus.payload_json != null) {
                  try {
                    parsed =
                      typeof focus.payload_json === 'string'
                        ? JSON.parse(focus.payload_json)
                        : focus.payload_json
                  } catch {
                    parsed = null
                  }
                }
                return (
                  <div className="space-y-3">
                    <p className="text-xs font-semibold uppercase tracking-wide text-gold-600">Latest row summary</p>
                    <div className="grid gap-2 text-sm text-navy-900 sm:grid-cols-2">
                      <div>
                        <span className="text-xs text-slate-500">Template</span>
                        <p className="font-mono text-[13px] font-medium">{focus.template_type || '—'}</p>
                      </div>
                      <div>
                        <span className="text-xs text-slate-500">User</span>
                        <p className="text-[13px] font-medium">
                          {focus.user_name || focus.user_email || '—'}
                        </p>
                      </div>
                    </div>
                    <div>
                      <span className="text-xs text-slate-500">Message preview (stored)</span>
                      <p className="mt-1 rounded-lg bg-slate-50 p-3 text-xs leading-relaxed text-slate-600 ring-1 ring-inset ring-slate-200">{focus.message}</p>
                    </div>
                    <div>
                      <span className="text-xs text-slate-500">payload_json</span>
                      <pre className="mt-1 max-h-64 overflow-auto rounded-lg border border-slate-200 bg-navy-900 p-3 font-mono text-[11px] leading-relaxed text-green-200">
                        {parsed != null ? prettyJson(parsed) : '(no structured payload — legacy row)'}
                      </pre>
                    </div>
                  </div>
                )
              })()}
            </div>
          ) : null}
        </div>
      </div>
    </div>
  )
}
