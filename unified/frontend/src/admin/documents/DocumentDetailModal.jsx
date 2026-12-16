import { useState } from 'react'
import { Alert } from '../../components/Alert.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import DocumentStatusHistory from './DocumentStatusHistory.jsx'

function fmt(value) {
  if (!value) return '—'
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return '—'
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(d)
}

export default function DocumentDetailModal(props) {
  if (!props.open || !props.request) return null
  return <DocumentDetail key={`${props.request.id}:${props.request.status}`} {...props} />
}

function DocumentDetail({ open, request, processing, actionError, previewLoading, previewError, pdfLoading, pdfError, onClose, onAction, onPreview, onPdfPreview, onPdfPrint, onRetainedPdfReview }) {
  const [notes, setNotes] = useState(request?.admin_notes || '')
  const [currentStatus, setCurrentStatus] = useState(request.status)
  const policyRestricted = request.document_actions_available === false
  const staleStatus = currentStatus !== request.status || policyRestricted

  if (!open || !request) return null

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-navy-950/60 p-4">
      <div className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl border border-slate-200 bg-white p-5 shadow-xl">
        <a className="underline" href={`/document-finance?request_id=${request.id}`}>Review requester requirements and payment records for this request</a>
        <div className="flex items-start justify-between gap-3">
          <div>
            <h3 className="text-base font-bold text-navy-900">Request Details</h3>
            <p className="text-xs text-slate-500">Request #{request.id}</p>
          </div>
          <StatusBadge status={currentStatus} />
        </div>
        {policyRestricted && <p role="status" className="mt-3 text-sm">An approved document policy is required for decisions and generation. This existing request remains available for review.</p>}
        <dl className="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
          <div>
            <dt className="text-xs font-medium text-slate-500">Resident</dt>
            <dd className="mt-0.5 font-medium text-navy-900">{request.resident_name || request.user_name || 'Unknown Resident'}</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-slate-500">Email</dt>
            <dd className="mt-0.5 text-navy-900">{request.user_email || '—'}</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-slate-500">Phone</dt>
            <dd className="mt-0.5 text-navy-900">{request.user_phone || '—'}</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-slate-500">Document type</dt>
            <dd className="mt-0.5 text-navy-900">{request.document_type}</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-slate-500">Requested</dt>
            <dd className="mt-0.5 text-navy-900">{fmt(request.created_at)}</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-slate-500">Source</dt>
            <dd className="mt-0.5 text-navy-900">{request.request_source === 'walk_in' ? 'Walk-in' : 'Online'}</dd>
          </div>
          <div>
            <dt className="text-xs font-medium text-slate-500">Processed</dt>
            <dd className="mt-0.5 text-navy-900">{fmt(request.processed_at)}</dd>
          </div>
          <div className="sm:col-span-2">
            <dt className="text-xs font-medium text-slate-500">Purpose</dt>
            <dd className="mt-0.5 whitespace-pre-wrap text-navy-900">{request.purpose}</dd>
          </div>
          {request.document_type?.toLowerCase() === 'barangay business clearance' && request.business_application_type ? (
            <div className="sm:col-span-2 rounded-lg border border-slate-200 bg-slate-50 p-3">
              <dt className="text-xs font-semibold uppercase tracking-wide text-slate-500">Business Information</dt>
              <dd className="mt-2 grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
                <span><strong>Application Type:</strong> {request.business_application_type}</span>
                <span><strong>Business Name:</strong> {request.business_name}</span>
                <span><strong>Business Location:</strong> {request.business_location}</span>
                <span><strong>Owner / Manager:</strong> {request.owner_manager}</span>
                <span className="sm:col-span-2"><strong>Postal Address:</strong> {request.postal_address}</span>
              </dd>
            </div>
          ) : null}
        </dl>
        {request.automatic_approval_required && <p className="mt-3 text-sm">Eligible requests are approved by the server. Pending requests need the recorded eligibility issue resolved; approval does not issue or release a document.</p>}
        {request.applicant_information && <dl className="mt-3 grid grid-cols-2 gap-2 text-sm" aria-label="Saved applicant information">
          {Object.entries(request.applicant_information).filter(([key]) => !['masterlist_status', 'verification_status'].includes(key)).map(([key, value]) => <div key={key}><dt>{key.replaceAll('_', ' ')}</dt><dd>{value || 'Not recorded'}</dd></div>)}
        </dl>}
        <DocumentStatusHistory requestId={request.id} initialStatus={request.status} onCurrentStatus={setCurrentStatus} />
        {actionError ? <Alert tone="error" className="mt-4">{actionError}</Alert> : null}
        {previewError ? <Alert tone="error" className="mt-4">{previewError}</Alert> : null}
        {pdfError ? <Alert tone="error" className="mt-4">{pdfError}</Alert> : null}
        <label className="mt-4 block text-sm font-medium text-navy-900">
          Admin Notes
          <textarea
            className="oc-input mt-1"
            value={notes}
            onChange={(e) => setNotes(e.target.value)}
            rows={4}
            maxLength={5000}
            disabled={processing}
          />
        </label>
        <div className="mt-4 flex flex-wrap gap-2">
          {onRetainedPdfReview && <button type="button" className="oc-btn-primary" disabled={processing || policyRestricted} onClick={onRetainedPdfReview}>Review populated PDF</button>}
          {request.document_type?.toLowerCase() === 'barangay clearance' && request.resident_id ? (
            <button
              type="button"
              onClick={onPreview}
              className="rounded-lg border border-blue-600/50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50 disabled:opacity-50"
              disabled={processing || policyRestricted || previewLoading || !onPreview}
            >
              {previewLoading ? 'Generating…' : 'Generate / Preview Clearance'}
            </button>
          ) : null}
          {!onRetainedPdfReview && ['barangay clearance', 'certification', 'barangay certification', 'certificate of indigency', 'barangay business clearance'].includes(request.document_type?.toLowerCase()) && request.resident_id ? (
            <>
              <button
                type="button"
                onClick={onPdfPreview}
                className="rounded-lg border border-navy-700/50 px-3 py-2 text-xs font-semibold text-navy-800 hover:bg-slate-50 disabled:opacity-50"
                disabled={processing || policyRestricted || pdfLoading || !onPdfPreview}
              >
                {pdfLoading ? 'Generating PDF…' : 'Preview PDF'}
              </button>
              <button
                type="button"
                onClick={onPdfPrint}
                className="rounded-lg bg-navy-800 px-3 py-2 text-xs font-semibold text-white hover:bg-navy-900 disabled:opacity-50"
                disabled={processing || policyRestricted || pdfLoading || !onPdfPrint}
              >
                Print
              </button>
            </>
          ) : null}
          {String(request.status ?? '').toLowerCase() === 'pending' ? (
            <>
              <button
                type="button"
                onClick={() => onAction('status', 'in_progress', notes)}
                className="rounded-lg border border-brand-600/50 px-3 py-2 text-xs font-semibold text-brand-700 hover:bg-brand-50 disabled:opacity-50"
                disabled={processing || staleStatus}
              >
                Mark In Progress
              </button>
              {!request.automatic_approval_required && <button
                type="button"
                onClick={() => onAction('approve', '', notes)}
                className="rounded-lg bg-brand-600 px-3 py-2 text-xs font-semibold text-white hover:bg-brand-700 disabled:opacity-50"
                disabled={processing || staleStatus}
              >
                Approve
              </button>}
              <button
                type="button"
                onClick={() => onAction('reject', '', notes)}
                className="rounded-lg bg-red-600 px-3 py-2 text-xs font-semibold text-white hover:bg-red-500 disabled:opacity-50"
                disabled={processing || staleStatus}
              >
                Reject
              </button>
            </>
          ) : null}
          {['approved', 'in_progress'].includes(String(request.status ?? '').toLowerCase()) ? (
            <button
              type="button"
              onClick={() => onAction('status', 'ready_for_pickup', notes)}
              className="rounded-lg border border-green-600/50 px-3 py-2 text-xs font-semibold text-green-700 hover:bg-green-50 disabled:opacity-50"
              disabled={processing || staleStatus}
            >
              Mark Ready for Pickup
            </button>
          ) : null}
          {String(request.status ?? '').toLowerCase() === 'ready_for_pickup' ? (
            <button
              type="button"
              onClick={() => onAction('status', 'released', notes)}
              className="rounded-lg border border-green-600/50 px-3 py-2 text-xs font-semibold text-green-700 hover:bg-green-50 disabled:opacity-50"
              disabled={processing || staleStatus}
            >
              Mark Released
            </button>
          ) : null}
          <button
            type="button"
            onClick={onClose}
            className="ml-auto rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-navy-800 hover:bg-slate-50"
          >
            Close
          </button>
        </div>
      </div>
    </div>
  )
}
