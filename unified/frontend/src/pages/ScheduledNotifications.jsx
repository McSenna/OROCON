/**
 * Scheduled Notifications — preserve record history and expose the separately
 * admitted email queue. Legacy record storage never activates delivery.
 *
 * Existing record-storage endpoints and payloads are preserved:
 *   GET  /notifications/scheduled   → latest 100 rows:
 *        { id, type, recipient, template_type, scheduled_for, status, created_at }
 *        status ∈ pending | sent | failed | cancelled
 *   POST /notifications/schedule    → { type, recipient, subject, message, scheduled_for }
 *        (email requires subject; scheduled_for must be in the future;
 *         `scheduled_for` is sent as `YYYY-MM-DDTHH:MM`, exactly as before)
 *   GET  /residents                 → directory used by the "Select residents"
 *        picker to fill the single-recipient input (no bulk-send backend exists).
 *
 * Honestly omitted (unsupported by the backend — see report):
 *   template library / preview, test-send, edit, delete/cancel, subject &
 *   message-preview columns (the list endpoint does not return payload_json),
 *   template-variable helper (no renderer substitutes variables).
 */
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  FiCalendar,
  FiCheck,
  FiChevronLeft,
  FiChevronRight,
  FiClock,
  FiMail,
  FiMessageSquare,
  FiMoreVertical,
  FiRefreshCw,
  FiRotateCcw,
  FiSearch,
  FiUsers,
} from 'react-icons/fi'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import Card from '../components/Card.jsx'
import EmptyState from '../components/EmptyState.jsx'
import Modal from '../components/Modal.jsx'
import StatusBadge from '../components/StatusBadge.jsx'
import ScheduledEmailDeliveryPanel from '../components/ScheduledEmailDeliveryPanel.jsx'
import { manilaDateTime, manilaScheduleEpoch, storedScheduleDate, scheduleCalendarDate } from '../utils/scheduledNotificationTime.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function pad(n) {
  return String(n).padStart(2, '0')
}

