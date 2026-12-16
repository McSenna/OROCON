/**
 * OroConnect — confirmation dialogs for manual verification review actions.
 */
import { useEffect, useRef, useState } from 'react'
import api from '../../api/axios.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

export function VerificationReviewDialogs(props) {
  // Keep the submission lock across close/reopen and approve/reject switches.
  const pending = useRef(new Set())
  async function postDecision(path, body) {
    const id = String(body.verification_id)
    if (pending.current.has(id)) return null
    pending.current.add(id)
    try {
      return await api.post(path, body)
    } finally {
      pending.current.delete(id)
    }
  }
  if (!props.open || !props.verificationId) return null
  return <ReviewDialog key={`${props.verificationId}:${props.mode}`} {...props} postDecision={postDecision} />
}

function ReviewDialog({ mode, verificationId, approvalBlocked = false, onClose, onSuccess, postDecision }) {
  const [notes, setNotes] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const active = useRef(false)
  const submitting = useRef(false)

  useEffect(() => {
    active.current = true
    return () => { active.current = false }
  }, [])

  function close() {
    active.current = false
    onClose?.()
  }

  const title = mode === 'approve' ? 'Approve verification' : 'Reject verification'
  const isReject = mode === 'reject'
  const isApprovalBlocked = !isReject && approvalBlocked

  async function submit() {
    if (!active.current || submitting.current || isApprovalBlocked) return
    if (isReject && notes.trim() === '') {
      setError('Review notes are required for rejection.')
      return
    }
    submitting.current = true
    setBusy(true)
    setError('')
    try {
      const path = isReject ? '/face/review/reject' : '/face/review/approve'
      const body = isReject
        ? { verification_id: verificationId, review_notes: notes.trim() }
        : { verification_id: verificationId, review_notes: notes.trim() || undefined }
      const res = await postDecision(path, body)
      if (!active.current || !res) return
      if (!res.data?.success) throw new Error(res.data?.message || 'Action failed.')
      onSuccess?.({ verificationId, mode })
      if (active.current) close()
    } catch (e) {
      if (active.current) setError(errMsg(e))
    } finally {
      submitting.current = false
      if (active.current) setBusy(false)
    }
  }

  return (
    <div className="fixed inset-0 z-[60] flex items-end justify-center sm:items-center" role="dialog" aria-modal="true">
      <button type="button" className="absolute inset-0 bg-black/60 backdrop-blur-sm" aria-label="Close" onClick={close} />
      <div className="relative z-10 m-4 w-full max-w-md overflow-hidden rounded-2xl border border-[rgba(200,146,42,0.25)] bg-[#0F2040] shadow-2xl">
        <div className="border-b border-[rgba(200,146,42,0.15)] px-5 py-4">
          <p className="text-xs uppercase tracking-wide text-[#8A9BB5]">Manual review</p>
          <h3 className="text-lg font-semibold text-[#F0EAD6]">{title}</h3>
          <p className="mt-1 text-xs text-[#8A9BB5]">Record #{verificationId}</p>
        </div>
        <div className="space-y-3 px-5 py-4">
          {error ? <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-200">{error}</div> : null}
          {isApprovalBlocked ? (
            <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-sm text-amber-200">
              Resolve the masterlist identity before approving this account.
            </div>
          ) : null}
          <label className="block text-sm text-[#8A9BB5]">
            {isReject ? 'Review notes (required)' : 'Review notes (optional)'}
            <textarea
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              rows={4}
              className="mt-2 w-full rounded-xl border border-[rgba(200,146,42,0.2)] bg-[#0A1628] px-3 py-2 text-sm text-[#F0EAD6] outline-none focus:border-[#C8922A]"
              placeholder={isReject ? 'Explain the rejection for the audit trail…' : 'Optional context for approvers…'}
            />
          </label>
        </div>
        <div className="flex items-center justify-end gap-2 border-t border-[rgba(200,146,42,0.12)] px-5 py-3">
          <button
            type="button"
            onClick={close}
            className="rounded-lg px-4 py-2 text-sm font-medium text-[#8A9BB5] hover:bg-white/5"
            disabled={busy}
          >
            Cancel
          </button>
          <button
            type="button"
            onClick={() => void submit()}
            disabled={busy || isApprovalBlocked}
            className={
              isReject
                ? 'rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-500 disabled:opacity-60'
                : 'rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-500 disabled:opacity-60'
            }
          >
            {busy ? 'Saving…' : isReject ? 'Reject' : 'Approve'}
          </button>
        </div>
      </div>
    </div>
  )
}
