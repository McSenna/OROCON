import { useEffect, useId, useRef, useState } from 'react'
import api from '../../api/axios.js'

export default function RegistrationResolutionPanel({ logId, onResolved, postResolution }) {
  const pending = useRef(new Set())
  async function postDecision(payload) {
    const key = String(payload.verification_id)
    if (pending.current.has(key)) return null
    pending.current.add(key)
    try {
      return await (postResolution ? postResolution(payload) : api.post('/face/review/resolve-registration', payload))
    } finally {
      pending.current.delete(key)
    }
  }
  return <ResolutionReview key={String(logId)} logId={logId} onResolved={onResolved} postDecision={postDecision} />
}

function ResolutionReview({ logId, onResolved, postDecision }) {
  const [context, setContext] = useState(null)
  const [reason, setReason] = useState('')
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [reload, setReload] = useState(0)
  const active = useRef(false)
  const submitting = useRef(false)
  const reasonId = useId()
  useEffect(() => {
    active.current = true
    return () => { active.current = false }
  }, [])
  useEffect(() => {
    let current = true
    const controller = new AbortController()
    setLoading(true)
    setContext(null)
    setReason('')
    setError('')
    setMessage('')
    async function load() {
      try {
        const response = await api.get('/face/review/registration-context', { params: { verification_id: logId }, signal: controller.signal })
        if (!current) return
        const data = response.data?.data
        if (!response.data?.success || String(data?.verification_id) !== String(logId) || !data?.revision) {
          throw new Error('Could not load the current registration review.')
        }
        setContext(data)
      } catch (e) {
        if (current) setError(e.response?.data?.message || e.message || 'Could not load candidates.')
      } finally {
        if (current) setLoading(false)
      }
    }
    void load()
    return () => { current = false; controller.abort() }
  }, [logId, reload])

  async function resolve(action) {
    if (!context || submitting.current) return
    if (!reason.trim()) { setError('Enter a resolution reason.'); return }
    submitting.current = true
    setBusy(true)
    setError('')
    try {
      const response = await postDecision({ verification_id: logId, action, reason: reason.trim(), revision: context.revision })
      if (!active.current) return
      if (!response) throw new Error('A decision for this submission is still being saved. Reload before trying again.')
      if (!response.data?.success || String(response.data?.data?.verification_id) !== String(logId)) {
        throw new Error(response.data?.message || 'Could not confirm the saved review. Reload before trying again.')
      }
      setContext(null)
      setMessage(action === 'reject_registration' ? 'Registration rejected. No resident identity was changed.' : 'Registration remains pending under manual review.')
      onResolved?.()
    } catch (e) {
      if (active.current) {
        // A lost response may have committed. Never reuse a decision revision.
        setContext(null)
        setError(e.response?.data?.message || e.message || 'Could not save the review. Reload before trying again.')
      }
    } finally {
      submitting.current = false
      if (active.current) setBusy(false)
    }
  }

  return (
    <section className="mt-3 space-y-3 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3" aria-label="Registration identity resolution">
      <p className="text-sm font-semibold text-amber-100">Manual registration resolution</p>
      <p className="text-xs text-amber-200">Identical names do not prove account ownership. Review current candidates, then keep this registration under review or reject it with a reason. Candidate selection and approval remain blocked.</p>
      {loading ? <p role="status" className="text-sm text-amber-100">Loading current candidates…</p> : null}
      {context ? (
        <>
          <p className="text-xs text-amber-100">Current match state: {context.current_classification?.replaceAll('_', ' ')}. The original match record is preserved.</p>
          {context.candidates?.length ? <ul className="space-y-2">
            {context.candidates.map((candidate) => (
              <li key={candidate.id} className="rounded border border-amber-500/20 p-2 text-xs text-amber-100">
                <p className="whitespace-pre-wrap">Record #{candidate.id}: {[candidate.first_name, candidate.middle_name, candidate.last_name, candidate.suffix].filter(Boolean).join(' ')}</p>
                <p>{candidate.linked ? 'Already linked — unavailable' : candidate.masterlist_status !== 'active' ? 'Inactive — unavailable' : candidate.eligible ? 'Active and unlinked — identity remains unconfirmed' : 'Unavailable'}</p>
                <p>Source: {candidate.record_source === 'admin_entry' ? 'Administrator entry' : 'Existing system'}</p>
              </li>
            ))}
          </ul> : <p className="text-xs text-amber-100">No current exact four-field candidates. This does not authorize approval.</p>}
        </>
      ) : null}
      <label className="block text-xs text-amber-100" htmlFor={reasonId}>Resolution reason</label>
      <textarea id={reasonId} value={reason} onChange={(e) => setReason(e.target.value)} maxLength={2000} disabled={loading || busy || !context} rows={3} className="w-full rounded border border-amber-500/30 bg-[#0A1628] p-2 text-sm text-[#F0EAD6] disabled:opacity-50" />
      {error ? <p role="alert" className="text-sm text-red-200">{error}</p> : null}
      {message ? <p role="status" className="text-sm text-amber-100">{message}</p> : null}
      <div className="flex flex-wrap gap-2">
        <button type="button" disabled={loading || busy || !context} onClick={() => void resolve('retain_under_review')} className="rounded bg-amber-200 px-3 py-2 text-xs font-semibold text-slate-950 disabled:opacity-50">Keep under review</button>
        <button type="button" disabled={loading || busy || !context} onClick={() => void resolve('reject_registration')} className="rounded border border-red-400/50 px-3 py-2 text-xs text-red-200 disabled:opacity-50">Reject registration</button>
        <button type="button" disabled={loading || busy} onClick={() => setReload((n) => n + 1)} className="rounded border border-amber-500/40 px-3 py-2 text-xs text-amber-100 disabled:opacity-50">Reload candidates</button>
      </div>
      {busy ? <p role="status" className="text-xs text-amber-100">Saving review…</p> : null}
    </section>
  )
}