function localYmd(d) {
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

/** Initial schedule default preserved: now + 5 minutes. */
function defaultDateTime() {
  return manilaDateTime(Date.now() + 5 * 60 * 1000)
}

function fmtDay(value) {
  const d = storedScheduleDate(value)
  if (!d) return '—'
  return new Intl.DateTimeFormat('en-US', { timeZone:'UTC', month: 'short', day: 'numeric', year: 'numeric' }).format(d)
}

function fmtTime(value) {
  const d = storedScheduleDate(value)
  if (!d) return ''
  return new Intl.DateTimeFormat('en-US', { timeZone:'UTC', hour: '2-digit', minute: '2-digit' }).format(d)
}

function statusTone(status) {
  const s = String(status ?? '').toLowerCase().trim()
  if (s === 'pending') return 'blue'
  if (s === 'sent') return 'green'
  if (s === 'failed') return 'red'
  if (s === 'cancelled') return 'slate'
  return undefined
}

function channelContact(resident, channel) {
  if (channel === 'sms') return String(resident?.contact_number ?? '').trim()
  return String(resident?.email ?? '').trim()
}

/* ------------------------------- mini calendar ------------------------------ */

const WEEKDAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa']

function MiniCalendar({ value, onPick }) {
  const selected = scheduleCalendarDate(value) ?? scheduleCalendarDate(manilaDateTime().date)
  const [cursor, setCursor] = useState(() => new Date(selected.getFullYear(), selected.getMonth(), 1))
  const todayKey = manilaDateTime().date

  const cells = useMemo(() => {
    const y = cursor.getFullYear()
    const m = cursor.getMonth()
    const firstDow = new Date(y, m, 1).getDay()
    const daysInMonth = new Date(y, m + 1, 0).getDate()
    const out = []
    for (let i = 0; i < firstDow; i += 1) out.push(null)
    for (let d = 1; d <= daysInMonth; d += 1) out.push(new Date(y, m, d))
    return out
  }, [cursor])

  const title = cursor.toLocaleDateString('en-US', { month: 'long', year: 'numeric' })

  return (
    <div className="rounded-lg border border-slate-200 p-3">
      <div className="mb-2 flex items-center justify-between">
        <button
          type="button"
          aria-label="Previous month"
          onClick={() => setCursor((c) => new Date(c.getFullYear(), c.getMonth() - 1, 1))}
          className="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-navy-800"
        >
          <FiChevronLeft className="h-4 w-4" />
        </button>
        <p className="text-sm font-bold text-navy-900">{title}</p>
        <button
          type="button"
          aria-label="Next month"
          onClick={() => setCursor((c) => new Date(c.getFullYear(), c.getMonth() + 1, 1))}
          className="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-navy-800"
        >
          <FiChevronRight className="h-4 w-4" />
        </button>
      </div>
      <div className="grid grid-cols-7 gap-0.5 text-center text-[11px] font-medium text-slate-400">
        {WEEKDAYS.map((w) => (
          <span key={w} className="py-1">
            {w}
          </span>
        ))}
      </div>
      <div className="grid grid-cols-7 gap-0.5 text-center text-[13px]">
        {cells.map((d, i) => {
          if (!d) return <span key={`blank-${cursor.getFullYear()}-${cursor.getMonth()}-${i}`} />
          const key = localYmd(d)
          const isPast = key < todayKey
          const isSelected = key === value
          return (
            <button
              key={key}
              type="button"
              disabled={isPast}
              onClick={() => onPick(key)}
              aria-label={`Schedule on ${key}`}
              aria-pressed={isSelected}
              className={[
                'rounded-full py-1 transition',
                isPast
                  ? 'cursor-not-allowed text-slate-300'
                  : isSelected
                    ? 'bg-gold-500 font-bold text-navy-900'
                    : 'text-slate-600 hover:bg-slate-100',
              ].join(' ')}
            >
              {d.getDate()}
            </button>
          )
        })}
      </div>
    </div>
  )
}

/* ------------------------------ resident picker ----------------------------- */

function ResidentPicker({ open, channel, onClose, onPick }) {
  const [residents, setResidents] = useState([])
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [query, setQuery] = useState('')

  const loadResidents = useCallback(async () => {
    if (!open) return
    setQuery('')
    setError('')
    setLoading(true)
    try {
      const { data } = await api.get('/residents')
      if (!data?.success) throw new Error(data?.message || 'Could not load residents.')
      setResidents(Array.isArray(data.data?.residents) ? data.data.residents : [])
    } catch (err) {
      setError(errMsg(err))
      setResidents([])
    } finally {
      setLoading(false)
    }
  }, [open])

  useEffect(() => {
    loadResidents()
  }, [loadResidents])

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase()
    if (!q) return residents
    return residents.filter((r) =>
      [r.name, r.email, r.contact_number, r.address]
        .map((v) => String(v ?? '').toLowerCase())
        .some((v) => v.includes(q)),
    )
  }, [residents, query])

  return (
    <Modal
      open={open}
      onClose={onClose}
      title="Select resident"
      subtitle={
        channel === 'sms'
          ? 'Pick a resident to fill their mobile number as the recipient.'
          : 'Pick a resident to fill their email address as the recipient.'
      }
      wide
    >
      <div className="relative mb-3">
        <FiSearch className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden />
        <input
          type="search"
          value={query}
          onChange={(e) => setQuery(e.target.value)}
          placeholder="Search name, email, or contact…"
          className="oc-input pl-9"
        />
      </div>
      {loading ? <p className="py-6 text-center text-sm text-slate-500">Loading residents…</p> : null}
      {error ? <Alert tone="error">{error}</Alert> : null}
      {!loading && !error && filtered.length === 0 ? (
        <EmptyState title="No residents found." description="Try a different search." />
      ) : null}
      {!loading && !error && filtered.length > 0 ? (
        <ul className="divide-y divide-slate-100">
          {filtered.map((r, idx) => {
            const contact = channelContact(r, channel)
            return (
              <li key={r.id ?? idx} className="flex items-center justify-between gap-3 py-2.5">
                <div className="min-w-0">
                  <p className="truncate text-sm font-semibold text-navy-900">{r.name || 'Resident'}</p>
                  <p className="truncate font-mono text-xs text-slate-500">{contact || 'No contact on file'}</p>
                </div>
                <button
                  type="button"
                  disabled={!contact}
                  onClick={() => {
                    onPick(contact)
                    onClose()
                  }}
                  className="shrink-0 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-navy-800 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                >
                  Use
                </button>
              </li>
            )
          })}
        </ul>
      ) : null}
    </Modal>
  )
}

/* --------------------------------- row menu --------------------------------- */

