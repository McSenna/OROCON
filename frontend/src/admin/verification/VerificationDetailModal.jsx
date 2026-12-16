/**
 * OroConnect — verification log detail (secured preview + operational timeline).
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import api from '../../api/axios.js'
import StatusBadge from '../../components/StatusBadge.jsx'
import RiskBadge from './RiskBadge.jsx'
import RegistrationResolutionPanel from './RegistrationResolutionPanel.jsx'

function fmtWhen(iso) {
  if (!iso) return '—'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return '—'
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'full', timeStyle: 'short' }).format(d)
}

function minutesLabel(m) {
  const n = Number(m)
  if (!Number.isFinite(n) || n <= 0) return '—'
  if (n < 120) return `${Math.round(n)} min`
  const h = Math.floor(n / 60)
  const mm = Math.round(n % 60)
  return `${h}h ${mm}m`
}

function masterlistStatusLabel(status) {
  return {
    possible_match: 'Possible Match',
    no_match: 'No Existing Match',
    ambiguous_match: 'Ambiguous Match',
    already_linked: 'Existing Account Conflict',
    conflicting_identity: 'Identity Conflict',
  }[String(status || 'no_match').toLowerCase()] || 'No Existing Match'
}

export default function VerificationDetailModal({ logId, open, onClose, onUpdated }) {
  // Account actions target a user, which can own more than one submission.
  // Retain this lock when the keyed detail is replaced or closed and reopened.
  const pendingUsers = useRef(new Set())
  const pendingRegistrations = useRef(new Set())
  async function postResolution(payload) {
    const key = String(payload.verification_id)
    if (pendingRegistrations.current.has(key)) return null
    pendingRegistrations.current.add(key)
    try {
      return await api.post('/face/review/resolve-registration', payload)
    } finally {
      pendingRegistrations.current.delete(key)
    }
  }
  async function postAccountAction(path, payload) {
    const userId = String(payload.user_id)
    if (pendingUsers.current.has(userId)) return null
    pendingUsers.current.add(userId)
    try {
      return await api.post(path, payload)
    } finally {
      pendingUsers.current.delete(userId)
    }
  }
  if (!open || !logId) return null
  return <SubmissionDetail key={String(logId)} logId={logId} onClose={onClose} onUpdated={onUpdated} postResolution={postResolution} postAccountAction={postAccountAction} />
}

function SubmissionDetail({ logId, onClose, onUpdated, postResolution, postAccountAction }) {
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [row, setRow] = useState(null)
  const [registrationSubmission, setRegistrationSubmission] = useState(null)
  const [latestOcr, setLatestOcr] = useState(null)
  const [timeline, setTimeline] = useState([])
  const [reviewAudit, setReviewAudit] = useState([])
  const [imgUrl, setImgUrl] = useState('')
  const [idImgUrl, setIdImgUrl] = useState('')
  const [reviewAction, setReviewAction] = useState(null)
  const [reviewReason, setReviewReason] = useState('')
  const [reviewActionError, setReviewActionError] = useState('')
  const [reviewActionBusy, setReviewActionBusy] = useState(false)
  const [refreshKey, setRefreshKey] = useState(0)
  const active = useRef(false)
  const actionGeneration = useRef(0)
  const submitting = useRef(false)

  useEffect(() => {
    active.current = true
    return () => { active.current = false }
  }, [])

  function changeReviewAction(action) {
    actionGeneration.current += 1
    setReviewAction(action)
    setReviewReason('')
    setReviewActionError('')
    setReviewActionBusy(false)
  }

  function close() {
    active.current = false
    onClose?.()
  }

  const base = useMemo(() => {
    const u = api.defaults.baseURL || ''
    return u.replace(/\/index\.php$/i, '')
  }, [])

  useEffect(() => {
    let mounted = true
    const controller = new AbortController()
    let selfieUrl = ''
    let governmentIdUrl = ''
    const current = () => mounted && active.current

    async function load() {
      setLoading(true)
      setError('')
      setReviewAction(null)
      setReviewReason('')
      setReviewActionError('')
      setRow(null)
      setRegistrationSubmission(null)
      setLatestOcr(null)
      setTimeline([])
      setReviewAudit([])
      setImgUrl('')
      setIdImgUrl('')

      try {
        const res = await api.get(`/face/detail/${logId}`, { signal: controller.signal })
        if (!current()) return
        if (!res.data?.success) throw new Error(res.data?.message || 'Could not load log.')
        const v = res.data?.data?.verification ?? null
        if (!v || String(v.id) !== String(logId)) throw new Error('Could not load log: submission does not match.')
        const registration = res.data?.data?.registration_submission ?? null
        const ocr = res.data?.data?.latest_ocr ?? null
        const tl = Array.isArray(res.data?.data?.timeline) ? res.data.data.timeline : []
        const audit = Array.isArray(res.data?.data?.review_audit) ? res.data.data.review_audit : []
        if (!current()) return
        setRow(v)
        setRegistrationSubmission(registration)
        setLatestOcr(ocr)
        setTimeline(tl)
        setReviewAudit(audit)

        try {
          const img = await api.get(`/face/selfie/${logId}`, { responseType: 'blob', signal: controller.signal })
          if (!current()) return
          const objectUrl = URL.createObjectURL(img.data)
          selfieUrl = objectUrl
          setImgUrl(objectUrl)
        } catch {
          if (!current()) return
          setImgUrl('')
        }
        try {
          const idImage = await api.get(`/face/id-image/${logId}`, { responseType: 'blob', signal: controller.signal })
          if (!current()) return
          const objectUrl = URL.createObjectURL(idImage.data)
          governmentIdUrl = objectUrl
          setIdImgUrl(objectUrl)
        } catch {
          if (!current()) return
          setIdImgUrl('')
        }
      } catch (e) {
        if (!current()) return
        setError(e.response?.data?.message || e.message || 'Failed to load.')
      } finally {
        if (current()) setLoading(false)
      }
    }

    load()
    return () => {
      mounted = false
      controller.abort()
      if (selfieUrl) URL.revokeObjectURL(selfieUrl)
      if (governmentIdUrl) URL.revokeObjectURL(governmentIdUrl)
    }
  }, [logId, refreshKey])

  const submitAutoReview = async () => {
    if (!active.current || !row?.user_id || !reviewAction || submitting.current) return
    if (!reviewReason.trim()) {
      setReviewActionError('A reason is required.')
      return
    }
    const generation = actionGeneration.current
    const current = () => active.current && generation === actionGeneration.current
    submitting.current = true
    setReviewActionBusy(true)
    setReviewActionError('')
    try {
      const path =
        reviewAction === 'suspend'
          ? '/admin/auto-approval/suspend'
          : reviewAction === 'release'
            ? '/admin/auto-approval/release'
            : '/admin/auto-approval/reinstate'
      const payload =
        reviewAction === 'release'
          ? { user_id: row.user_id, resident_id: row.matched_resident_id, reason: reviewReason.trim() }
          : { user_id: row.user_id, reason: reviewReason.trim() }
      const res = await postAccountAction(path, payload)
      if (!current() || !res) return
      if (!res.data?.success) throw new Error(res.data?.message || 'Action failed.')
      setReviewAction(null)
      setReviewReason('')
      setRefreshKey((k) => k + 1)
    } catch (e) {
      if (current()) setReviewActionError(e.response?.data?.message || e.message || 'Action failed.')
    } finally {
      submitting.current = false
      if (current()) setReviewActionBusy(false)
    }
  }

  const conf = Number(row?.match_confidence ?? 0)

  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center sm:items-center" role="dialog" aria-modal="true">
      <button
        type="button"
        className="absolute inset-0 bg-black/60 backdrop-blur-sm"
        aria-label="Close"
        onClick={close}
      />
      <div className="relative z-10 m-4 w-full max-w-2xl overflow-hidden rounded-2xl border border-[rgba(200,146,42,0.25)] bg-[#0F2040] shadow-2xl">
        <div className="flex items-center justify-between border-b border-[rgba(200,146,42,0.15)] px-5 py-4">
          <div>
            <p className="text-xs uppercase tracking-wide text-[#8A9BB5]">Identity verification submission</p>
            <h2 className="text-lg font-semibold text-[#F0EAD6]">Operational record</h2>
          </div>
          <button
            type="button"
            onClick={close}
            className="rounded-lg px-2 py-1 text-sm text-[#8A9BB5] hover:bg-white/5 hover:text-[#F0EAD6]"
          >
            Close
          </button>
        </div>

        <div className="max-h-[80vh] space-y-4 overflow-y-auto px-5 py-4">
          {loading ? (
            <p className="text-sm text-[#8A9BB5]">Loading…</p>
          ) : error ? (
            <p className="text-sm text-red-400">{error}</p>
          ) : (
            <>
              <div className="grid gap-3 sm:grid-cols-2">
                <div className="overflow-hidden rounded-xl border border-[rgba(200,146,42,0.2)] bg-[#0A1628]">
                  <p className="border-b border-[rgba(200,146,42,0.12)] px-3 py-2 text-xs text-[#8A9BB5]">Submitted/reference selfie</p>
                  {imgUrl ? (
                    <img src={imgUrl} alt="Submitted reference identity evidence" className="mx-auto max-h-56 w-full object-contain" />
                  ) : (
                    <div className="p-8 text-center text-sm text-[#8A9BB5]">No selfie preview.</div>
                  )}
                </div>
                <div className="overflow-hidden rounded-xl border border-[rgba(200,146,42,0.2)] bg-[#0A1628]">
                  <p className="border-b border-[rgba(200,146,42,0.12)] px-3 py-2 text-xs text-[#8A9BB5]">Government ID</p>
                  {idImgUrl ? (
                    <img src={idImgUrl} alt="Government ID preview" className="mx-auto max-h-56 w-full object-contain" />
                  ) : (
                    <div className="p-8 text-center text-sm text-[#8A9BB5]">No ID image on file.</div>
                  )}
                </div>
              </div>

              <div className="grid gap-2 rounded-xl border border-[rgba(200,146,42,0.15)] bg-[#0A1628]/60 p-4 sm:grid-cols-2">
                <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Resident: </span>{row?.user_name || '—'}</p>
                <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Email: </span>{row?.user_email || '—'}</p>
                <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Government ID: </span>{row?.government_id_type || latestOcr?.id_type || '—'}</p>
                <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Address: </span>{row?.resident_address || '—'}</p>
                <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Purok: </span>{row?.resident_purok || '—'}</p>
                <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Submitted: </span>{fmtWhen(row?.created_at)}</p>
              </div>

              <div className="rounded-xl border border-[rgba(200,146,42,0.15)] bg-[#0A1628]/60 p-4">
                <p className="text-sm font-semibold text-[#F0EAD6]">Applicant-submitted registration details</p>
                <p className="mt-1 text-xs text-[#8A9BB5]">These values are the applicant’s submission and are separate from official masterlist data.</p>
                {registrationSubmission ? (
                  <div className="mt-3 grid gap-2 sm:grid-cols-2">
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Submitted name: </span>{registrationSubmission.submitted_name || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">First name: </span>{registrationSubmission.first_name || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Middle name: </span>{registrationSubmission.middle_name || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Last name: </span>{registrationSubmission.last_name || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Extension: </span>{registrationSubmission.suffix || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Email: </span>{registrationSubmission.email || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Phone: </span>{registrationSubmission.phone_number || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Birthdate: </span>{registrationSubmission.birthdate || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Place of birth: </span>{registrationSubmission.place_of_birth || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Gender: </span>{registrationSubmission.gender || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">House number: </span>{registrationSubmission.house_no || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Purok: </span>{registrationSubmission.purok || '—'}</p>
                    <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">ID number entered: </span>{registrationSubmission.submitted_id_number || '—'}</p>
                    <p className="text-sm text-[#F0EAD6] sm:col-span-2"><span className="text-[#8A9BB5]">Address: </span>{registrationSubmission.address || '—'}</p>
                  </div>
                ) : (
                  <p className="mt-3 text-sm text-[#8A9BB5]">No submitted registration snapshot is available for this older record.</p>
                )}
              </div>

              <div className="rounded-xl border border-[rgba(200,146,42,0.25)] bg-[#0A1628]/70 p-4">
                <p className="text-sm font-semibold text-[#F0EAD6]">Masterlist Match</p>
                <div className="mt-3 grid gap-2 sm:grid-cols-2">
                  <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">State: </span>{masterlistStatusLabel(row?.masterlist_match_status)}</p>
                  <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Reason: </span>{row?.masterlist_match_reason || '—'}</p>
                  {row?.masterlist_match_status === 'possible_match' ? (
                    <>
                      <p className="text-sm text-[#F0EAD6] sm:col-span-2">
                        <span className="text-[#8A9BB5]">Proposed resident: </span>
                        {[row.matched_first_name, row.matched_middle_name, row.matched_last_name, row.matched_suffix].filter(Boolean).join(' ') || '—'}
                      </p>
                      <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Birthdate: </span>{row.matched_birthdate || '—'}</p>
                      <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Purok: </span>{row.matched_purok || '—'}</p>
                      <p className="text-sm text-[#F0EAD6] sm:col-span-2"><span className="text-[#8A9BB5]">Address: </span>{row.matched_address || '—'}</p>
                      <p className="text-sm text-[#F0EAD6]"><span className="text-[#8A9BB5]">Account link: </span>{row.matched_user_id != null ? 'Linked' : 'No account'}</p>
                    </>
                  ) : null}
                </div>
                {['ambiguous_match', 'already_linked', 'conflicting_identity'].includes(row?.masterlist_match_status) ? (
                  <p className="mt-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-200">
                    Approval is blocked until the masterlist identity is resolved.
                  </p>
                ) : null}
                {['ambiguous_match', 'already_linked', 'conflicting_identity'].includes(row?.masterlist_match_status)
                  && ['pending', 'under_review', 'failed'].includes(row?.verification_status) ? (
                    <RegistrationResolutionPanel logId={logId} postResolution={postResolution} onResolved={() => {
                      setRefreshKey((n) => n + 1)
                      onUpdated?.()
                    }} />
                  ) : null}
              </div>

              <div className="rounded-xl border border-[rgba(200,146,42,0.15)] bg-[#0A1628]/60 p-4">
                <p className="text-sm font-semibold text-[#F0EAD6]">OCR extracted information</p>
                {latestOcr ? (
                  <div className="mt-3 grid gap-2 sm:grid-cols-2">
                    <p className="text-sm text-[#F0EAD6]">
                      <span className="text-[#8A9BB5]">Name: </span>
                      {latestOcr.extracted_name || '—'}
                    </p>
                    <p className="text-sm text-[#F0EAD6]">
                      <span className="text-[#8A9BB5]">ID number: </span>
                      {latestOcr.extracted_id_number || '—'}
                    </p>
                    <p className="text-sm text-[#F0EAD6]">
                      <span className="text-[#8A9BB5]">Birthdate: </span>
                      {latestOcr.extracted_birthdate || '—'}
                    </p>
                    <p className="text-sm text-[#F0EAD6]">
                      <span className="text-[#8A9BB5]">Confidence: </span>
                      {latestOcr.confidence || '—'}
                    </p>
                    <p className="text-sm text-[#F0EAD6] sm:col-span-2">
                      <span className="text-[#8A9BB5]">Address: </span>
                      {latestOcr.extracted_address || '—'}
                    </p>
                    <p className="text-xs text-[#8A9BB5] sm:col-span-2">
                      OCR suggestions are not identity proof. Review extracted fields carefully.
                    </p>
                  </div>
                ) : (
                  <p className="mt-2 text-xs text-[#8A9BB5]">No successful OCR scan linked to this resident yet.</p>
                )}
              </div>

              <div className="rounded-xl border border-[rgba(200,146,42,0.15)] bg-[#0A1628]/60 p-4">
                <p className="text-sm font-semibold text-[#F0EAD6]">Verification timeline</p>
                <ol className="mt-3 space-y-3">
                  {timeline.length === 0 ? (
                    <li className="text-xs text-[#8A9BB5]">No timeline events recorded yet.</li>
                  ) : (
                    timeline.map((t) => (
                      <li key={t.id ?? `${t.event_type}-${t.created_at}`} className="flex gap-3">
                        <div className="mt-1 h-2.5 w-2.5 shrink-0 rounded-full bg-[#C8922A]" />
                        <div>
                          <p className="text-sm font-medium text-[#F0EAD6]">{t.event_title}</p>
                          <p className="text-xs text-[#8A9BB5]">{fmtWhen(t.created_at)}</p>
                          {t.event_description ? (
                            <p className="mt-1 text-xs text-[#C8922A]/90">{t.event_description}</p>
                          ) : null}
                        </div>
                      </li>
                    ))
                  )}
                </ol>
              </div>

              <div className="rounded-xl border border-[rgba(200,146,42,0.15)] bg-[#0A1628]/60 p-4">
                <p className="text-sm font-semibold text-[#F0EAD6]">Review audit</p>
                <ol className="mt-3 space-y-3">
                  {reviewAudit.length === 0 ? (
                    <li className="text-xs text-[#8A9BB5]">No manual review actions yet.</li>
                  ) : (
                    reviewAudit.map((a) => (
                      <li key={a.id ?? `${a.action}-${a.created_at}`} className="text-sm text-[#F0EAD6]">
                        <span className="font-semibold capitalize">{String(a.action || '').replace(/_/g, ' ')}</span>
                        <span className="text-[#8A9BB5]"> · {a.admin_name || 'Staff'} · {fmtWhen(a.created_at)}</span>
                        {a.notes ? <p className="mt-1 text-xs text-[#C8922A]/90">{a.notes}</p> : null}
                      </li>
                    ))
                  )}
                </ol>
              </div>

              <div className="grid gap-3 sm:grid-cols-2">
                <div className="rounded-lg bg-[#0A1628]/80 p-3">
                  <p className="text-xs text-[#8A9BB5]">Status</p>
                  <div className="mt-2 flex flex-wrap items-center gap-2">
                    <StatusBadge status={row?.verification_status} />
                    <RiskBadge level={row?.risk_level} />
                  </div>
                </div>
                {String(row?.verification_status || '').toLowerCase() === 'auto_approved' ? (
                  <div className="rounded-lg bg-[#0A1628]/80 p-3 sm:col-span-2">
                    <p className="text-xs text-[#8A9BB5]">Automatic approval review</p>
                    <div className="mt-2 flex flex-wrap items-center gap-2">
                      <span className="text-sm text-[#F0EAD6]">Account:</span>
                      <StatusBadge status={row?.account_verification_status} />
                    </div>
                    <p className="mt-2 text-xs text-[#8A9BB5]">
                      Suspension freezes the account; the resident link and history stay intact. Unlinking is a separate authorized operation.
                    </p>
                    {reviewAction ? (
                      <div className="mt-2">
                        <label className="text-xs text-[#8A9BB5]" htmlFor="auto-review-reason">
                          {reviewAction === 'suspend'
                            ? 'Suspension reason (required)'
                            : reviewAction === 'release'
                              ? 'Release reason (required)'
                              : 'Reinstatement reason (required)'}
                        </label>
                        <textarea
                          id="auto-review-reason"
                          value={reviewReason}
                          onChange={(e) => setReviewReason(e.target.value)}
                          rows={2}
                          className="mt-1 w-full rounded-lg border border-[rgba(200,146,42,0.25)] bg-[#0A1628] px-2 py-1.5 text-sm text-[#F0EAD6]"
                        />
                        {reviewAction === 'release' ? (
                          <p className="mt-1 rounded-lg border border-amber-500/40 bg-amber-500/10 px-2 py-1.5 text-xs text-amber-200">
                            Releases the linked resident from this suspended account. The account stays
                            suspended and this does not approve any other resident.
                          </p>
                        ) : null}
                        {reviewActionError ? <p className="mt-1 text-xs text-red-400">{reviewActionError}</p> : null}
                        <div className="mt-2 flex gap-2">
                          <button
                            type="button"
                            onClick={submitAutoReview}
                            disabled={reviewActionBusy}
                            className="rounded-lg bg-[#C8922A] px-3 py-1.5 text-xs font-semibold text-[#0A1628] hover:brightness-110 disabled:opacity-60"
                          >
                            {reviewActionBusy ? 'Working…' : reviewAction === 'suspend' ? 'Confirm suspension' : reviewAction === 'release' ? 'Confirm release' : 'Confirm reinstatement'}
                          </button>
                          <button
                            type="button"
                            onClick={() => {
                              changeReviewAction(null)
                            }}
                            className="rounded-lg border border-[rgba(200,146,42,0.25)] px-3 py-1.5 text-xs text-[#8A9BB5] hover:text-[#F0EAD6]"
                          >
                            Cancel
                          </button>
                        </div>
                      </div>
                    ) : (
                      <div className="mt-2 flex flex-wrap gap-2">
                        {String(row?.account_verification_status || '').toLowerCase() === 'suspended' ? (
                          <>
                            <button
                              type="button"
                              onClick={() => {
                                changeReviewAction('reinstate')
                              }}
                              className="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"
                            >
                              Reinstate…
                            </button>
                            {row?.matched_resident_id ? (
                              <button
                                type="button"
                                onClick={() => {
                                  changeReviewAction('release')
                                }}
                                className="rounded-lg border border-red-400/60 px-3 py-1.5 text-xs font-semibold text-red-300 hover:bg-red-500/10"
                              >
                                Release disputed link…
                              </button>
                            ) : null}
                          </>
                        ) : (
                          <button
                            type="button"
                            onClick={() => {
                              changeReviewAction('suspend')
                            }}
                            className="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-700"
                          >
                            Suspend…
                          </button>
                        )}
                      </div>
                    )}
                  </div>
                ) : null}
                <div className="rounded-lg bg-[#0A1628]/80 p-3">
                  <p className="text-xs text-[#8A9BB5]">Face assessment</p>
                  <p className="mt-2 text-lg font-semibold tabular-nums text-[#F0EAD6]">{conf > 0 ? `${conf}%` : 'Not assessed'}</p>
                  <div className="mt-2 h-2 w-full overflow-hidden rounded-full bg-[#0F2040]">
                    <div
                      className={[
                        'h-2 rounded-full',
                        conf >= 90 ? 'bg-emerald-500' : conf >= 80 ? 'bg-amber-500' : 'bg-red-500',
                      ].join(' ')}
                      style={{ width: `${Math.min(100, Math.max(0, conf))}%` }}
                    />
                  </div>
                </div>
                <div className="rounded-lg bg-[#0A1628]/80 p-3">
                  <p className="text-xs text-[#8A9BB5]">Failure reason</p>
                  <p className="mt-2 text-sm text-[#F0EAD6]">{row?.failure_reason || '—'}</p>
                </div>
                <div className="rounded-lg bg-[#0A1628]/80 p-3">
                  <p className="text-xs text-[#8A9BB5]">Capture check</p>
                  <p className="mt-2 text-sm text-[#F0EAD6]">
                    {Number(row?.liveness_passed) === 1 ? 'User completed (not biometric proof)' : 'Not indicated'}
                  </p>
                </div>
                <div className="rounded-lg bg-[#0A1628]/80 p-3 sm:col-span-2">
                  <p className="text-xs text-[#8A9BB5]">Operational notes</p>
                  <p className="mt-2 whitespace-pre-wrap text-sm text-[#F0EAD6]">{row?.verification_notes || '—'}</p>
                </div>
                <div className="rounded-lg bg-[#0A1628]/80 p-3 sm:col-span-2">
                  <p className="text-xs text-[#8A9BB5]">Manual review</p>
                  <div className="mt-2 grid gap-2 sm:grid-cols-2">
                    <p className="text-sm text-[#F0EAD6]">
                      <span className="text-[#8A9BB5]">Reviewer: </span>
                      {row?.reviewer_name || '—'}
                    </p>
                    <p className="text-sm text-[#F0EAD6]">
                      <span className="text-[#8A9BB5]">Reviewed at: </span>
                      {fmtWhen(row?.reviewed_at)}
                    </p>
                    <p className="text-sm text-[#F0EAD6] sm:col-span-2">
                      <span className="text-[#8A9BB5]">Review notes: </span>
                      {row?.review_notes || '—'}
                    </p>
                    <p className="text-sm text-[#F0EAD6] sm:col-span-2">
                      <span className="text-[#8A9BB5]">Turnaround: </span>
                      {minutesLabel(row?.approval_turnaround_minutes)}
                    </p>
                  </div>
                </div>
              </div>
            </>
          )}
        </div>

        <div className="border-t border-[rgba(200,146,42,0.12)] px-5 py-3 text-xs text-[#8A9BB5]">
          Secured preview endpoint (admin-authenticated):{' '}
          <span className="font-mono text-[#C8922A]/90">{base}/face/selfie/{logId}</span>
        </div>
      </div>
    </div>
  )
}
