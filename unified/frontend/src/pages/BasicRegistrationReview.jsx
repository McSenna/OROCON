import { useEffect, useRef, useState } from 'react'
import api from '../api/axios.js'

/** Optional server-authorized manual path; no capability is inferred from an OCR score. */
export default function BasicRegistrationReview({ detail, onDecision }) {
  const [context, setContext] = useState(null), [message, setMessage] = useState('')
  const [reason, setReason] = useState(''), [checks, setChecks] = useState([false, false, false])
  const [busy, setBusy] = useState(false), [preview, setPreview] = useState(null)
  const pending = useRef(false), alive = useRef(false), image = useRef(null), generation = useRef(0)
  const faceImage = useRef(null), [facePreview, setFacePreview] = useState(null), [faceChecked, setFaceChecked] = useState(false)
  useEffect(() => {
    const abort = new AbortController(); alive.current = true; const epoch = ++generation.current
    setContext(null); setReason(''); setChecks([false, false, false]); setMessage(''); setPreview(null)
    setFacePreview(null); setFaceChecked(false)
    async function load() {
      try {
        const policy = await api.get('/admin/registration-intake/basic-capabilities', { signal: abort.signal })
        const p = policy.data?.data
        if (policy.data?.success !== true || p?.schema !== 'oroconnect.basic-registration.v1' || p.mode !== 'ocr-assisted-manual'
          || p.capabilities?.registration !== true || p.capabilities?.manual_review !== true || p.automatic_identity_approval !== false) return
        const r = await api.get('/admin/registration-intake/basic-context', { params: { intake_id: detail.intake_id }, signal: abort.signal })
        const c = r.data?.data
        if (r.data?.success !== true || c?.intake_id !== detail.intake_id || c.revision !== detail.revision
          || c.automatic_identity_approval !== false || !Array.isArray(c.evidence) || !Array.isArray(c.history)) throw Error('Unbound manual review')
        if (alive.current && epoch === generation.current && !abort.signal.aborted) setContext(c)
      } catch { if (alive.current && epoch === generation.current && !abort.signal.aborted) setMessage('Basic manual review is unavailable for this session. No approval authority assumed.') }
    }
    void load()
    return () => { alive.current = false; generation.current++; abort.abort(); if (image.current) URL.revokeObjectURL(image.current); image.current = null; if (faceImage.current) URL.revokeObjectURL(faceImage.current); faceImage.current = null }
  }, [detail.intake_id, detail.revision])
  function closeImage() { if (image.current) URL.revokeObjectURL(image.current); image.current = null; setPreview(null) }
  function closeFace() { if (faceImage.current) URL.revokeObjectURL(faceImage.current); faceImage.current = null; setFacePreview(null) }
  async function viewManualPhoto() {
    const id = context?.manual_photo?.photo_id
    if (pending.current || !/^[a-f0-9]{32}$/.test(id || '')) return
    pending.current = true; setBusy(true); const epoch = generation.current
    try {
      const r = await api.get('/admin/registration-intake/basic-manual-photo', { params: { intake_id: detail.intake_id, photo_id: id }, responseType: 'blob' })
      if (!alive.current || epoch !== generation.current) return
      if (!(r.data instanceof Blob) || !['image/jpeg', 'image/png'].includes(r.data.type) || r.data.size < 1 || r.data.size > 4000000) throw Error('Unconfirmed photo')
      closeFace(); faceImage.current = URL.createObjectURL(r.data); setFacePreview(faceImage.current)
    } catch { if (alive.current && epoch === generation.current) setMessage('Manual face photo is unavailable. Do not approve without reviewing the required evidence.') }
    finally { pending.current = false; if (alive.current) setBusy(false) }
  }
  async function viewEvidence(e) {
    if (pending.current || !/^[a-f0-9]{32}$/.test(e.evidence_id)) return
    pending.current = true; setBusy(true); const epoch = generation.current
    try {
      const r = await api.get('/admin/registration-intake/basic-evidence', { params: { intake_id: detail.intake_id, evidence_id: e.evidence_id }, responseType: 'blob' })
      if (!alive.current || epoch !== generation.current) return
      if (!(r.data instanceof Blob) || !['image/jpeg', 'image/png'].includes(r.data.type) || r.data.size < 1 || r.data.size > 4000000) throw Error('Unconfirmed evidence')
      closeImage(); image.current = URL.createObjectURL(r.data); setPreview({ url: image.current, side: e.side })
    } catch { if (alive.current && epoch === generation.current) setMessage('Evidence unavailable. Do not approve based on a missing image.') }
    finally { pending.current = false; if (alive.current) setBusy(false) }
  }
  const canDecide = context?.manual_review_available === true && context.registration_status === 'pending' && !busy && reason.trim().length >= 10 && reason.trim().length <= 500
  const candidate = context?.candidate
  const canApprove = canDecide && Number.isSafeInteger(candidate?.id) && candidate.id > 0 && checks.every(Boolean) && (!context?.manual_photo || faceChecked)
  async function decide(decision) {
    if (pending.current || !(decision === 'approve' ? canApprove : canDecide)) return
    pending.current = true; setBusy(true); closeImage(); closeFace(); const epoch = generation.current
    try {
      const bytes = crypto.getRandomValues(new Uint8Array(16)), key = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('')
      const r = await api.post('/admin/registration-intake/basic-decision', { intake_id: detail.intake_id, revision: detail.revision, request_id: key, decision,
        reason: reason.trim(), resident_id: decision === 'approve' ? candidate.id : null,
        identity_document_reviewed: decision === 'approve' && checks[0], residency_verified: decision === 'approve' && checks[1], masterlist_match_confirmed: decision === 'approve' && checks[2],
        ...(context.manual_photo ? { manual_photo_reviewed: decision === 'approve' && faceChecked } : {}) })
      if (!alive.current || epoch !== generation.current) return
      const v = r.data?.data
      if (r.data?.success !== true || v?.intake_id !== detail.intake_id || v.revision !== detail.revision || v.manual_decision !== true
        || v.automatic_activation !== false || v.biometric_verification_performed !== false || v.registration_status !== (decision === 'approve' ? 'verified' : 'rejected')) throw Error('Unconfirmed decision')
      setContext(null); setMessage(decision === 'approve' ? 'Manual approval recorded. The resident must sign in again.' : 'Manual rejection recorded. Account access remains restricted.'); onDecision?.(v)
    } catch { if (alive.current && epoch === generation.current) { setContext(null); setMessage('Decision unconfirmed. Reload the selected record to reconcile its status before any further action.'); } }
    finally { pending.current = false; if (alive.current) setBusy(false) }
  }
  return <section className="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4" aria-label="Basic manual registration review">
    <h3 className="text-lg font-semibold text-navy-900">OCR-assisted manual verification</h3>
    <p className="mt-2 text-sm">OCR extracts information and email OTP verifies email ownership. Authorized staff review identity and residency. Face photos are reviewed visually; no automated matching or biometric score is used.</p>
    {message && <p role="status" className="mt-3">{message}</p>}
    {context && <>
      <p className="mt-3">Masterlist check: {context.masterlist_classification}</p>
      {candidate ? <p className="break-words">Candidate record #{candidate.id}: {[candidate.first_name, candidate.middle_name, candidate.last_name, candidate.suffix].filter(Boolean).join(' ')} — birth date: {candidate.birthdate || 'Not recorded'}</p>
        : <p>No single eligible unlinked Masterlist record is available. Approval is disabled; resolve the match through the authorized process.</p>}
      <div className="my-3 flex flex-wrap gap-2">{context.evidence.map(e => <button className="oc-btn-secondary" key={e.evidence_id} disabled={busy || e.retention_state !== 'retained'} onClick={() => void viewEvidence(e)}>View authorized {e.side} evidence</button>)}</div>
      {context.manual_photo && <button className="oc-btn-secondary" disabled={busy || context.manual_photo.retention_state === 'purged'} onClick={() => void viewManualPhoto()}>View authorized manual face photo</button>}
      {context.manual_photo?.retention_state === 'purged' && <p>The face photo was removed under the retention policy. Its audit record is preserved.</p>}
      <div className="grid gap-3 md:grid-cols-2">
        {preview && <div className="rounded-lg border bg-white p-3"><img className="max-h-96 max-w-full object-contain" src={preview.url} alt={`Authorized ${preview.side} identity evidence`} /><button className="oc-btn-secondary mt-2" onClick={closeImage}>Close ID evidence</button></div>}
        {facePreview && <div className="rounded-lg border bg-white p-3"><img className="max-h-96 max-w-full object-contain" src={facePreview} alt="Authorized face photo for manual visual review" /><button className="oc-btn-secondary mt-2" onClick={closeFace}>Close face photo</button></div>}
      </div>
      <fieldset disabled={busy || context.manual_review_available !== true} className="mt-4 space-y-3"><legend className="font-semibold">Record a reasoned staff decision</legend>
        {['I reviewed the permitted identity document.', 'I verified residency under the approved barangay procedure.', 'I confirmed this applicant matches the displayed Masterlist record.'].map((label, n) => <label className="flex items-start gap-2 text-sm" key={label}><input className="mt-1 shrink-0" type="checkbox" checked={checks[n]} onChange={e => setChecks(v => v.map((x, i) => i === n ? e.target.checked : x))} />{label}</label>)}
        {context.manual_photo && <label className="flex items-start gap-2 text-sm"><input className="mt-1 shrink-0" type="checkbox" checked={faceChecked} onChange={e => setFaceChecked(e.target.checked)} />I visually reviewed the face photo alongside the ID. No automated identity decision was used.</label>}
        <label className="block">Staff decision reason (10–500 characters; omit ID numbers)<textarea className="mt-1 w-full" maxLength={500} value={reason} onChange={e => setReason(e.target.value)} /></label>
        <div className="flex flex-wrap gap-3"><button className="oc-btn-primary" disabled={!canApprove} onClick={() => void decide('approve')}>Approve basic registration</button><button className="oc-btn-secondary" disabled={!canDecide} onClick={() => void decide('reject')}>Reject registration</button></div>
      </fieldset>
      <h4 className="mt-4 font-semibold">Manual decision history</h4><ul>{context.history.map((e, n) => <li key={n}>{e.result_code} · {e.completed_at} UTC</li>)}</ul>{context.history.length === 0 && <p>No manual decision recorded.</p>}
    </>}
  </section>
}
