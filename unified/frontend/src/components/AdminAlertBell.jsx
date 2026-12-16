import { useCallback, useEffect, useId, useRef, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { FiBell, FiCalendar, FiFileText, FiMessageSquare, FiShield, FiX } from 'react-icons/fi'
import api from '../api/axios.js'

const kinds = {
  appointment: { destination: '/appointments', icon: FiCalendar },
  document: { destination: '/documents', icon: FiFileText },
  complaint: { destination: '/complaints', icon: FiMessageSquare },
  verification: { destination: '/verification-queue', icon: FiShield },
}
const focusStyle = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold-500 focus-visible:ring-inset'

function validated(response) {
  const data = response?.data?.data
  if (response?.data?.success !== true || !data || !Array.isArray(data.alerts) || data.alerts.length > 30 ||
      !Number.isSafeInteger(data.unread_count) || data.unread_count < 0 ||
      typeof data.snapshot !== 'string' || !/^[a-f0-9]{64}$/.test(data.snapshot)) throw new Error('Invalid alerts')
  const seen = new Set()
  for (const item of data.alerts) {
    const key = `${item.type}:${item.id}`
    if (!Object.hasOwn(kinds, item.type) || item.destination !== kinds[item.type].destination ||
        !Number.isSafeInteger(item.id) || item.id < 1 || seen.has(key) || typeof item.read !== 'boolean' ||
        typeof item.title !== 'string' || item.title.length > 100 || typeof item.message !== 'string' || item.message.length > 200 ||
        typeof item.created_at !== 'string' || item.created_at.length > 40 ||
        !(item.age_seconds === null || (Number.isSafeInteger(item.age_seconds) && item.age_seconds >= 0))) throw new Error('Invalid alert')
    seen.add(key)
  }
  return data
}

function relative(age, fetchedAt) {
  if (age === null) return 'Time unavailable'
  const seconds = age + Math.max(0, Math.floor((Date.now() - fetchedAt) / 1000))
  if (seconds < 60) return 'Just now'
  if (seconds < 3600) return `${Math.floor(seconds / 60)} min ago`
  if (seconds < 86400) return `${Math.floor(seconds / 3600)} hr ago`
  return `${Math.floor(seconds / 86400)} days ago`
}

export default function AdminAlertBell() {
  const navigate = useNavigate()
  const location = useLocation()
  const panelId = useId()
  const root = useRef(null)
  const bell = useRef(null)
  const panel = useRef(null)
  const mounted = useRef(false)
  const request = useRef(null)
  const loadingRef = useRef(false)
  const mutation = useRef(false)
  const [openedAt, setOpenedAt] = useState(null)
  const [data, setData] = useState(null)
  const [fetchedAt, setFetchedAt] = useState(0)
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const open = openedAt === location.key

  const load = useCallback(async () => {
    if (!mounted.current || loadingRef.current || mutation.current) return
    loadingRef.current = true
    const controller = new AbortController()
    request.current = controller
    setLoading(true)
    try {
      const next = validated(await api.get('/admin/alerts', { signal: controller.signal }))
      if (mounted.current && !controller.signal.aborted) {
        setData(next)
        setFetchedAt(Date.now())
        setError('')
      }
    } catch {
      if (mounted.current && !controller.signal.aborted) setError('Alerts could not be loaded. Please try again.')
    } finally {
      // An old StrictMode/unmounted request must not release a newer lock.
      if (request.current === controller) {
        loadingRef.current = false
        if (mounted.current) setLoading(false)
      }
    }
  }, [])

  useEffect(() => {
    mounted.current = true
    let timer
    let stopped = false
    const poll = async () => {
      if (!document.hidden) await load()
      if (!stopped) timer = setTimeout(poll, 45000)
    }
    void poll()
    return () => {
      stopped = true
      mounted.current = false
      clearTimeout(timer)
      request.current?.abort()
      request.current = null
      loadingRef.current = false
    }
  }, [load])

  useEffect(() => {
    if (!open) return
    panel.current?.querySelector('button')?.focus()
    const outside = event => {
      if (!root.current?.contains(event.target)) setOpenedAt(null)
    }
    const escape = event => {
      if (event.key === 'Escape') {
        setOpenedAt(null)
        bell.current?.focus()
      }
    }
    document.addEventListener('pointerdown', outside)
    document.addEventListener('keydown', escape)
    return () => {
      document.removeEventListener('pointerdown', outside)
      document.removeEventListener('keydown', escape)
    }
  }, [open])

  const acknowledge = async item => {
    if (mutation.current || loadingRef.current || !data) return
    mutation.current = true
    setBusy(true)
    setError('')
    const controller = new AbortController()
    request.current = controller
    try {
      const body = item ? { type: item.type, id: item.id } : { all: true, snapshot: data.snapshot }
      const result = await api.post('/admin/alerts/read', body, { signal: controller.signal })
      if (result?.data?.success !== true) throw new Error('Read failed')
      if (!mounted.current || controller.signal.aborted) return
      if (item) {
        setOpenedAt(null)
        // Client-side allowlist; never follow an arbitrary API-provided URL.
        navigate(kinds[item.type].destination)
      }
      mutation.current = false
      await load()
    } catch {
      if (mounted.current && !controller.signal.aborted) setError('Could not mark alerts as read. No navigation was performed; please try again.')
    } finally {
      mutation.current = false
      if (mounted.current) setBusy(false)
    }
  }

  const keyboard = event => {
    if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return
    const buttons = [...panel.current.querySelectorAll('button:not(:disabled)')]
    const index = buttons.indexOf(document.activeElement)
    if (!buttons.length) return
    event.preventDefault()
    const next = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1 :
      (index + (event.key === 'ArrowDown' ? 1 : -1) + buttons.length) % buttons.length
    buttons[next]?.focus()
  }

  const count = data && !error ? data.unread_count : null
  return (
    <div ref={root} className="relative">
      <button ref={bell} type="button" aria-label={count === null ? 'Notifications, unread count unavailable' : `Notifications, ${count} unread`}
        aria-haspopup="dialog" aria-expanded={open} aria-controls={panelId}
        onClick={() => setOpenedAt(open ? null : location.key)}
        className={`relative rounded-lg p-2 text-navy-800 hover:bg-slate-100 ${focusStyle}`}>
        <FiBell className="h-5 w-5" aria-hidden="true" />
        {count > 0 && <span aria-hidden="true" className="absolute -right-1 -top-1 max-w-20 overflow-hidden rounded-full bg-red-600 px-1.5 text-[10px] font-bold leading-5 text-white">{count.toLocaleString()}</span>}
      </button>
      <span className="sr-only" role="status">{count === null ? 'Unread alerts unavailable' : `${count} unread administrative alerts`}</span>
      {open && (
        <section ref={panel} id={panelId} role="dialog" aria-label="Administrative notifications" onKeyDown={keyboard}
          className="fixed left-3 right-3 top-16 z-50 flex max-h-[calc(100dvh-5rem)] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white text-left shadow-xl sm:absolute sm:left-auto sm:right-0 sm:top-12 sm:w-96 sm:max-w-[calc(100vw-2rem)]">
          <div className="flex shrink-0 items-start gap-2 border-b border-slate-100 p-4">
            <div className="min-w-0 flex-1">
              <h2 className="break-words font-semibold text-navy-800">Notifications</h2>
              <p className="text-xs text-slate-500">{count === null ? 'Unread count unavailable' : `${count.toLocaleString()} unread alerts`}</p>
            </div>
            <button type="button" onClick={() => { setOpenedAt(null); bell.current?.focus() }} aria-label="Close notifications" className={`rounded-lg p-1 text-slate-500 hover:bg-slate-100 ${focusStyle}`}><FiX aria-hidden="true" /></button>
          </div>
          <div className="min-h-0 overflow-y-auto overscroll-contain" aria-busy={loading || busy}>
            {error ? <div role="alert" className="p-4 text-sm text-red-700"><p>{error}</p><button type="button" disabled={loading || busy} onClick={load} className={`mt-2 rounded px-2 py-1 font-semibold underline ${focusStyle}`}>Refresh alerts</button></div> : null}
            {loading && <p role="status" className="p-4 text-sm text-slate-500">Loading alerts…</p>}
            {!loading && !error && data?.alerts.length === 0 && <div className="px-6 py-10 text-center"><FiBell className="mx-auto mb-3 h-7 w-7 text-gold-600" aria-hidden="true" /><p className="font-semibold text-navy-800">You’re all caught up</p><p className="mt-1 text-sm text-slate-500">No administrative alerts to show.</p></div>}
            {!error && data?.alerts.length > 0 && <ul className="divide-y divide-slate-100">{data.alerts.map(item => {
              const Icon = kinds[item.type].icon
              return <li key={`${item.type}:${item.id}`}><button type="button" disabled={busy || loading} onClick={() => acknowledge(item)} className={`flex w-full items-start gap-3 p-4 text-left hover:bg-slate-100 disabled:opacity-60 ${item.read ? 'bg-white' : 'bg-blue-50/60'} ${focusStyle}`}>
                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-navy-800 text-gold-400"><Icon className="h-4 w-4" aria-hidden="true" /></span>
                <span className="min-w-0 flex-1"><span className="block break-words text-sm font-semibold text-navy-800">{item.title}</span><span className="mt-1 block break-words text-xs leading-5 text-slate-600">{item.message}</span><span className="mt-1 block break-words text-[11px] text-slate-500">{relative(item.age_seconds, fetchedAt)} · {item.read ? 'Read' : 'Unread'}</span></span>
                {!item.read && <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-gold-500" aria-hidden="true" />}
              </button></li>
            })}</ul>}
          </div>
          {count > 0 && !error && <div className="shrink-0 border-t border-slate-100 p-3"><button type="button" disabled={busy || loading} onClick={() => acknowledge(null)} className={`w-full rounded-lg px-3 py-2 text-sm font-semibold text-navy-800 hover:bg-slate-100 disabled:opacity-50 ${focusStyle}`}>{busy ? 'Saving…' : 'Mark all as read'}</button></div>}
          <p className="shrink-0 border-t border-slate-100 px-4 py-2 text-[11px] text-slate-500">Recent submissions · latest 30 · email/SMS logs remain in the sidebar</p>
        </section>
      )}
    </div>
  )
}
