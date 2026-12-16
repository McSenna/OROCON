/**
 * Resident complaints — GET /complaint/user/{id}, POST /complaint/create
 */
import { useCallback, useEffect, useMemo, useState } from 'react'
import api from '../../api/axios.js'
import Card from '../../components/Card.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import { getResidentUser } from './auth.js'

const CATEGORIES = ['Noise', 'Sanitation', 'Traffic', 'Security', 'Infrastructure', 'Other']

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function uploadsOrigin() {
  const base = api.defaults.baseURL ?? ''
  return base.replace(/\/index\.php$/i, '')
}

function prettyDate(value) {
  if (!value) return '—'
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return '—'
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(d)
}

export default function Complaints() {
  const user = getResidentUser()
  const [rows, setRows] = useState([])
  const [loading, setLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const [showForm, setShowForm] = useState(false)
  const [category, setCategory] = useState(CATEGORIES[0])
  const [complaintText, setComplaintText] = useState('')
  const [image, setImage] = useState(null)
  const [error, setError] = useState('')

  const origin = useMemo(() => uploadsOrigin(), [])

  const load = useCallback(async () => {
    if (!user?.id) return
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get(`/complaint/user/${user.id}`)
      if (!data?.success) {
        setError(data?.message || 'Could not load complaints.')
        setRows([])
        return
      }
      setRows(Array.isArray(data.data?.complaints) ? data.data.complaints : [])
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
    const text = complaintText.trim()
    if (!text) {
      setError('Please describe your complaint.')
      return
    }
    setSubmitting(true)
    setError('')
    try {
      const form = new FormData()
      form.append('user_id', String(user.id))
      form.append('category', category)
      form.append('complaint_text', text)
      if (image) form.append('image', image)

      const { data } = await api.post('/complaint/create', form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      if (!data?.success) {
        setError(data?.message || 'Could not submit complaint.')
        return
      }
      setComplaintText('')
      setImage(null)
      setShowForm(false)
      await load()
    } catch (err) {
      setError(errMsg(err))
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold oc-title">Complaints</h1>
          <p className="mt-1 text-sm oc-subtitle">File and follow up on barangay complaints.</p>
        </div>
        <button
          type="button"
          onClick={() => setShowForm((v) => !v)}
          className="oc-btn-primary px-4 py-2 text-sm"
        >
          {showForm ? 'Cancel' : 'File complaint'}
        </button>
      </header>

      {error ? (
        <p className="rounded-lg border border-red-300/20 bg-red-500/10 px-3 py-2 text-sm text-red-200">{error}</p>
      ) : null}

      {showForm ? (
        <Card>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div>
              <label className="mb-1 block text-sm font-medium oc-title">Category</label>
              <select
                className="oc-input"
                value={category}
                onChange={(e) => setCategory(e.target.value)}
                disabled={submitting}
              >
                {CATEGORIES.map((c) => (
                  <option key={c} value={c}>
                    {c}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium oc-title">Details</label>
              <textarea
                className="oc-input min-h-[120px] resize-y"
                value={complaintText}
                onChange={(e) => setComplaintText(e.target.value)}
                placeholder="Describe the issue…"
                disabled={submitting}
                required
              />
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium oc-title">Photo (optional)</label>
              <input
                type="file"
                accept="image/*"
                className="block w-full text-sm text-[#8A9BB5] file:mr-3 file:rounded-lg file:border-0 file:bg-[#185FA5] file:px-3 file:py-2 file:text-sm file:font-semibold file:text-white"
                onChange={(e) => setImage(e.target.files?.[0] ?? null)}
                disabled={submitting}
              />
            </div>
            <button type="submit" disabled={submitting} className="oc-btn-primary w-full py-3">
              {submitting ? 'Submitting…' : 'Submit complaint'}
            </button>
          </form>
        </Card>
      ) : null}

      <div className="space-y-3">
        {loading ? (
          <p className="text-sm oc-subtitle">Loading complaints…</p>
        ) : rows.length === 0 ? (
          <Card>
            <p className="text-sm oc-subtitle">No complaints filed yet.</p>
          </Card>
        ) : (
          rows.map((r) => (
            <Card key={r.id}>
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                  <p className="font-semibold oc-title">{r.category}</p>
                  <p className="mt-1 whitespace-pre-wrap text-sm oc-subtitle">{r.complaint_text}</p>
                  {r.image ? (
                    <a
                      href={`${origin}/${String(r.image).replace(/^\/+/, '')}`}
                      target="_blank"
                      rel="noreferrer"
                      className="mt-2 inline-block text-xs font-semibold text-[#185FA5] hover:underline"
                    >
                      View attachment
                    </a>
                  ) : null}
                  {r.response ? (
                    <div className="mt-3 rounded-xl border border-[rgba(200,146,42,0.2)] bg-[#0A1628] px-3 py-2">
                      <p className="text-xs font-semibold text-[#C8922A]">Official response</p>
                      <p className="mt-1 text-sm oc-subtitle">{r.response}</p>
                    </div>
                  ) : null}
                  <p className="mt-2 text-xs text-[#7b8794]">{prettyDate(r.created_at)}</p>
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
