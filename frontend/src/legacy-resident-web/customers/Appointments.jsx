/**
 * Resident appointments — GET /appointment/user/{id}, POST /appointment/create
 */
import { useCallback, useEffect, useState } from 'react'
import api from '../../api/axios.js'
import Card from '../../components/Card.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import { getResidentUser } from './auth.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function formatSlot(date, start, end) {
  const d = date ? new Date(`${date}T12:00:00`) : null
  const day = d && !Number.isNaN(d.getTime())
    ? new Intl.DateTimeFormat('en-PH', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }).format(d)
    : date ?? '—'
  const startT = String(start ?? '').slice(0, 5)
  const endT = String(end ?? '').slice(0, 5)
  return `${day} · ${startT} – ${endT}`
}

export default function Appointments() {
  const user = getResidentUser()
  const [rows, setRows] = useState([])
  const [loading, setLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const [showForm, setShowForm] = useState(false)
  const [reason, setReason] = useState('')
  const [date, setDate] = useState('')
  const [error, setError] = useState('')

  const load = useCallback(async () => {
    if (!user?.id) return
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get(`/appointment/user/${user.id}`)
      if (!data?.success) {
        setError(data?.message || 'Could not load appointments.')
        setRows([])
        return
      }
      setRows(Array.isArray(data.data?.appointments) ? data.data.appointments : [])
    } catch (err) {
      setError(errMsg(err))
      setRows([])
    } finally {
      setLoading(false)
    }
  }, [user?.id])

  useEffect(() => {
    load()
  }, [load])

  const handleSubmit = async (e) => {
    e.preventDefault()
    if (!user?.id) return
    const trimmedReason = reason.trim()
    if (!trimmedReason || !date) {
      setError('Please enter a reason and preferred date.')
      return
    }
    setSubmitting(true)
    setError('')
    try {
      const { data } = await api.post('/appointment/create', {
        user_id: user.id,
        reason: trimmedReason,
        date,
      })
      if (!data?.success) {
        setError(data?.message || 'Could not book appointment.')
        return
      }
      setReason('')
      setDate('')
      setShowForm(false)
      await load()
    } catch (err) {
      setError(errMsg(err))
    } finally {
      setSubmitting(false)
    }
  }

  const minDate = new Date().toISOString().slice(0, 10)

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold oc-title">Appointments</h1>
          <p className="mt-1 text-sm oc-subtitle">Book and track your barangay appointments.</p>
        </div>
        <button
          type="button"
          onClick={() => setShowForm((v) => !v)}
          className="oc-btn-primary px-4 py-2 text-sm"
        >
          {showForm ? 'Cancel' : 'Book'}
        </button>
      </header>

      {error ? (
        <p className="rounded-lg border border-red-300/20 bg-red-500/10 px-3 py-2 text-sm text-red-200">{error}</p>
      ) : null}

      {showForm ? (
        <Card>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div>
              <label className="mb-1 block text-sm font-medium oc-title">Preferred date</label>
              <input
                type="date"
                className="oc-input"
                value={date}
                min={minDate}
                onChange={(e) => setDate(e.target.value)}
                disabled={submitting}
                required
              />
              <p className="mt-1 text-xs oc-subtitle">Mon–Sat only. A 30-minute slot is assigned automatically.</p>
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium oc-title">Reason</label>
              <textarea
                className="oc-input min-h-[100px] resize-y"
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                placeholder="What do you need to discuss with the barangay office?"
                disabled={submitting}
                required
              />
            </div>
            <button type="submit" disabled={submitting} className="oc-btn-primary w-full py-3">
              {submitting ? 'Booking…' : 'Request appointment'}
            </button>
          </form>
        </Card>
      ) : null}

      <div className="space-y-3">
        {loading ? (
          <p className="text-sm oc-subtitle">Loading appointments…</p>
        ) : rows.length === 0 ? (
          <Card>
            <p className="text-sm oc-subtitle">No appointments yet.</p>
          </Card>
        ) : (
          rows.map((r) => (
            <Card key={r.id}>
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                  <p className="text-sm font-medium text-[#C8922A]">
                    {formatSlot(r.appointment_date, r.start_time, r.end_time)}
                  </p>
                  <p className="mt-1 text-sm oc-subtitle">{r.reason}</p>
                </div>
                <StatusBadge status={r.status} />
              </div>
            </Card>
          ))
        )}
      </div>
    </div>
  )
}
