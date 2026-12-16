import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { FiDownload, FiGift } from 'react-icons/fi'
import api from '../../api/axios.js'
import { Alert } from '../../components/Alert.jsx'
import Button from '../../components/Button.jsx'
import Modal from '../../components/Modal.jsx'
import PaymentStatusBadge from './PaymentStatusBadge.jsx'
import { apiError, formatCentavos, formatFee, formatWhen } from './paymentFormat.js'

const operation = () => crypto.randomUUID().replaceAll('-', '')

function Field({ label, children }) {
  return <div><dt className="text-slate-500">{label}</dt><dd className="font-medium text-navy-900">{children}</dd></div>
}

/** Why the existing cashier path would refuse right now (server rechecks all of these). */
function blockers(summary) {
  const out = []
  if (!summary.cashier_enabled) out.push('Internal cashier collection is not enabled by approved configuration.')
  else if (!summary.can_record_cash) out.push('This account does not have cashier and receipt permissions.')
  if (summary.request_status !== 'ready_for_pickup') out.push(`The document is ${String(summary.request_status).replaceAll('_', ' ')}; cash is recorded when it is ready for pickup.`)
  if (summary.requester_outcome !== 'verified') out.push('The requester has not been verified for this request.')
  return out
}

/**
 * Details for one transaction row. Live finance state comes from the existing
 * GET /services/request-summary; cash is recorded only through the existing
 * POST /admin/services/cash-payments with the request's SAVED amount due.
 */
