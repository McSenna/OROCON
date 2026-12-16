import { useEffect, useRef, useState } from 'react'
import { FiUserCheck } from 'react-icons/fi'
import api from '../api/axios.js'
import { useIdentityPolicyRestriction } from '../components/IdentityPolicyContext.jsx'
import BasicRegistrationReview from './BasicRegistrationReview.jsx'

/** Same session/CSRF transport. Manual fallback records a reasoned task outcome;
 * there is no approve/activate control or raw biometric image/score display.
 */
export default function RegistrationIntakeReview() {
  const identityRestricted = useIdentityPolicyRestriction()
  const [queue, setQueue] = useState([]), [detail, setDetail] = useState(null), [kyc, setKyc] = useState(null)
  const [queueState, setQueueState] = useState('loading'), [queueRevision, setQueueRevision] = useState(0)
  const [selected, setSelected] = useState(''), [message, setMessage] = useState(''), [busy, setBusy] = useState(false)
  const [outcome, setOutcome] = useState('additional_evidence_required'), [reason, setReason] = useState('uncertain_evidence')
  const generation = useRef(0), pending = useRef(false), controller = useRef(null)
  const [targets, setTargets] = useState([]), [sides, setSides] = useState([]), [instruction, setInstruction] = useState('')
  useEffect(() => {
    if (identityRestricted) return undefined
    const abort = new AbortController()
    setQueueState('loading'); setQueue([])
    void api.get('/admin/registration-intake/queue', { signal: abort.signal }).then(r => {
      if (abort.signal.aborted) return
      const items = r.data?.data
      if (r.data?.success !== true || !Array.isArray(items) || !items.every(item => item && /^[a-f0-9]{32}$/.test(item.intake_id)
        && typeof item.registration_status === 'string' && item.registration_status.trim().length > 0)) throw Error('Unconfirmed queue')
      setQueue(items); setQueueState('ready')
    }).catch(() => { if (!abort.signal.aborted) setQueueState('error') })
    return () => { generation.current++; abort.abort(); controller.current?.abort() }
  }, [identityRestricted, queueRevision])
  async function load(id) {
    if (identityRestricted || pending.current || !/^[a-f0-9]{32}$/.test(id)) return
    controller.current?.abort(); const abort = new AbortController(); controller.current = abort
    const epoch = ++generation.current; setSelected(id); setDetail(null); setKyc(null); setMessage(''); setTargets([]); setSides([]); setInstruction('')
    try {
      const r = await api.get('/admin/registration-intake/detail', { params: { intake_id: id }, signal: abort.signal })
      if (epoch !== generation.current || abort.signal.aborted) return
      if (r.data.success !== true || r.data.data.intake_id !== id) throw Error('Unbound intake')
      setDetail(r.data.data)
      if (r.data.data.biometric_status === 'not_required') return
      try {
        const k = await api.get('/admin/registration-intake/kyc-detail', { params: { intake_id: id }, signal: abort.signal })
        if (epoch === generation.current && !abort.signal.aborted && k.data.success === true) setKyc(k.data.data)
      } catch { if (epoch === generation.current && !abort.signal.aborted) setMessage('Trusted KYC review unavailable. No biometric result assumed.') }
    } catch { if (epoch === generation.current && !abort.signal.aborted) setMessage('Intake detail unavailable. Do not act on an earlier selection.') }
  }
  const canRecord = !identityRestricted && !busy && detail?.registration_status === 'pending' && kyc?.state === 'manual_review_required'
    && /^[a-f0-9]{32}$/.test(kyc?.attempt_id || '') && Number.isSafeInteger(kyc?.attempt_version)
  async function record() {
    if (!canRecord || pending.current) return
    pending.current = true; setBusy(true); const epoch = generation.current
    try {
      const r = await api.post('/admin/registration-intake/kyc-review', { attempt_id: kyc.attempt_id, expected_version: kyc.attempt_version, outcome, reason })
      if (epoch !== generation.current) return
      if (r.data.success !== true || r.data.data.automatic_activation !== false || r.data.data.state !== 'manual_review_pending') throw Error('Unconfirmed review')
      setKyc(v => ({ ...v, state: 'manual_review_pending' })); setMessage('Manual-review task recorded. Account remains pending; no identity approval was granted.')
    } catch { if (epoch === generation.current) { setKyc(null); setMessage('Review operation unconfirmed. Reload the selected record; do not resubmit automatically.') } }
    finally { pending.current = false; setBusy(false) }
  }
  async function requestCorrection() {
    if (identityRestricted || pending.current || busy || detail?.registration_status !== 'pending' || !['awaiting_biometrics', 'admin_review'].includes(detail.workflow_state)
      || !Number.isSafeInteger(detail.revision) || targets.length + sides.length < 1 || !instruction.trim()) return
    pending.current = true; setBusy(true); const epoch = generation.current
    try {
      const bytes = new Uint8Array(16); crypto.getRandomValues(bytes)
      const key = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('')
      const r = await api.post('/admin/registration-intake/correction', { intake_id: selected, revision: detail.revision, request_id: key, fields: targets, sides, instruction })
      if (epoch !== generation.current) return
      if (r.data.success !== true || r.data.data.automatic_activation !== false || r.data.data.workflow_state !== 'correction_requested') throw Error('Unconfirmed correction')
      setDetail(v => ({ ...v, workflow_state: 'correction_requested' })); setMessage('Scoped corrections requested on the same account. Original evidence is preserved; fresh verification is required.')
    } catch { if (epoch === generation.current) { setDetail(null); setMessage('Correction request unconfirmed. Reload the selected intake before another action.') } }
    finally { pending.current = false; setBusy(false) }
  }
  return <section className="oc-workflow space-y-4 rounded-xl border border-slate-200 bg-white p-4"><header className="flex min-w-0 items-center gap-3"><span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900" aria-hidden><FiUserCheck className="h-6 w-6" /></span><h1 className="min-w-0 text-xl font-bold tracking-tight text-navy-900 sm:text-2xl">Registration intake review</h1></header>
    <p>OCR assists information extraction. Authorized staff verify identity and residency under the approved requirements. Optional facial comparison does not approve an applicant.</p>
    {message && <p role="status">{message}</p>}
    {!identityRestricted && <section className="rounded-xl border border-slate-200 bg-slate-50 p-4" aria-label="Registration queue status">
      <div className="flex flex-wrap items-center justify-between gap-3"><h2 className="text-lg font-semibold text-navy-900">Registration submissions</h2><button type="button" className="oc-btn-secondary" disabled={queueState === 'loading'} onClick={() => setQueueRevision(v => v + 1)}>Refresh registration queue</button></div>
      {queueState === 'loading' && <p role="status" className="mt-3 text-sm text-slate-600">Loading registration submissions…</p>}
      {queueState === 'ready' && queue.length === 0 && <p role="status" className="mt-3 text-sm text-slate-600">No registration submissions are available for this review queue.</p>}
      {queueState === 'error' && <p role="alert" className="mt-3 text-sm text-red-700">Registration queue unavailable. No status assumed. Refresh the queue to try again.</p>}
    </section>}
    {identityRestricted && <section className="overflow-x-auto"><h2 className="text-lg font-semibold">Registration submissions</h2><table><thead><tr>{['Submission', 'Registration status', 'OTP status', 'Verification progress', 'Review'].map(label => <th key={label}>{label}</th>)}</tr></thead><tbody><tr><td colSpan={5}>Submissions are restricted pending institutional authorization. No records were queried.</td></tr></tbody></table></section>}
    <ul className="grid gap-3 sm:grid-cols-2">{queue.map(item => <li className="min-w-0 rounded-xl border border-slate-200 bg-slate-50 p-3" key={item.intake_id}><button className="oc-btn-secondary max-w-full break-all text-left" disabled={busy} onClick={() => void load(item.intake_id)}>Review intake {item.intake_id}</button><p className="mt-2 text-sm text-slate-600">Account status: {item.registration_status}</p><p className="mt-1 text-xs text-slate-500">Approval method: {item.approval_method === 'auto_approved' ? 'Automatic' : item.approval_method === 'manually_approved' ? 'Manual' : item.approval_method === 'manually_rejected' ? 'Rejected' : 'Pending manual review'}</p></li>)}</ul>
    {selected && <button className="oc-btn-secondary" disabled={busy} onClick={() => void load(selected)}>Reload selected record</button>}
    {(detail || identityRestricted) && <section><h2>Submission review</h2><dl className="grid gap-3 sm:grid-cols-2"><div><dt>Account approval status</dt><dd>{detail?.registration_status || 'Unavailable pending authorization'}</dd></div><div><dt>Registration workflow</dt><dd>{detail?.workflow_state || 'Unavailable pending authorization'}</dd></div><div><dt>Gmail OTP status</dt><dd>{detail?.email_verified === true ? 'Verified' : detail?.email_verified === false ? 'Not verified' : 'Not available for this view'}</dd></div><div><dt>Identity and residency checks</dt><dd>{identityRestricted ? 'Locked pending authorization' : 'Inspect the selected submission and trusted review history'}</dd></div></dl>
      {(detail?.revisions || []).map(r => <section className="mt-5 rounded-xl border border-slate-200 p-4" key={r.revision}><h3 className="mb-3 text-lg font-semibold text-navy-900">Revision {r.revision}</h3><dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{Object.entries(r.details).map(([key, value]) => <div className="min-w-0 rounded-lg bg-slate-50 p-3" key={key}><dt className="text-xs font-semibold uppercase tracking-wide text-slate-500">{key.replace(/_/g, ' ')}</dt><dd className="mt-1 break-words text-sm text-navy-900">{value == null || value === '' ? 'Not provided' : String(value)}</dd></div>)}</dl></section>)}
      {!identityRestricted && detail && <BasicRegistrationReview key={`${detail.intake_id}:${detail.revision}`} detail={detail} onDecision={v => { setDetail(d => ({ ...d, registration_status: v.registration_status, workflow_state: v.workflow_state })); setQueue(q => q.filter(i => i.intake_id !== v.intake_id)) }} />}
      {detail?.biometric_status === 'not_required' ? <p>Manual identity and residency review. Facial comparison is not required.</p> : <>
      <p>KYC: {kyc?.state || 'Not available'}{kyc?.reason_code ? `; ${kyc.reason_code}` : ''}</p>
      <ol>{kyc?.history?.map((e, i) => <li key={i}>{e.event_code}</li>)}</ol>
      <label>Review task <select disabled={!canRecord} value={outcome} onChange={e => setOutcome(e.target.value)}>
        <option value="additional_evidence_required">Additional evidence required</option><option value="in_person_review_pending">In-person review pending</option><option value="unable_to_assess">Unable to assess</option>
      </select></label>
      <label>Review reason <select disabled={!canRecord} value={reason} onChange={e => setReason(e.target.value)}>
        <option value="uncertain_evidence">Uncertain evidence</option><option value="provider_not_configured">Provider not configured</option><option value="accessibility_assistance">Accessibility assistance</option><option value="profile_not_approved">Profile not approved</option>
      </select></label>
      <button disabled={!canRecord} onClick={() => void record()}>Record manual-review task</button>
      </>}
      <fieldset disabled={identityRestricted || busy || detail?.registration_status !== 'pending' || !['awaiting_biometrics', 'admin_review'].includes(detail?.workflow_state)}><legend>Request scoped applicant corrections</legend>
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{['first_name', 'middle_name', 'last_name', 'suffix', 'birthdate', 'place_of_birth', 'gender', 'house_no', 'address', 'purok', 'id_number'].map(field => <label key={field}>
          <input type="checkbox" checked={targets.includes(field)} onChange={e => setTargets(v => e.target.checked ? [...v, field] : v.filter(x => x !== field))} />{field}</label>)}
        {['front', 'back'].map(side => <label key={side}><input type="checkbox" checked={sides.includes(side)} onChange={e => setSides(v => e.target.checked ? [...v, side] : v.filter(x => x !== side))} />Replace {side} (server checks approved profile)</label>)}
        </div><label>Correction instruction (no ID number or sensitive evidence)<textarea maxLength={500} value={instruction} onChange={e => setInstruction(e.target.value)} /></label>
        <button disabled={!instruction.trim() || targets.length + sides.length === 0} onClick={() => void requestCorrection()}>Request same-account corrections</button>
      </fieldset>
    </section>}
  </section>
}
