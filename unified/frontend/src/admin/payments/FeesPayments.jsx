import { useCallback, useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { FiExternalLink, FiRefreshCw } from 'react-icons/fi'
import api from '../../api/axios.js'
import { Alert, ToastStack } from '../../components/Alert.jsx'
import Button from '../../components/Button.jsx'
import Card from '../../components/Card.jsx'
import PageHeader from '../../components/PageHeader.jsx'
import { useToasts } from '../../components/useToasts.js'
import OfficialServiceFees from './OfficialServiceFees.jsx'
import PaymentDetailsModal from './PaymentDetailsModal.jsx'
import PaymentFilters from './PaymentFilters.jsx'
import PaymentRecordsTable from './PaymentRecordsTable.jsx'
import PaymentSummaryCards from './PaymentSummaryCards.jsx'
import { apiError, presetRange } from './paymentFormat.js'

const initialFilters = () => ({ q: '', document_type: '', payment_status: '', sort: 'newest', preset: 'year', ...presetRange('year') })

/** Same filters as the table, minus status/sort; empty values are not sent. */
function params(filters, extra = {}) {
  const out = { from: filters.from, through: filters.through, ...extra }
  if (filters.q.trim()) out.q = filters.q.trim()
  if (filters.document_type) out.document_type = filters.document_type
  return out
}

/**
 * Fees & Payment Records overview. Read-only views over the existing unified
 * finance tables (document_fee_versions, document_request_fees,
 * document_receipts). Amounts are always the server's saved values.
 */
export default function FeesPayments() {
  const [fees, setFees] = useState({ services: [], loading: true, error: '' })
  const [draft, setDraft] = useState(initialFilters)
  const [applied, setApplied] = useState(initialFilters)
  const [page, setPage] = useState(1)
  const [perPage, setPerPage] = useState(10)
  // Each result remembers the request it answers; a mismatch means loading.
  const [summaryResult, setSummaryResult] = useState({ key: null, data: null, error: '' })
  const [recordsResult, setRecordsResult] = useState({ key: null, rows: [], pagination: { page: 1, pages: 1, total: 0, per_page: 10 }, error: '' })
  const [forbidden, setForbidden] = useState(false)
  const [selected, setSelected] = useState(null)
  const [uncertain, setUncertain] = useState(false)
  const [reload, setReload] = useState(0)
  const version = useRef(0)
  const { toasts, push, dismiss } = useToasts()

  useEffect(() => {
    let live = true
    api.get('/services/fees')
      .then((r) => { if (live) setFees({ services: r.data?.data?.services ?? [], loading: false, error: '' }) })
      .catch((e) => { if (live) setFees({ services: [], loading: false, error: apiError(e, 'Official fees could not be loaded.') }) })
    return () => { live = false }
  }, [reload])

  const requestKey = JSON.stringify([applied, page, perPage, reload])

  useEffect(() => {
    const current = ++version.current
    const fresh = () => current === version.current
    const failure = (e) => {
      if (e?.response?.status === 403) setForbidden(true)
      return apiError(e, 'Payment records could not be loaded. No figures are assumed.')
    }
    api.get('/admin/services/payment-summary', { params: params(applied) })
      .then((r) => { if (fresh()) setSummaryResult({ key: requestKey, data: r.data?.data?.summary ?? null, error: '' }) })
      .catch((e) => { if (fresh()) setSummaryResult({ key: requestKey, data: null, error: failure(e) }) })
    const extra = { page, per_page: perPage }
    if (applied.payment_status) extra.payment_status = applied.payment_status
    if (applied.sort === 'oldest') extra.sort = 'oldest'
    api.get('/services/transactions', { params: params(applied, extra) })
      .then((r) => {
        if (!fresh()) return
        const data = r.data?.data ?? {}
        setRecordsResult({ key: requestKey, rows: data.transactions ?? [], pagination: { per_page: perPage, ...(data.pagination ?? {}) }, error: '' })
      })
      .catch((e) => { if (fresh()) setRecordsResult((s) => ({ ...s, key: requestKey, rows: [], error: failure(e) })) })
  }, [applied, page, perPage, reload, requestKey])

  const summary = { data: summaryResult.data, loading: summaryResult.key !== requestKey }
  const records = { ...recordsResult, pagination: { ...recordsResult.pagination, per_page: perPage }, loading: recordsResult.key !== requestKey }
  const error = (summaryResult.key === requestKey && summaryResult.error) || (recordsResult.key === requestKey && recordsResult.error) || ''

  const apply = useCallback((next) => {
    if (!next.from || !next.through) { push('Choose both a start and an end date.', 'error'); return }
    if (next.from > next.through) { push('The start date must be on or before the end date.', 'error'); return }
    setApplied(next); setPage(1)
  }, [push])

  const choosePreset = (preset) => {
    const next = { ...draft, preset, ...presetRange(preset) }
    setDraft(next); apply(next)
  }

  const clear = () => { const next = initialFilters(); setDraft(next); setApplied(next); setPage(1) }

  if (forbidden) {
    return (
      <div className="space-y-5">
        <PageHeader title="Fees & Payment Records" />
        <Alert>Only authorized barangay administrators can view fees and payment records.</Alert>
      </div>
    )
  }

  const unconfigured = Number(summary.data?.fee_not_configured || 0)

  return (
    <div className="min-w-0 space-y-6">
      <PageHeader
        title="Fees & Payment Records"
        description="Official barangay service fees and the payment state of every document request. Amounts come only from saved fee records."
        actions={(
          <>
            <Button onClick={() => setReload((n) => n + 1)} disabled={records.loading}><FiRefreshCw aria-hidden /> Refresh</Button>
            <Link to="/document-finance" className="inline-flex items-center gap-1.5 rounded-lg border border-navy-800 bg-navy-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-700">
              <FiExternalLink aria-hidden /> Cashier &amp; pricing controls
            </Link>
          </>
        )}
      />

      {uncertain ? (
        <Alert>Operation unconfirmed: the last payment request did not return a result. Payment recording is blocked in this view. Refresh and check the request in Cashier &amp; pricing controls before trying again.</Alert>
      ) : null}
      <Alert>{error}</Alert>
      {unconfigured > 0 ? (
        <Alert tone="warning">{unconfigured} request{unconfigured === 1 ? '' : 's'} in this period {unconfigured === 1 ? 'has' : 'have'} no saved fee. {unconfigured === 1 ? 'It is' : 'They are'} not counted as paid, unpaid or free.</Alert>
      ) : null}

      <PaymentSummaryCards summary={summary.data} loading={summary.loading} />

      <OfficialServiceFees services={fees.services} loading={fees.loading} error={fees.error} />

      <Card className="min-w-0 max-w-full overflow-hidden" title="Payment records" subtitle="Each document request with its saved official fee and payment state.">
        <div className="space-y-5">
          <PaymentFilters draft={draft} onChange={setDraft} onApply={() => apply(draft)} onClear={clear} onPreset={choosePreset} services={fees.services} />
          <PaymentRecordsTable
            rows={records.rows}
            loading={records.loading}
            pagination={records.pagination}
            onPage={setPage}
            onPerPage={(n) => { setPerPage(n); setPage(1) }}
            onView={setSelected}
          />
        </div>
      </Card>

      <PaymentDetailsModal
        key={selected?.request_id ?? 'none'}
        row={selected}
        blocked={uncertain}
        onClose={() => setSelected(null)}
        onRecorded={(receipt) => {
          setSelected(null)
          push(`Cash payment recorded${receipt?.receipt_number ? ` · ${receipt.receipt_number}` : ''}.`, 'success')
          setReload((n) => n + 1)
        }}
        onUncertain={() => { setUncertain(true); setSelected(null) }}
      />
      <ToastStack toasts={toasts} onDismiss={dismiss} />
    </div>
  )
}
