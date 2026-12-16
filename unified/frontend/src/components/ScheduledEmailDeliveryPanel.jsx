import { useCallback, useEffect, useRef, useState } from 'react'
import api from '../api/axios.js'
import { Alert } from './Alert.jsx'
import { manilaDateTime, manilaScheduleEpoch } from '../utils/scheduledNotificationTime.js'

const endpoint = '/notifications/scheduled/email'
const states = ['pending', 'dispatching', 'accepted', 'rejected', 'unknown', 'cancelled']
const labels = { pending: 'Pending handoff', dispatching: 'Reserved — do not resend', accepted: 'SMTP accepted — receipt unconfirmed', rejected: 'Rejected', unknown: 'Outcome unconfirmed — do not resend', cancelled: 'Cancelled' }
const defaults = () => manilaDateTime(Date.now() + 5 * 60 * 1000)
const validRow = row => Number.isSafeInteger(row?.id) && row.id > 0 && states.includes(row.dispatch_state)
  && row.can_cancel === (row.dispatch_state === 'pending') && row.delivery_confirmed === false && row.automatic_retry_available === false
  && typeof row.due_at_utc === 'string' && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(row.due_at_utc)
  && Number.isFinite(Date.parse(row.due_at_utc.replace(' ', 'T') + 'Z'))
const requestKey = () => [...crypto.getRandomValues(new Uint8Array(32))].map(n => n.toString(16).padStart(2, '0')).join('')

/** Separate from legacy record storage: only NEW, explicitly enrolled emails are
 * eligible. No timer, retry loop, bulk operation or historical backfill in UI. */
