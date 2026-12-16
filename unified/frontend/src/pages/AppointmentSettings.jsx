import AppointmentScheduleControls from './AppointmentScheduleControls.jsx'
/**
 * Appointment working hours — GET /appointment/settings?date=, POST /appointment/settings/update.
 * Server-owned effective policies and dated overrides. Manila calendar queries;
 * partial responses never infer an open day. Saved hours remain separate from drafts.
 */
import { useCallback, useEffect, useMemo, useState, useSyncExternalStore } from 'react'
import { Link } from 'react-router-dom'
import {
  FiCalendar,
  FiCheckCircle,
  FiClock,
  FiInfo,
  FiRotateCcw,
  FiSave,
} from 'react-icons/fi'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import { createAppointmentEditor } from '../utils/appointmentWorkflow.js'
import { manilaAppointmentDate, manilaAppointmentWeek, appointmentWeekRow } from '../utils/appointmentCalendar.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

/** Backend constants (AppointmentController): defaults 08:00–17:00, 30-min slots, Sunday closed. */
const DEFAULT_START = '08:00'
const DEFAULT_END = '17:00'

function toMinutes(hhmmStr) {
  const [h, m] = String(hhmmStr).split(':').map(Number)
  return h * 60 + m
}

function fmt12(hhmmStr) {
  const [h, m] = String(hhmmStr).split(':').map(Number)
  if (!Number.isFinite(h) || !Number.isFinite(m)) return '—'
  const d = new Date()
  d.setHours(h, m, 0, 0)
  return new Intl.DateTimeFormat('en-PH', { hour: 'numeric', minute: '2-digit' }).format(d)
}

function fmtRange(start, end) {
  return `${fmt12(start)} – ${fmt12(end)}`
}

const WEEKDAY_SHORT = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']

