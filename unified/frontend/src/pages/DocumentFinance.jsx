import { useEffect, useRef, useState } from 'react'
import api from '../api/axios.js'
import DocumentPriceManagement from '../admin/documents/DocumentPriceManagement.jsx'
import { documentCentavos } from '../admin/documents/documentMoney.js'
import { useAuth } from '../context/useAuth.jsx'
import { cashCollectionBlockers, eligibilityBlockers, requesterOutcomeBlockers } from '../admin/payments/financeBlockers.js'

const operation = () => crypto.randomUUID().replaceAll('-', '')
const money = value => value == null ? 'Not configured' : `PHP ${(value / 100).toFixed(2)}`
// Visible reasons for a disabled control, linked to it through aria-describedby.
const Reasons = ({ id, reasons }) => reasons.length ? <ul id={id} className="oc-disabled-reasons text-sm text-slate-600" aria-live="polite">{reasons.map(r => <li key={r}>{r}</li>)}</ul> : null

/** Existing auth/CSRF Axios boundary. No paid checkbox or client approval flag. */
export default function DocumentFinance() {
  const { user, loading: authenticationLoading } = useAuth()
  // Core administrator compatibility does not confer financial access.
  // The server remains authoritative and rechecks every read and mutation.
  const financeEligible = !authenticationLoading && user?.role === 'admin' && user.verification_status === 'verified'
  const [financeDenied, setFinanceDenied] = useState(false)
  const financeAvailable = financeEligible && !financeDenied
  const [receipts, setReceipts] = useState([])
  const [receiptQuery, setReceiptQuery] = useState(''), [receiptStatus, setReceiptStatus] = useState('')
  const [message, setMessage] = useState(''), [busy, setBusy] = useState(false)
  const inFlight = useRef(false), uncertain = useRef(false)
  const [mutationBlocked, setMutationBlocked] = useState(false)
  const [cashAmount, setCashAmount] = useState(''), [cashConfirmed, setCashConfirmed] = useState(false)
  const [reversalConfirmed, setReversalConfirmed] = useState(false)
  const [request, setRequest] = useState(() => { const id = new URLSearchParams(window.location.search).get('request_id'); return /^[1-9][0-9]{0,9}$/.test(id ?? '') ? id : '' }), [summary, setSummary] = useState(null)
  const [review, setReview] = useState(null), [stage, setStage] = useState('processing'), [attendee, setAttendee] = useState('resident')
  const [proofs, setProofs] = useState([]), [requirements, setRequirements] = useState({})
  const requestGeneration = useRef(0), mounted = useRef(true)
  const eligibilityOperation = useRef(null)
  useEffect(() => { const generation = requestGeneration; mounted.current = true; return () => { mounted.current = false; generation.current++ } }, [])
  const [outcome, setOutcome] = useState('manual_review'), [reason, setReason] = useState('policy_escalation'), [policy, setPolicy] = useState('')
  const processingReady = review?.latest_checks?.processing?.outcome === 'verified' && review.latest_checks.processing.current_context === true
  const [ledger, setLedger] = useState(''), [receiptId, setReceiptId] = useState(''), [kind, setKind] = useState('refund')
  const [reversalReason, setReversalReason] = useState('cancelled_request')
  const load = async () => {
    try {
      const r = await api.get('/services/receipts')
      if (!Array.isArray(r.data?.data?.receipts)) throw Error('Payment records unavailable.')
      if (mounted.current) setReceipts(r.data.data.receipts)
    } catch (error) {
      if (mounted.current && error.response?.status === 403) { setFinanceDenied(true); setReceipts([]) }
      throw error
    }
  }
  useEffect(() => {
    let active = true
    if (financeEligible) void load().catch(error => {
      if (active && error.response?.status !== 403) setMessage('Could not load service finance. No values assumed.')
    })
    return () => { active = false }
  }, [financeEligible])
  const act = async (work, mutation = false) => {
    if (!financeAvailable || inFlight.current || (mutation && uncertain.current)) return
    inFlight.current = true
    setBusy(true); setMessage('')
    try { await work(); setMessage('Operation completed.'); await load() }
    catch (e) {
      if (mutation && (!e.response || e.response.status >= 500)) {
        uncertain.current = true; setMutationBlocked(true)
        setMessage('Operation unconfirmed. Further changes are blocked in this view. Read the server state and reconcile the operation before any new submission.')
      } else setMessage(e.response?.data?.message || 'Read failed. No mutation was requested.')
    }
    finally { inFlight.current = false; setBusy(false) }
  }
  const loadRequest = async () => {
    const id = requestId(), generation = ++requestGeneration.current
    const [a, b] = await Promise.all([api.get('/services/request-summary', { params: { request_id: id } }), api.get('/services/document-review', { params: { request_id: id } })])
    if (!mounted.current || generation !== requestGeneration.current) return
    setSummary(a.data.data); setReview(b.data.data?.policy?.configured ? b.data.data : null); setProofs([]); setRequirements({}); setCashAmount(''); setCashConfirmed(false)
  }
  const requestId = () => { const id = Number(request); if (!Number.isSafeInteger(id) || id < 1) throw Error('Invalid request'); return id }
  const download = async receipt => {
    const r = await api.get('/services/receipt-pdf', { params: { receipt_id: receipt.id }, responseType: 'blob' })
    const url = URL.createObjectURL(r.data), link = document.createElement('a')
    link.href = url; link.download = `oroconnect-payment-${receipt.id}.pdf`; link.click(); URL.revokeObjectURL(url)
  }
  const field = 'border rounded p-2 block w-full mb-2'
  const recordCash = () => {
    let amount
    try {
      amount = documentCentavos(cashAmount)
      if (amount !== summary?.amount_centavos || amount === 0) throw Error('Cash received must equal the saved total amount due.')
    } catch (error) { setMessage(error.message); return }
    void act(async () => {
      await api.post('/admin/services/cash-payments', { request_id: requestId(), amount_received_centavos: amount, cash_received_confirmed: true, operation_id: operation() })
      await loadRequest()
    }, true)
  }
  const requesterReasons = requesterOutcomeBlockers({ summary, review, policy, mutationBlocked })
  const eligibilityReasons = eligibilityBlockers({ summary, processingReady, mutationBlocked })
  const cashReasons = summary ? cashCollectionBlockers({ summary, processingReady, cashAmount, cashConfirmed, mutationBlocked }) : []
  const visibleReceipts = receipts.filter(r => (!receiptStatus || r.status === receiptStatus) && [r.receipt_number, r.request_id, r.status].some(v => String(v ?? '').toLowerCase().includes(receiptQuery.trim().toLowerCase())))
  return <section className="oc-workflow oc-report-page">
    <header className="oc-page-heading"><div><p className="oc-eyebrow">Documents & collections</p><h1>Fees & payment records</h1><p>Manage document pricing, review requester checks and record authorized physical payments.</p></div><span className="oc-period-tag">Barangay Hall pickup</span></header>
    <p>Residents pay physically upon pickup at the Barangay Hall. Only authorized staff may confirm actual cash received. No online payment is required. These payment records are not official tax receipts.</p>
    <p role="status">{message}</p>
    {mutationBlocked && <p role="alert">Further changes are blocked until the uncertain operation has been reconciled. Read-only checks remain available.</p>}
    <nav className="oc-finance-nav" aria-label="Finance sections"><a href="#document-pricing">Document pricing</a>{financeAvailable && <><a href="#requester-checks">Requester checks</a><a href="#physical-payments">Physical payments</a><a href="#payment-history">Payment history</a></>}</nav>
    <DocumentPriceManagement />
    {!financeAvailable ? <p role="status">{authenticationLoading ? 'Checking account access.' : 'Payment records and financial actions are restricted for this account. Ask the authorized barangay administrator to review access. Document prices remain available above.'}</p> : <>
    <section id="requester-checks" className="oc-section-card"><div className="oc-section-heading"><div><h2>Requester checks</h2><p>Load a request before reviewing its approved requirements and eligibility.</p></div></div><label>Document request ID<input className={field} aria-label="Document request ID" type="number" min="1" value={request} onChange={e => { requestGeneration.current++; setRequest(e.target.value); setSummary(null); setReview(null); setProofs([]); setRequirements({}); setCashAmount(''); setCashConfirmed(false) }} /></label>
      <button disabled={busy} onClick={() => void act(loadRequest)}>Load request finance</button>
      {summary && <p>Fee: {money(summary.amount_centavos)}; requester: {summary.requester_outcome}; record: {summary.receipt?.status || 'None'}</p>}
      {review && <fieldset><legend>Approved requirements: {review.policy.version}</legend>
        <label>Review stage<select aria-label="Review stage" value={stage} onChange={e => { setStage(e.target.value); setProofs([]); setRequirements({}) }}><option value="processing">Processing</option><option value="pickup">Pickup</option></select></label>
        <label>Attendee<select aria-label="Attendee type" value={attendee} onChange={e => { setAttendee(e.target.value); setProofs([]); setRequirements({}) }}><option value="resident">Resident</option>{review.policy.representatives_allowed && <option value="representative">Authorized representative</option>}</select></label>
        {(review.policy.proof_codes ?? []).map(code => <label key={code}><input type="checkbox" checked={proofs.includes(code)} onChange={e => setProofs(e.target.checked ? [...proofs, code] : proofs.filter(p => p !== code))} />{code}</label>)}
        {(review.policy.supporting_requirements ?? []).map(item => <label key={item.id}>{item.label}<select aria-label={item.label} value={requirements[item.id] ?? ''} onChange={e => setRequirements({ ...requirements, [item.id]: e.target.value })}><option value="">Not checked</option><option value="seen">Seen</option><option value="missing">Missing</option><option value="uncertain">Uncertain</option></select></label>)}
        <p>No extra identity photo is collected. Staff checks do not establish issuer authenticity.</p>
        <ul>{(review.review_history ?? []).map(h => <li key={h.id}>{h.stage}: {h.outcome}; {h.reason_code}; {h.created_at}; {h.current_context ? 'Current information' : 'Historical information'}</li>)}</ul>
        <ul>{(review.eligibility_history ?? []).map(h => <li key={h.id}>Eligibility: {h.outcome}; {h.reason_code}; {h.created_at}; {h.current_context ? 'Current information' : 'Historical information'}</li>)}</ul>
        {review.pickup_notification && <p>Pickup notification: {review.pickup_notification.status.replaceAll('_', ' ')}. Provider acceptance does not confirm handset delivery. Do not resend uncertain dispatches.</p>}
      </fieldset>}
      <select className={field} aria-label="Requester outcome" value={outcome} onChange={e => { setOutcome(e.target.value); setReason(e.target.value === 'verified' ? 'owner_matched' : e.target.value === 'mismatch' ? 'identity_mismatch' : 'policy_escalation') }}><option value="manual_review">Escalate for manual review</option><option value="verified">Owner matched</option><option value="mismatch">Identity mismatch</option></select>
      <label>Approved requester policy reference<input className={field} aria-label="Requester policy reference" value={policy} onChange={e => setPolicy(e.target.value)} /></label>
      <button disabled={busy || requesterReasons.length > 0} aria-describedby={requesterReasons.length ? 'requester-outcome-reasons' : undefined} onClick={() => void act(async () => { await api.post('/admin/services/requester', { request_id: requestId(), outcome, reason_code: reason, policy_ref: policy, operation_id: operation(), stage, attendee_type: attendee, proof_codes: proofs, requirements, expected_check_id: review.latest_checks?.[stage]?.id ?? null }); await loadRequest() }, true)}>Record requester outcome</button>
      <Reasons id="requester-outcome-reasons" reasons={requesterReasons} />
      <button disabled={busy || eligibilityReasons.length > 0} aria-describedby={eligibilityReasons.length ? 'eligibility-reasons' : undefined} onClick={() => void act(async () => {
        const id = requestId()
        if (!eligibilityOperation.current || eligibilityOperation.current.request !== id) eligibilityOperation.current = { request: id, id: operation() }
        await api.post('/admin/services/eligibility', { request_id: id, operation_id: eligibilityOperation.current.id }); await loadRequest()
      }, true)}>Evaluate using approved eligibility source</button>
      <Reasons id="eligibility-reasons" reasons={eligibilityReasons} />
    </section>
    <section id="physical-payments" className="oc-section-card"><div className="oc-section-heading"><div><h2>Physical payment at pickup</h2><p>Only confirm cash actually received by an authorized cashier.</p></div></div>
      <p>Payment method: Pay upon pickup. Payment location: Barangay Hall.</p>
      {summary?.amount_centavos === 0 ? <p>This document is free. No payment confirmation or paid receipt is required.</p> : summary?.cashier_enabled ? <>
        <p>Saved total amount due: {money(summary.amount_centavos)}. First verify the requester and confirm the document is ready for pickup.</p>
        <label>Cash received in PHP<input aria-label="Cash received in PHP" className={field} value={cashAmount} onChange={e => setCashAmount(e.target.value)} inputMode="decimal" /></label>
        <label><input type="checkbox" checked={cashConfirmed} onChange={e => setCashConfirmed(e.target.checked)} />I actually received this cash at the Barangay Hall.</label>
        <button disabled={busy || cashReasons.length > 0} aria-describedby={cashReasons.length ? 'cash-collection-reasons' : undefined} onClick={recordCash}>Confirm physical payment and issue digital receipt</button>
        <Reasons id="cash-collection-reasons" reasons={cashReasons} />
      </> : <p>Internal collection requires approved cashier configuration and named staff permissions. No external payment service is needed.</p>}
      {!summary?.cashier_enabled && summary?.amount_centavos !== 0 && <><h3>Optional existing cashier-book reference</h3>
      <p>For an already configured cashier-book adapter only; this is not online checkout.</p>
      <input className={field} aria-label="Trusted ledger reference" value={ledger} onChange={e => setLedger(e.target.value)} />
      <button disabled={busy || mutationBlocked || !summary || !processingReady || !ledger} onClick={() => void act(() => api.post('/admin/services/receipts', { request_id: requestId(), payment_reference: ledger, operation_id: operation() }), true)}>Issue verified payment record</button>
      </>}
      <input className={field} aria-label="Receipt ID for reconciliation" value={receiptId} onChange={e => { setReceiptId(e.target.value); setReversalConfirmed(false) }} />
      <select className={field} aria-label="Reconciliation kind" value={kind} onChange={e => { setKind(e.target.value); setReversalConfirmed(false) }}><option value="refund">Refund</option><option value="void">Void with trusted reversal</option></select>
      <select className={field} aria-label="Reconciliation reason" value={reversalReason} onChange={e => setReversalReason(e.target.value)}>{['cancelled_request', 'duplicate_payment', 'clerical_error'].map(r => <option key={r}>{r}</option>)}</select>
      {receipts.find(r => r.id === receiptId)?.payment_method === 'Cash' ? <>
        <label><input type="checkbox" checked={reversalConfirmed} onChange={e => setReversalConfirmed(e.target.checked)} />I confirm the actual authorized full refund or void.</label>
        <button disabled={busy || mutationBlocked || !reversalConfirmed} onClick={() => void act(() => api.post('/admin/services/cash-payments/reconcile', { receipt_id: receiptId, kind, reason_code: reversalReason, physical_action_confirmed: true, operation_id: operation() }), true)}>Record physical payment reversal</button>
      </> : <button disabled={busy || mutationBlocked || !receiptId || !ledger} onClick={() => void act(() => api.post('/admin/services/receipts/reconcile', { receipt_id: receiptId, kind, ledger_reference: ledger, reason_code: reversalReason, operation_id: operation() }), true)}>Record trusted reconciliation</button>}
    </section>
    <section id="payment-history" className="oc-section-card"><div className="oc-section-heading"><div><h2>Payment history</h2><p>Most recent 200 records. Original records and reversal history are retained.</p></div><span className="oc-period-tag">{receipts.length} loaded</span></div>
    <div className="oc-finance-controls"><label>Search payment records<input value={receiptQuery} onChange={e => setReceiptQuery(e.target.value)} placeholder="Record or request number" /></label><label>Record status<select value={receiptStatus} onChange={e => setReceiptStatus(e.target.value)}><option value="">All statuses</option><option value="issued">Issued</option><option value="refunded">Refunded</option><option value="voided">Voided</option></select></label></div>
    <div className="oc-table-scroll"><table className="w-full"><thead><tr><th>Record</th><th>Request</th><th>Amount</th><th>State</th><th>Download</th></tr></thead><tbody>{visibleReceipts.length ? visibleReceipts.map(r => <tr key={r.id}><td>{r.receipt_number}</td><td>{r.request_id}</td><td>{money(r.amount_centavos)}</td><td>{r.status}<ul>{(r.reversal_history ?? []).map(h => <li key={h.id}>{h.kind}: {h.reason_code}; {h.created_at}</li>)}</ul></td><td><button disabled={busy} onClick={() => void act(() => download(r))}>Download payment PDF</button></td></tr>) : <tr><td colSpan={5}>No payment records match this view.</td></tr>}</tbody></table></div>
    <button onClick={() => window.print()}>Print this payment-record view</button>
    </section>
    </>}
  </section>
}