function RowMenu({ row }) {
  const [open, setOpen] = useState(false)
  const ref = useRef(null)

  useEffect(() => {
    if (!open) return undefined
    const onDoc = (e) => {
      if (ref.current && !ref.current.contains(e.target)) setOpen(false)
    }
    document.addEventListener('mousedown', onDoc)
    return () => document.removeEventListener('mousedown', onDoc)
  }, [open])

  const copy = async (text) => {
    try {
      await navigator.clipboard.writeText(text)
    } catch {
      /* clipboard unavailable — no-op */
    }
    setOpen(false)
  }

  return (
    <div ref={ref} className="relative inline-block">
      <button
        type="button"
        aria-label={`More actions for notification ${row.id}`}
        aria-haspopup="menu"
        aria-expanded={open}
        onClick={() => setOpen((v) => !v)}
        className="inline-flex rounded-md p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-navy-800"
      >
        <FiMoreVertical className="h-4 w-4" />
      </button>
      {open ? (
        <div role="menu" className="absolute right-0 z-20 w-44 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
          <button
            type="button"
            role="menuitem"
            className="block w-full px-3 py-2 text-left text-[13px] text-slate-700 hover:bg-slate-50"
            onClick={() => copy(String(row.recipient ?? ''))}
          >
            Copy recipient
          </button>
          <button
            type="button"
            role="menuitem"
            className="block w-full px-3 py-2 text-left text-[13px] text-slate-700 hover:bg-slate-50"
            onClick={() => copy(`To: ${row.recipient ?? ''}\nRequested time: ${row.scheduled_for ?? ''}\nRecorded status: ${row.status ?? ''}\nScheduled delivery unavailable`)}
          >
            Copy schedule info
          </button>
        </div>
      ) : null}
    </div>
  )
}

/* ----------------------------------- page ----------------------------------- */

const TABS = [
  { value: '', label: 'All' },
  { value: 'email', label: 'Email' },
  { value: 'sms', label: 'SMS' },
]