export default function AppointmentSettings() {
  const [editor] = useState(() => createAppointmentEditor(api, manilaAppointmentDate()))
  const { date, start, end, usesDefault, saved, loading, saving, error, notice, loaded, existingBookings, unavailable, unavailableNote, policyConfigured, policySource, policy, savedPolicy, scope } = useSyncExternalStore(editor.subscribe, editor.getSnapshot)
  const [week, setWeek] = useState([])
  const [previewDate, setPreviewDate] = useState(() => manilaAppointmentDate())
  const [preview, setPreview] = useState(null)
  const [previewRefresh, setPreviewRefresh] = useState(0)
  const loadWeek = useCallback(async () => {
    const days = manilaAppointmentWeek()
    try {
      const results = await Promise.all(
        days.map(async (ymd) => {
          try {
            return appointmentWeekRow(await api.get('/appointment/settings', { params: { date: ymd } }), ymd)
          } catch {
            return { ymd, failed: true }
          }
        })
      )
      setWeek(results)
    } catch {
      setWeek([])
    }
  }, [])

  useEffect(() => {
    void editor.load()
    return () => editor.cancelLoads()
  }, [editor])

  useEffect(() => {
    void loadWeek()
  }, [loadWeek])

  const validationError = useMemo(() => {
    if (!date) return 'Select a date first.'
    if (!start || !end) return 'Both opening and closing times are required.'
    if (toMinutes(end) <= toMinutes(start)) return 'Invalid working hours. End must be after start.'
    return ''
  }, [date, start, end])

  const dirty = start !== saved.start || end !== saved.end || JSON.stringify(policy) !== JSON.stringify(savedPolicy) || scope !== 'date'

  const save = async (event) => {
    event.preventDefault()
    if (await editor.save()) await loadWeek()
  }
  const resetToDefault = () => editor.edit({ start: DEFAULT_START, end: DEFAULT_END })
  useEffect(() => {
    let current = true
    api.get('/appointment/availability', { params: { date: previewDate } }).then(({ data }) => {
      if (!data?.success || data.data?.date !== previewDate) throw new Error(data?.message || 'Could not load availability.')
      if (current) setPreview({ ...data.data, requestedDate: previewDate })
    }).catch((failure) => { if (current) setPreview({ requestedDate: previewDate, error: errMsg(failure) }) })
    return () => { current = false }
  }, [previewDate, notice, previewRefresh])
  const currentPreview = preview?.requestedDate === previewDate ? preview : null
  const slots = currentPreview?.slots?.filter((slot) => slot.available).map((slot) => fmt12(slot.start.slice(0, 5))) ?? []
  const previewClosed = !!currentPreview?.settings?.is_unavailable
  const enabledDays = policy?.working_days.length ?? 0

  return (
    <div className="space-y-4">
      {/* Breadcrumb */}
      <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-[13px]">
        <Link to="/dashboard" className="font-medium text-slate-500 hover:text-navy-800 hover:underline">
          Home
        </Link>
        <span aria-hidden className="text-slate-400">›</span>
        <span className="text-slate-500">Appointment Settings</span>
      </nav>

      {/* Header */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex min-w-0 items-center gap-3">
          <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900" aria-hidden>
            <FiClock className="h-6 w-6" />
          </span>
          <div className="min-w-0">
            <h2 className="text-xl font-bold tracking-tight text-navy-900 sm:text-2xl">Appointment Settings</h2>
            <p className="mt-0.5 text-[13px] text-slate-500">Manage working hours and slot generation for appointments.</p>
          </div>
        </div>
        <p className="border-l-2 border-gold-500 pl-4 text-right text-[15px] font-semibold italic leading-snug text-navy-800">
          “Tuloy sa
          <br />
          Mas Maunlad na Bukas.”
        </p>
      </div>

      {error ? <Alert tone="error">{error} <button type="button" className="underline" onClick={() => void editor.load()}>Reload this date</button></Alert> : null}
      {loaded ? <Alert tone="info">{date}: {existingBookings} existing appointments. {unavailable ? 'Closed for new bookings; existing appointments are retained.' : 'Existing appointments must remain within the saved schedule.'}</Alert> : null}
      {loaded && unavailableNote ? <Alert tone="info">Schedule status: {unavailableNote}</Alert> : null}
      {loaded && policyConfigured === false ? <Alert tone="warning">No approved schedule has been saved for this date or its weekly policy. Legacy fallback times are not confirmation of barangay operating hours. An authorized administrator must confirm the working days, hours and capacity before opening new bookings.</Alert> : null}
      {notice ? <Alert tone="success">{notice}</Alert> : null}

      <AppointmentScheduleControls policy={policy} policySource={policySource} scope={scope} onEdit={editor.edit} disabled={loading || saving || !loaded}/>
      {/* Summary cards */}
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700" aria-hidden>
            <FiCalendar className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Saved hours for selected date</p>
            <p className="text-xl font-bold leading-tight text-navy-900">{loaded ? fmtRange(saved.start, saved.end) : 'Not loaded'}</p>
            <p className="text-xs text-slate-500">{loaded ? `${date} · Asia/Manila` : 'Load the selected schedule before editing.'}</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-600" aria-hidden>
            <FiClock className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Slot Duration</p>
            <p className="text-xl font-bold leading-tight text-navy-900">{policy?.duration_minutes ?? 'Not loaded'} minutes</p>
            <p className="text-xs text-slate-500">Each appointment slot</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700" aria-hidden>
            <FiCalendar className="h-5 w-5" />
          </span>
          <div>
            <p className="text-[13px] font-medium text-navy-800">Non-Working Day</p>
            <p className="text-xl font-bold leading-tight text-navy-900">{policy ? [1,2,3,4,5,6,7].filter((d)=>!policy.working_days.includes(d)).map((d)=>['Mon','Tue','Wed','Thu','Fri','Sat','Sun'][d-1]).join(', ') || 'None' : 'Not loaded'}</p>
            <p className="text-xs text-slate-500">Configured working days control availability</p>
          </div>
        </div>
      </div>

      {/* Weekly schedule */}
      <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-soft">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h3 className="text-[15px] font-bold text-navy-900">Weekly Schedule</h3>
            <p className="mt-0.5 text-[13px] text-slate-500">
              Effective hours per day (defaults with any saved date overrides). Select a day to edit its date.
            </p>
          </div>
          <button
            type="button"
            onClick={resetToDefault}
            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] font-semibold text-navy-900 hover:bg-slate-50"
          >
            <FiRotateCcw className="h-4 w-4" aria-hidden />
            Reset to Default
          </button>
        </div>

        <div className="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-4 xl:grid-cols-7">
          {week.map((d, i) => {
            const dt = new Date(`${d.ymd}T12:00:00`)
            const isSunday = d.closed
            const isEditing = d.ymd === date
            return (
              <button
                key={d.ymd}
                type="button"
                onClick={() => void editor.select(d.ymd)}
                aria-pressed={isEditing}
                className={`rounded-xl border p-3 text-left transition ${
                  isEditing ? 'border-gold-500 ring-2 ring-gold-500/30' : 'border-slate-200 hover:border-slate-300'
                } ${isSunday ? 'bg-slate-50' : 'bg-white'}`}
              >
                <span className="flex items-center justify-between gap-2">
                  <span className="text-[13px] font-semibold text-slate-500">{WEEKDAY_SHORT[i]}</span>
                  <span
                    className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ${
                      d.failed || !d.configured || isSunday ? 'bg-slate-200 text-slate-500' : 'bg-green-100 text-green-700'
                    }`}
                  >
                    <span className={`h-1.5 w-1.5 rounded-full ${d.failed || !d.configured || isSunday ? 'bg-slate-400' : 'bg-green-600'}`} aria-hidden />
                    {d.failed ? 'Load failed' : !d.configured ? 'Not configured' : isSunday ? 'Closed' : 'Open'}
                  </span>
                </span>
                <span className="mt-1 block text-[11px] text-slate-400">
                  {new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric' }).format(dt)}
                  {d.custom ? ' · Custom' : ''}
                </span>
                <span className={`mt-2 block rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs font-medium ${isSunday ? 'text-slate-400' : 'text-navy-900'}`}>
                  {fmt12(d.start)}
                </span>
                <span className={`mt-1.5 block rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs font-medium ${isSunday ? 'text-slate-400' : 'text-navy-900'}`}>
                  {fmt12(d.end)}
                </span>
              </button>
            )
          })}
        </div>

        {/* Per-date editor (the real persisted control) */}
        <form onSubmit={save} className="mt-4 grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-[180px_1fr_1fr_auto] sm:items-end">
          <div>
            <label htmlFor="ws-date" className="mb-1 block text-xs font-semibold text-navy-900">Date</label>
            <input
              id="ws-date"
              type="date"
              value={date}
              onChange={(e) => void editor.select(e.target.value)}
              className="oc-input h-10"
            />
          </div>
          <div>
            <label htmlFor="ws-start" className="mb-1 block text-xs font-semibold text-navy-900">Opens</label>
            <input
              id="ws-start"
              type="time"
              value={start}
              onChange={(e) => editor.edit({ start: e.target.value })}
              disabled={loading || saving || !loaded}
              className="oc-input h-10"
            />
          </div>
          <div>
            <label htmlFor="ws-end" className="mb-1 block text-xs font-semibold text-navy-900">Closes</label>
            <input
              id="ws-end"
              type="time"
              value={end}
              onChange={(e) => editor.edit({ end: e.target.value })}
              disabled={loading || saving || !loaded}
              className="oc-input h-10"
            />
          </div>
          <p className="text-xs text-slate-500 sm:col-span-4">
            {loading
              ? 'Loading…'
              : usesDefault
                ? `Showing defaults for ${date} (no saved override yet).`
                : `Loaded saved hours for ${date}.`}
            {validationError && dirty ? ` ${validationError}` : ''}
          </p>
        </form>
      </section>

      {/* Preview + summary */}
      <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_280px]">
        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-soft">
          <h3 className="text-[15px] font-bold text-navy-900">Slot Preview</h3>
          <p className="mt-0.5 text-[13px] text-slate-500">Preview generated time slots based on the selected hours.</p>
          <div className="mt-3">
            <label htmlFor="slot-preview-date" className="mb-1 block text-xs font-semibold text-navy-900">Preview date</label>
            <input
              id="slot-preview-date"
              type="date"
              value={previewDate}
              onChange={(e) => setPreviewDate(e.target.value)}
              className="oc-input h-10 max-w-60"
            />
          </div>
          {!currentPreview ? <p className="text-sm text-slate-500">Loading availability...</p> : currentPreview.error ? <Alert tone="error">{currentPreview.error} <button type="button" className="underline" onClick={() => setPreviewRefresh((value) => value + 1)}>Retry availability</button></Alert> : previewClosed ? (
            <p className="mt-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-4 text-center text-sm text-slate-500">
              {currentPreview.settings.unavailable_note || 'This date is closed for new bookings.'}
            </p>
          ) : slots.length === 0 ? (
            <p className="mt-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-4 text-center text-sm text-slate-500">
              No remaining slots on this date.
            </p>
          ) : (
            <ul className="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6">
              {slots.map((s) => (
                <li key={s} className="rounded-lg bg-slate-100 px-2 py-1.5 text-center text-xs font-medium text-navy-900">
                  {s}
                </li>
              ))}
            </ul>
          )}
          <div className="mt-4 flex gap-2.5 rounded-lg border border-blue-200 bg-blue-50 px-3.5 py-3">
            <FiInfo className="mt-0.5 h-4 w-4 shrink-0 text-blue-600" aria-hidden />
            <p className="text-xs leading-relaxed text-blue-900">
              Current saved availability in Asia/Manila. Times are assigned automatically and rechecked when booking.
            </p>
          </div>
        </section>

        <aside className="rounded-xl border border-slate-200 bg-white p-5 shadow-soft">
          <h3 className="text-[15px] font-bold text-navy-900">Settings Summary</h3>
          <ul className="mt-3 space-y-2.5 text-[13px]">
            <li className="flex items-center justify-between gap-2">
              <span className="inline-flex items-center gap-2 text-slate-500">
                <FiCalendar className="h-4 w-4" aria-hidden /> Working Days
              </span>
              <span className="rounded-md bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-700">{enabledDays} days</span>
            </li>
            <li className="flex items-center justify-between gap-2">
              <span className="inline-flex items-center gap-2 text-slate-500">
                <FiCalendar className="h-4 w-4" aria-hidden /> Non-Working Day
              </span>
              <span className="rounded-md bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-600">{policy ? [1,2,3,4,5,6,7].filter((d)=>!policy.working_days.includes(d)).map((d)=>['Mon','Tue','Wed','Thu','Fri','Sat','Sun'][d-1]).join(', ') || 'None' : 'Not loaded'}</span>
            </li>
            <li className="flex items-center justify-between gap-2">
              <span className="inline-flex items-center gap-2 text-slate-500">
                <FiClock className="h-4 w-4" aria-hidden /> Daily Slot Duration
              </span>
              <span className="rounded-md bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-700">{policy?.duration_minutes ?? 'Not loaded'} minutes</span>
            </li>
            <li className="flex items-center justify-between gap-2">
              <span className="inline-flex items-center gap-2 text-slate-500">
                <FiClock className="h-4 w-4" aria-hidden /> Saved Hours
              </span>
              <span className="rounded-md bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">{loaded ? fmtRange(saved.start, saved.end) : 'Not loaded'}</span>
            </li>
          </ul>
          <button
            type="button"
            onClick={(e) => save(e)}
            disabled={loading || !loaded || saving || !!validationError || !dirty}
            className="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-gold-500 bg-gold-500 px-4 py-2.5 text-sm font-bold text-navy-900 transition hover:bg-gold-400 disabled:cursor-not-allowed disabled:opacity-50"
          >
            <FiSave className="h-4 w-4" aria-hidden />
            {saving ? 'Saving…' : 'Save Schedule'}
          </button>
          <p className="mt-2 flex items-center justify-center gap-1 text-center text-xs text-slate-400">
            {loaded && !dirty ? <FiCheckCircle className="h-3.5 w-3.5 text-green-600" aria-hidden /> : <FiInfo className="h-3.5 w-3.5" aria-hidden />}
            {!loaded ? 'Schedule not loaded.' : dirty ? 'Unsaved changes.' : 'All changes saved.'}
          </p>
        </aside>
      </div>
    </div>
  )
}