export default function ScheduledEmailDeliveryPanel({ onAvailabilityChange }) {
  const [available, setAvailable] = useState(false), [loading, setLoading] = useState(true)
  const [rows, setRows] = useState([]), [pageFull, setPageFull] = useState(false), [cursor, setCursor] = useState(0)
  const [error, setError] = useState(''), [notice, setNotice] = useState('')
  const [recipient, setRecipient] = useState(''), [subject, setSubject] = useState(''), [message, setMessage] = useState('')
  const [date, setDate] = useState(() => defaults().date), [time, setTime] = useState(() => defaults().time)
  const [busy, setBusy] = useState(false), [uncertain, setUncertain] = useState(false), [cancelId, setCancelId] = useState(null)
  const attempt = useRef(null), submitting = useRef(false), generation = useRef(0), mounted = useRef(true)
  const load = useCallback(async (after = 0) => {
    const sequence = ++generation.current
    setLoading(true); setError('')
    try {
      const response = await api.get(endpoint, { params: { after_id: after, limit: 50 } })
      const data = response.data?.data
      if (!response.data?.success) throw Error('Queue status could not be loaded.')
      if (data?.configuration_available === false && data.enrollment_available === false && data.states === null) {
        if (mounted.current && sequence === generation.current) { setAvailable(false); setRows([]); setPageFull(false) }
        return
      }
      if (data?.configuration_available !== true || data.enrollment_available !== true || !Array.isArray(data.states)
          || data.states.length > 50 || !data.states.every((row, index, all) => validRow(row) && row.id > (index ? all[index - 1].id : after))
          || data.next_after_id !== (data.states.length ? data.states[data.states.length - 1].id : after)
          || typeof data.page_full !== 'boolean' || data.automatic_retry_available !== false || data.delivery_confirmed !== false)
        throw Error('Queue status is unconfirmed. No delivery actions are enabled.')
      if (mounted.current && sequence === generation.current) {
        setAvailable(true); setRows(previous => after ? [...previous, ...data.states.filter(row => !previous.some(v => v.id === row.id))] : data.states)
        setCursor(data.next_after_id); setPageFull(data.page_full)
      }
    } catch {
      if (mounted.current && sequence === generation.current) { setAvailable(false); setError('Email queue status unavailable. Refresh before another action.') }
    } finally { if (mounted.current && sequence === generation.current) setLoading(false) }
  }, [])
  useEffect(() => { mounted.current = true; void load(); return () => { mounted.current = false; ++generation.current } }, [load])
  useEffect(() => { onAvailabilityChange?.(available) }, [available, onAvailabilityChange])

  const enroll = async (event, reconcile = false) => {
    event?.preventDefault()
    if (!available || submitting.current || (!reconcile && uncertain)) return
    if (!reconcile) {
      if (!recipient.trim() || !subject.trim() || !message.trim() || !(manilaScheduleEpoch(`${date}T${time}`) > Date.now())) {
        setError('Enter an email, subject, message and future Manila time.'); return
      }
      try { attempt.current = { request_key: requestKey(), type: 'email', recipient: recipient.trim(), subject: subject.trim(), message, scheduled_for: `${date}T${time}` } }
      catch { setError('Secure request identity is unavailable. No email was submitted.'); return }
    }
    if (!attempt.current) return
    submitting.current = true; setBusy(true); setError(''); setNotice('')
    try {
      const response = await api.post(endpoint, attempt.current), data = response.data?.data
      if (response.data?.success !== true || !Number.isSafeInteger(data?.id) || data.id < 1 || !states.includes(data.dispatch_state)
          || typeof data.replayed !== 'boolean' || data.delivery_confirmed !== false || data.automatic_retry !== false)
        throw Error('UNCONFIRMED_RESPONSE')
      attempt.current = null; setUncertain(false); setRecipient(''); setSubject(''); setMessage('')
      setNotice(`Email #${data.id}: ${labels[data.dispatch_state]}. SMTP acceptance does not confirm receipt.`)
      await load()
    } catch (failure) {
      if (failure.response?.status === 422) { attempt.current = null; setUncertain(false); setError('Review the email fields and future Manila time.') }
      else { setUncertain(true); setError('Submission outcome unconfirmed. Keep this page open and reconcile the same request; do not create a replacement.') }
    } finally { submitting.current = false; if (mounted.current) setBusy(false) }
  }
  const cancel = async () => {
    if (!available || submitting.current || !Number.isSafeInteger(cancelId)) return
    submitting.current = true; setBusy(true); setError('')
    try {
      const response = await api.post(endpoint + '/cancel', { id: cancelId }), data = response.data?.data
      if (!response.data?.success || data?.id !== cancelId || data.dispatch_state !== 'cancelled') throw Error('UNCONFIRMED_CANCELLATION')
      setNotice(`Email #${cancelId} cancelled before reservation.`); setCancelId(null); await load()
    } catch { setError('Cancellation could not be confirmed. Refresh queue status; a reserved or completed handoff cannot be cancelled or retried.'); setCancelId(null) }
    finally { submitting.current = false; if (mounted.current) setBusy(false) }
  }
  return <section aria-labelledby="scheduled-email-heading" className="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-soft sm:p-5">
    <div className="flex flex-wrap items-start justify-between gap-3">
      <div><h3 id="scheduled-email-heading" className="text-lg font-bold text-navy-900">Scheduled email delivery</h3>
        <p className="mt-1 text-sm text-slate-600">One email per enrollment. Historical schedule records and SMS are not automatically enrolled.</p></div>
      <button type="button" className="oc-btn-secondary" disabled={loading || busy} onClick={() => load()}>Refresh email queue</button>
    </div>
    {notice && <div className="mt-3"><Alert tone="success">{notice}</Alert></div>}
    {error && <div className="mt-3"><Alert tone="error">{error}</Alert></div>}
    {loading && <p role="status" className="mt-3 text-sm text-slate-500">Loading email queue status…</p>}
    {!loading && !available && !error && <p className="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">Email delivery activation pending. The reviewed worker, runtime configuration and database table must be installed before enrollment becomes available.</p>}
    {available && <>
      <form onSubmit={enroll} className="mt-4 space-y-3">
        <fieldset disabled={busy || uncertain} className="grid min-w-0 gap-3 sm:grid-cols-2">
          <label className="text-sm">Delivery recipient<input type="email" required maxLength={255} value={recipient} onChange={e => setRecipient(e.target.value)} className="oc-input mt-1 w-full" /></label>
          <label className="text-sm">Delivery subject<input required maxLength={998} value={subject} onChange={e => setSubject(e.target.value)} className="oc-input mt-1 w-full" /></label>
          <label className="text-sm sm:col-span-2">Delivery message<textarea required value={message} onChange={e => setMessage(e.target.value)} className="oc-input mt-1 w-full" rows={3} /></label>
          <label className="text-sm">Delivery date (Manila)<input type="date" required value={date} onChange={e => setDate(e.target.value)} className="oc-input mt-1 w-full min-w-0" /></label>
          <label className="text-sm">Delivery time (Manila)<input type="time" required value={time} onChange={e => setTime(e.target.value)} className="oc-input mt-1 w-full min-w-0" /></label>
          <button className="oc-btn-primary justify-self-start" type="submit">{busy ? 'Saving enrollment…' : 'Enroll scheduled email'}</button>
        </fieldset>
      </form>
      {uncertain && <button type="button" disabled={busy} className="oc-btn-secondary mt-3" onClick={event => enroll(event, true)}>Reconcile enrollment</button>}
      <div className="mt-5 overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr className="border-b border-slate-200 bg-slate-50"><th className="p-2">Reference</th><th className="p-2">Due (UTC)</th><th className="p-2">Handoff status</th><th className="p-2">Action</th></tr></thead>
        <tbody>{rows.map(row => <tr key={row.id} className="border-b border-slate-100"><td className="p-2">#{row.id}</td><td className="whitespace-nowrap p-2">{row.due_at_utc}</td><td className="p-2">{labels[row.dispatch_state]}</td><td className="p-2">{row.can_cancel ? <button type="button" disabled={busy || loading || uncertain} className="oc-btn-secondary" onClick={() => setCancelId(row.id)}>Cancel email #{row.id}</button> : 'No resend action'}</td></tr>)}</tbody></table></div>
      {!rows.length && !loading && <p className="mt-3 text-sm text-slate-500">No enrolled emails in this queue page.</p>}
      {pageFull && <button type="button" disabled={loading || busy || uncertain} className="oc-btn-secondary mt-3" onClick={() => load(cursor)}>Load more emails</button>}
      {cancelId !== null && <div role="dialog" aria-label="Confirm email cancellation" className="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-4">
        <p className="text-sm">Cancel pending email #{cancelId}? A handoff already reserved by the worker cannot be cancelled.</p>
        <div className="mt-3 flex flex-wrap gap-2"><button type="button" disabled={busy} className="oc-btn-primary" onClick={cancel}>Confirm cancellation</button><button type="button" disabled={busy} className="oc-btn-secondary" onClick={() => setCancelId(null)}>Keep email</button></div>
      </div>}
    </>}
  </section>
}