export default function ScheduledNotifications() {
  const [rows, setRows] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState(null)
  const [historyReady, setHistoryReady] = useState(false)
  const [deliveryAvailable, setDeliveryAvailable] = useState(false)

  const [type, setType] = useState('email')
  const [recipient, setRecipient] = useState('')
  const [subject, setSubject] = useState('')
  const [message, setMessage] = useState('')
  const [schedDate, setSchedDate] = useState(() => defaultDateTime().date)
  const [schedTime, setSchedTime] = useState(() => defaultDateTime().time)
  const [saving, setSaving] = useState(false)
  const submitting = useRef(false)
  const [pickerOpen, setPickerOpen] = useState(false)

  const [tab, setTab] = useState('')
  const [search, setSearch] = useState('')

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get('/notifications/scheduled')
      if (!data?.success) throw new Error(data?.message || 'Could not load scheduled notifications.')
      setRows(Array.isArray(data.data?.notifications) ? data.data.notifications : [])
      if (Array.isArray(data.data?.notifications)) setHistoryReady(true)
    } catch (err) {
      setError(errMsg(err))
      setRows([])
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    void load()
  }, [load])

  // Switching channel clears the recipient: email vs phone formats differ
  // and the backend validates the recipient for the chosen channel.
  useEffect(() => {
    setRecipient('')
  }, [type])

  const clearForm = () => {
    const defaults = defaultDateTime()
    setRecipient('')
    setSubject('')
    setMessage('')
    setSchedDate(defaults.date)
    setSchedTime(defaults.time)
    setNotice(null)
  }

  const create = async (event) => {
    event.preventDefault()
    if (submitting.current) return
    setNotice(null)
    const scheduledFor = `${schedDate}T${schedTime}`
    const scheduledEpoch = manilaScheduleEpoch(scheduledFor)
    if (scheduledEpoch === null) {
      setNotice({ type: 'err', text: 'Please choose a valid date and time.' })
      return
    }
    if (scheduledEpoch <= Date.now()) {
      setNotice({ type: 'err', text: 'Scheduled time must be in the future.' })
      return
    }
    submitting.current = true
    setSaving(true)
    try {
      // Payload field names preserved exactly.
      const { data } = await api.post('/notifications/schedule', {
        type,
        recipient: recipient.trim(),
        subject: subject.trim(),
        message: message.trim(),
        scheduled_for: scheduledFor,
      })
      if (!data?.success) throw new Error(data?.message || 'Could not save schedule record.')
      clearForm()
      // Older servers may still say "Notification scheduled". Confirm storage
      // explicitly and never infer delivery support from a successful insert.
      setNotice({ type: 'ok', text: 'Schedule record saved. Scheduled delivery is unavailable; delivery is not guaranteed.' })
      await load()
    } catch (err) {
      setNotice({ type: 'err', text: errMsg(err) })
    } finally {
      submitting.current = false
      setSaving(false)
    }
  }

  const counts = useMemo(() => {
    const c = { all: rows.length, email: 0, sms: 0 }
    for (const r of rows) {
      const t = String(r?.type ?? '').toLowerCase()
      if (t === 'email') c.email += 1
      else if (t === 'sms') c.sms += 1
    }
    return c
  }, [rows])

  const visible = useMemo(() => {
    const q = search.trim().toLowerCase()
    return rows.filter((r) => {
      if (tab && String(r?.type ?? '').toLowerCase() !== tab) return false
      if (!q) return true
      return [r.recipient, r.template_type, r.status, r.scheduled_for]
        .map((v) => String(v ?? '').toLowerCase())
        .some((v) => v.includes(q))
    })
  }, [rows, tab, search])

  const todayKey = manilaDateTime().date

  return (
    <div className="space-y-4">
      {/* Page header */}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-100 text-gold-600" aria-hidden>
            <FiCalendar className="h-6 w-6" />
          </span>
          <div>
            <h2 className="text-2xl font-bold tracking-tight text-navy-900">Scheduled Notifications</h2>
            <p className="mt-0.5 text-sm text-slate-500">
              Save email or SMS schedule records and review existing history.
            </p>
          </div>
        </div>
        <Link
          to="/notifications"
          className="inline-flex shrink-0 items-center gap-1.5 self-start rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-[13px] font-semibold text-navy-800 transition hover:bg-slate-50 sm:self-center"
        >
          <FiClock className="h-4 w-4 text-slate-400" aria-hidden />
          View notification logs
        </Link>
      </div>

      <div role="status" id="schedule-delivery-warning" className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-amber-950">
        <p className="text-sm font-semibold">{deliveryAvailable ? 'Legacy records are not delivery enrollments' : 'Scheduled delivery unavailable'}</p>
        <p className="mt-1 text-sm">Saving a schedule record does not send a notification or guarantee future delivery. Existing records are preserved.</p>
      </div>

      {historyReady && <ScheduledEmailDeliveryPanel onAvailabilityChange={setDeliveryAvailable} />}

      {notice ? (
        <Alert tone={notice.type === 'ok' ? 'success' : 'error'}>{notice.text}</Alert>
      ) : null}
      {error ? <Alert tone="error">{error}</Alert> : null}

      {/* Scheduler card */}
      <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft sm:p-5">
        <form onSubmit={create} aria-describedby="schedule-delivery-warning">
          <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
            {/* Left: notification details */}
            <div className="min-w-0">
              <h3 className="text-[15px] font-bold text-navy-900">Save a schedule record</h3>
              <p className="text-xs text-slate-500">Store message details and a requested notification time.</p>

              <p className="mb-1.5 mt-4 text-[13px] font-semibold text-navy-900">Notification type</p>
              <div className="grid grid-cols-1 gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Notification type">
                <button
                  type="button"
                  role="radio"
                  aria-checked={type === 'email'}
                  onClick={() => setType('email')}
                  className={[
                    'flex items-center gap-2.5 rounded-lg border p-3 text-left transition',
                    type === 'email'
                      ? 'border-gold-500 bg-gold-50 ring-1 ring-gold-500'
                      : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50',
                  ].join(' ')}
                >
                  <span
                    className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${type === 'email' ? 'bg-gold-500 text-navy-900' : 'bg-slate-100 text-slate-500'}`}
                    aria-hidden
                  >
                    <FiMail className="h-4 w-4" />
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="flex items-center justify-between gap-2 text-sm font-semibold text-navy-900">
                      Email
                      {type === 'email' ? <FiCheck className="h-4 w-4 text-gold-600" aria-hidden /> : null}
                    </span>
                    <span className="block text-xs text-slate-500">Store email details</span>
                  </span>
                </button>
                <button
                  type="button"
                  role="radio"
                  aria-checked={type === 'sms'}
                  onClick={() => setType('sms')}
                  className={[
                    'flex items-center gap-2.5 rounded-lg border p-3 text-left transition',
                    type === 'sms'
                      ? 'border-gold-500 bg-gold-50 ring-1 ring-gold-500'
                      : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50',
                  ].join(' ')}
                >
                  <span
                    className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${type === 'sms' ? 'bg-gold-500 text-navy-900' : 'bg-slate-100 text-slate-500'}`}
                    aria-hidden
                  >
                    <FiMessageSquare className="h-4 w-4" />
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="flex items-center justify-between gap-2 text-sm font-semibold text-navy-900">
                      SMS
                      {type === 'sms' ? <FiCheck className="h-4 w-4 text-gold-600" aria-hidden /> : null}
                    </span>
                    <span className="block text-xs text-slate-500">Store SMS details</span>
                  </span>
                </button>
              </div>

              <label htmlFor="sched-recipient" className="mb-1.5 mt-4 block text-[13px] font-semibold text-navy-900">
                Recipient
              </label>
              <div className="flex flex-col gap-2 sm:flex-row">
                <span className="relative block flex-1">
                  <FiUsers className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden />
                  <input
                    id="sched-recipient"
                    required
                    type={type === 'email' ? 'email' : 'text'}
                    value={recipient}
                    onChange={(e) => setRecipient(e.target.value)}
                    placeholder={type === 'email' ? 'Enter email address' : 'Enter mobile number'}
                    className="oc-input pl-9"
                  />
                </span>
                <button
                  type="button"
                  onClick={() => setPickerOpen(true)}
                  className="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-[13px] font-semibold text-navy-800 transition hover:bg-slate-50"
                >
                  <FiUsers className="h-4 w-4" aria-hidden />
                  Select residents
                </button>
              </div>

              {type === 'email' ? (
                <>
                  <label htmlFor="sched-subject" className="mb-1.5 mt-4 block text-[13px] font-semibold text-navy-900">
                    Subject
                  </label>
                  <input
                    id="sched-subject"
                    required
                    value={subject}
                    onChange={(e) => setSubject(e.target.value)}
                    placeholder="Enter subject"
                    className="oc-input"
                  />
                </>
              ) : null}

              <label htmlFor="sched-message" className="mb-1.5 mt-4 block text-[13px] font-semibold text-navy-900">
                Message
              </label>
              <textarea
                id="sched-message"
                required
                value={message}
                onChange={(e) => setMessage(e.target.value)}
                placeholder="Write your message here…"
                rows={5}
                className="oc-input min-h-28 resize-y"
              />
              <p className="mt-1 text-right text-xs tabular-nums text-slate-400">
                {message.length} characters
              </p>
            </div>

            {/* Right: schedule date & time */}
            <div className="min-w-0 xl:border-l xl:border-slate-200 xl:pl-6">
              <div className="flex items-start gap-2.5">
                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600" aria-hidden>
                  <FiCalendar className="h-4 w-4" />
                </span>
                <div>
                  <h3 className="text-[15px] font-bold text-navy-900">Requested time (Asia/Manila)</h3>
                  <p className="text-xs text-slate-500">Record a date and time. Scheduled delivery is unavailable.</p>
                </div>
              </div>

              <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-1 2xl:grid-cols-2">
                <label className="flex flex-col gap-1 text-[13px] font-semibold text-navy-900">
                  Date
                  <input
                    type="date"
                    required
                    value={schedDate}
                    min={todayKey}
                    onChange={(e) => setSchedDate(e.target.value)}
                    className="oc-input font-normal"
                  />
                </label>
                <label className="flex flex-col gap-1 text-[13px] font-semibold text-navy-900">
                  Time
                  <input
                    type="time"
                    required
                    value={schedTime}
                    onChange={(e) => setSchedTime(e.target.value)}
                    className="oc-input font-normal"
                  />
                </label>
              </div>

              <div className="mt-3">
                <MiniCalendar value={schedDate} onPick={setSchedDate} />
              </div>
              <p className="mt-2 text-xs text-slate-500">
                Requested time: <span className="font-semibold text-navy-800">{fmtDay(`${schedDate}T${schedTime}`)} · {fmtTime(`${schedDate}T${schedTime}`)}</span>
              </p>
            </div>
          </div>

          {/* Form actions */}
          <div className="mt-5 flex flex-col gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between">
            <button
              type="button"
              onClick={clearForm}
              disabled={saving}
              className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-navy-800 transition hover:bg-slate-50"
            >
              <FiRotateCcw className="h-4 w-4" aria-hidden />
              Clear form
            </button>
            <button
              type="submit"
              disabled={saving}
              className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold-500 px-5 py-2.5 text-sm font-semibold text-navy-900 transition hover:bg-gold-400 disabled:cursor-not-allowed disabled:opacity-60"
            >
              <FiCalendar className="h-4 w-4" aria-hidden />
              {saving ? 'Saving record…' : 'Save schedule record'}
            </button>
          </div>
        </form>
      </section>

      {/* Scheduled list */}
      <Card
        title="Saved schedule records"
        subtitle="Latest 100 records. Editing and cancellation are unavailable."
        actions={
          <div className="flex items-center gap-2">
            <span className="relative block">
              <FiSearch className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden />
              <input
                type="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search saved records…"
                aria-label="Search scheduled notifications"
                className="oc-input w-56 py-2 pl-9 text-[13px]"
              />
            </span>
            <button
              type="button"
              onClick={load}
              disabled={loading}
              className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] font-semibold text-navy-800 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
            >
              <FiRefreshCw className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} aria-hidden />
              Refresh
            </button>
          </div>
        }
      >
        <div className="mb-2 flex items-center gap-1 border-b border-slate-200" role="tablist" aria-label="Channel filter">
          {TABS.map((t) => {
            const count = t.value === '' ? counts.all : counts[t.value]
            const active = tab === t.value
            return (
              <button
                key={t.value || 'all'}
                type="button"
                role="tab"
                aria-selected={active}
                onClick={() => setTab(t.value)}
                className={[
                  'relative px-3 py-2 text-[13px] font-semibold transition',
                  active ? 'text-gold-600' : 'text-slate-500 hover:text-navy-800',
                ].join(' ')}
              >
                {t.label} ({count})
                {active ? <span className="absolute inset-x-0 -bottom-px h-0.5 bg-gold-500" aria-hidden /> : null}
              </button>
            )
          })}
        </div>

        {loading ? (
          <p className="py-10 text-center text-sm text-slate-500">Loading saved schedule records…</p>
        ) : error && rows.length === 0 ? (
          <EmptyState title="Could not load saved schedule records." description="Use Refresh to try again." />
        ) : visible.length === 0 ? (
          <EmptyState
            title="No saved schedule records found."
            description={
              search || tab
                ? 'No records match your search or channel filter.'
                : 'Save a schedule record above to add it to this history.'
            }
          />
        ) : (
          <div className="-mx-4 overflow-x-auto px-4 sm:-mx-5 sm:px-5">
            <table className="w-full min-w-[880px] border-collapse text-left text-[13px]">
              <thead>
                <tr className="text-xs text-slate-500">
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">#</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Type</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Recipient</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Template</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Requested time</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Recorded status</th>
                  <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 text-right font-medium">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {visible.map((r, i) => {
                  const isSms = String(r.type ?? '').toLowerCase() === 'sms'
                  return (
                    <tr key={r.id} className="text-slate-700 transition-colors hover:bg-slate-50">
                      <td className="whitespace-nowrap px-3 py-2.5 text-slate-400">{i + 1}</td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <span
                          className={[
                            'inline-flex h-7 w-7 items-center justify-center rounded-md ring-1 ring-inset',
                            isSms
                              ? 'bg-green-50 text-green-600 ring-green-200'
                              : 'bg-gold-50 text-gold-600 ring-gold-200',
                          ].join(' ')}
                          title={isSms ? 'SMS' : 'Email'}
                        >
                          {isSms ? <FiMessageSquare className="h-4 w-4" aria-hidden /> : <FiMail className="h-4 w-4" aria-hidden />}
                        </span>
                      </td>
                      <td className="max-w-[220px] break-all px-3 py-2.5 font-mono text-xs text-slate-600">
                        {r.recipient}
                      </td>
                      <td className="max-w-[200px] px-3 py-2.5">
                        {r.template_type ? (
                          <span className="inline-block max-w-full truncate rounded bg-blue-50 px-1.5 py-0.5 font-mono text-[11px] text-blue-700 ring-1 ring-inset ring-blue-100">
                            {r.template_type}
                          </span>
                        ) : (
                          <span className="text-slate-300">—</span>
                        )}
                      </td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <span className="block font-medium text-navy-900">{fmtDay(r.scheduled_for)}</span>
                        <span className="block text-xs text-slate-500">{fmtTime(r.scheduled_for)}</span>
                      </td>
                      <td className="whitespace-nowrap px-3 py-2.5">
                        <StatusBadge status={r.status} tone={statusTone(r.status)} />
                      </td>
                      <td className="whitespace-nowrap px-3 py-2.5 text-right">
                        <RowMenu row={r} />
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      <ResidentPicker
        open={pickerOpen}
        channel={type}
        onClose={() => setPickerOpen(false)}
        onPick={setRecipient}
      />
    </div>
  )
}