export default function PaymentDetailsModal({ row, blocked, onClose, onRecorded, onUncertain }) {
  // The parent remounts this modal per row (key), so state starts fresh.
  const [summary, setSummary] = useState(null)
  const [loaded, setLoaded] = useState(false)
  const [error, setError] = useState('')
  const [confirming, setConfirming] = useState(false)
  const [busy, setBusy] = useState(false)
  const requestId = row?.request_id

  useEffect(() => {
    if (!requestId) return undefined
    let live = true
    api.get('/services/request-summary', { params: { request_id: requestId } })
      .then((r) => { if (live) setSummary(r.data?.data ?? null) })
      .catch((e) => { if (live) setError(apiError(e, 'Could not load this request’s finance state. No values assumed.')) })
      .finally(() => { if (live) setLoaded(true) })
    return () => { live = false }
  }, [requestId])
  const loading = Boolean(requestId) && !loaded

  const recordCash = async () => {
    if (!summary || busy || blocked) return
    setBusy(true); setError('')
    try {
      const response = await api.post('/admin/services/cash-payments', {
        request_id: row.request_id, amount_received_centavos: summary.amount_centavos, cash_received_confirmed: true, operation_id: operation(),
      })
      setConfirming(false)
      onRecorded(response.data?.data?.receipt)
    } catch (e) {
      setConfirming(false)
      if (!e.response || e.response.status >= 500) onUncertain()
      else setError(apiError(e, 'Payment was not recorded.'))
    } finally { setBusy(false) }
  }

  const download = async (receipt) => {
    try {
      const r = await api.get('/services/receipt-pdf', { params: { receipt_id: receipt.id }, responseType: 'blob' })
      const url = URL.createObjectURL(r.data), link = document.createElement('a')
      link.href = url; link.download = `oroconnect-payment-${receipt.id}.pdf`; link.click(); URL.revokeObjectURL(url)
    } catch (e) { setError(apiError(e, 'Payment record PDF is unavailable.')) }
  }

  const status = row?.payment_status
  const receipt = summary?.receipt
  const canRecord = summary && status === 'unpaid' && summary.amount_centavos > 0 && !receipt && blockers(summary).length === 0

  return (
    <>
      <Modal
        open={Boolean(row)}
        wide
        title="Transaction details"
        subtitle={row ? `${row.reference}${row.receipt_number ? ` · ${row.receipt_number}` : ''}` : ''}
        onClose={busy ? () => {} : onClose}
        footer={row ? (
          <>
            {receipt ? <Button variant="secondary" onClick={() => void download(receipt)}><FiDownload aria-hidden /> Download payment record</Button> : null}
            {canRecord ? <Button variant="primary" disabled={busy || blocked} onClick={() => setConfirming(true)}>Confirm cash received</Button> : null}
            <Button variant="ghost" onClick={onClose} disabled={busy}>Close</Button>
          </>
        ) : null}
      >
        {row ? (
          <div className="space-y-5">
            <Alert>{error}</Alert>
            <dl className="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
              <Field label="Transaction ID"><span className="font-mono">{row.reference}</span></Field>
              <Field label="Payment status"><PaymentStatusBadge status={status} /></Field>
              <Field label="Resident">{row.resident_name || (row.resident_id ? `Resident #${row.resident_id}` : 'Unlinked requester')}</Field>
              <Field label="Resident record">{row.resident_id ? `#${row.resident_id}` : '—'}</Field>
              <Field label="Service requested">{row.document_type}</Field>
              <Field label="Official fee (saved)">{formatFee(row.saved_fee_centavos)}</Field>
              <Field label="Request status">{String(row.release_status).replaceAll('_', ' ')}</Field>
              <Field label="Transaction date">{formatWhen(row.request_created_at)}</Field>
              <Field label="Processed by">{row.staff_name || '—'}</Field>
              <Field label="Requester check">{loading ? 'Loading…' : summary ? String(summary.requester_outcome).replaceAll('_', ' ') : '—'}</Field>
            </dl>

            {status === 'free' ? (
              <div className="flex items-center gap-3 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-semibold text-blue-800">
                <FiGift className="h-5 w-5 shrink-0" aria-hidden /> FREE SERVICE – No payment required.
              </div>
            ) : null}

            {status === 'unknown' ? (
              <Alert tone="warning">No approved fee was saved for this request. No amount is assumed; escalate for fee review before release.</Alert>
            ) : null}

            {['paid', 'refunded', 'voided'].includes(status) ? (
              <section className={`rounded-lg border p-4 ${status === 'paid' ? 'border-green-200 bg-green-50/60' : 'border-amber-200 bg-amber-50/60'}`} aria-label="Payment confirmation">
                <h4 className={`text-sm font-bold ${status === 'paid' ? 'text-green-800' : 'text-amber-800'}`}>Payment confirmation</h4>
                <dl className="mt-2 grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                  <Field label="Amount recorded">{formatCentavos(row.recorded_amount_centavos)}</Field>
                  <Field label="Payment method">{receipt ? `${receipt.payment_method}${receipt.payment_location ? ` · ${receipt.payment_location}` : ''}` : loading ? 'Loading…' : '—'}</Field>
                  <Field label="Recorded at">{formatWhen(row.payment_recorded_at)}</Field>
                  <Field label="Recorded by">{row.staff_name || '—'}</Field>
                  <Field label="Payment record no.">{row.receipt_number || '—'}</Field>
                  {row.reversal_kind ? <Field label="Reversal">{`${row.reversal_kind} · ${String(row.reversal_reason).replaceAll('_', ' ')} · ${formatWhen(row.reversal_recorded_at)}`}</Field> : null}
                </dl>
                <p className="mt-2 text-xs text-slate-500">Payment records are internal digital records, not official tax receipts.</p>
              </section>
            ) : null}

            {status === 'unpaid' ? (
              <section className="rounded-lg border border-red-200 bg-red-50/50 p-4" aria-label="Collect payment">
                <h4 className="text-sm font-bold text-red-800">Awaiting payment of {formatFee(row.saved_fee_centavos)} at pickup</h4>
                <p className="mt-1 text-xs text-slate-600">The amount is the fee saved when the request was submitted. It cannot be changed here.</p>
                {summary && !canRecord ? (
                  <div className="mt-3 text-sm text-slate-700">
                    <p className="font-semibold">Cash cannot be confirmed yet:</p>
                    <ul className="mt-1 list-disc pl-5">{blockers(summary).map((b) => <li key={b}>{b}</li>)}</ul>
                    <Link className="mt-2 inline-block font-semibold text-navy-800 underline" to={`/document-finance?request_id=${row.request_id}`}>Open cashier &amp; requester checks</Link>
                  </div>
                ) : null}
                {blocked ? <p className="mt-2 text-sm font-semibold text-red-700" role="alert">A previous payment operation is unconfirmed. Recording is blocked in this view until it is reconciled.</p> : null}
              </section>
            ) : null}
          </div>
        ) : null}
      </Modal>

      <Modal
        open={confirming && Boolean(summary)}
        title="Confirm cash received"
        subtitle="The payment record is issued immediately. Corrections require an authorized refund or void."
        onClose={busy ? () => {} : () => setConfirming(false)}
        footer={(
          <>
            <Button variant="secondary" onClick={() => setConfirming(false)} disabled={busy}>Cancel</Button>
            <Button variant="navy" onClick={() => void recordCash()} disabled={busy}>{busy ? 'Saving…' : `Confirm ${formatCentavos(summary?.amount_centavos)} received`}</Button>
          </>
        )}
      >
        {row && summary ? (
          <p className="text-sm text-slate-700">
            Confirm that <strong>{formatCentavos(summary.amount_centavos)}</strong> in cash was actually received at the Barangay Hall from{' '}
            <strong>{row.resident_name || 'the requester'}</strong> for <strong>{row.document_type}</strong> ({row.reference}).
          </p>
        ) : null}
      </Modal>
    </>
  )
}
