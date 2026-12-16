import { FiChevronLeft, FiChevronRight, FiCreditCard, FiEye } from 'react-icons/fi'
import PaymentStatusBadge from './PaymentStatusBadge.jsx'
import { PAGE_SIZES, formatFee, formatWhen, methodFor } from './paymentFormat.js'

export default function PaymentRecordsTable({ rows, loading, pagination, onPage, onPerPage, onView }) {
  const page = Number(pagination.page || 1)
  const pages = Math.max(1, Number(pagination.pages || 1))
  return (
    <div className="min-w-0 max-w-full">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-slate-500" aria-live="polite">
          {loading ? 'Loading payment records…' : `${pagination.total || 0} matching transaction${Number(pagination.total) === 1 ? '' : 's'}`}
        </p>
        <label className="text-sm text-slate-600">
          Rows{' '}
          <select aria-label="Rows per page" value={pagination.per_page} onChange={(e) => onPerPage(Number(e.target.value))} className="ml-1 rounded border border-slate-300 px-1 py-0.5">
            {PAGE_SIZES.map((n) => <option key={n}>{n}</option>)}
          </select>
        </label>
      </div>
      <div className="w-full max-w-full overflow-x-auto" style={{ contain: 'inline-size layout paint' }}>
        <table className="w-full min-w-[960px] text-left text-sm">
          <thead className="border-y border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
            <tr>
              <th scope="col" className="px-3 py-2">Transaction ID</th>
              <th scope="col" className="px-3 py-2">Resident Name</th>
              <th scope="col" className="px-3 py-2">Service Requested</th>
              <th scope="col" className="px-3 py-2 text-right">Official Fee</th>
              <th scope="col" className="px-3 py-2">Payment Method</th>
              <th scope="col" className="px-3 py-2">Payment Status</th>
              <th scope="col" className="px-3 py-2">Date of Transaction</th>
              <th scope="col" className="px-3 py-2">Processed By</th>
              <th scope="col" className="px-3 py-2"><span className="sr-only">Action</span></th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.request_id} className="border-b border-slate-100 text-slate-700 hover:bg-slate-50/60">
                <td className="whitespace-nowrap px-3 py-3">
                  <span className="font-mono text-xs font-semibold text-navy-900">{row.reference}</span>
                  {row.receipt_number ? <span className="block font-mono text-[11px] text-slate-500">{row.receipt_number}</span> : null}
                </td>
                <td className="px-3 py-3 font-medium text-navy-900">{row.resident_name || (row.resident_id ? `Resident #${row.resident_id}` : 'Unlinked requester')}</td>
                <td className="px-3 py-3">{row.document_type}</td>
                <td className={`whitespace-nowrap px-3 py-3 text-right font-semibold ${row.saved_fee_centavos === 0 ? 'text-blue-700' : row.saved_fee_centavos == null ? 'text-slate-500' : 'text-navy-900'}`}>{formatFee(row.saved_fee_centavos)}</td>
                <td className="px-3 py-3">{methodFor(row)}</td>
                <td className="px-3 py-3"><PaymentStatusBadge status={row.payment_status} /></td>
                <td className="whitespace-nowrap px-3 py-3">{formatWhen(row.request_created_at)}</td>
                <td className="px-3 py-3">{row.staff_name || '—'}</td>
                <td className="px-3 py-3">
                  <button type="button" aria-label={`View transaction ${row.reference}`} onClick={() => onView(row)}
                    className="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-2 py-1 text-xs font-semibold text-navy-800 hover:bg-slate-50">
                    <FiEye aria-hidden /> View
                  </button>
                </td>
              </tr>
            ))}
            {loading && rows.length === 0
              ? [0, 1, 2].map((i) => <tr key={`skeleton-${i}`} aria-hidden><td colSpan={9} className="px-3 py-3"><div className="h-5 animate-pulse rounded bg-slate-100" /></td></tr>)
              : null}
          </tbody>
        </table>
      </div>
      {!loading && rows.length === 0 ? (
        <div className="py-10 text-center">
          <FiCreditCard className="mx-auto h-7 w-7 text-slate-400" aria-hidden />
          <p className="mt-2 font-medium text-navy-900">No payment records found.</p>
          <p className="mt-1 text-sm text-slate-500">No document requests match this period and these filters. Try another period or clear the filters.</p>
        </div>
      ) : null}
      <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-slate-500">Page {page} of {pages}</p>
        <div className="flex gap-2">
          <button type="button" aria-label="Previous page" disabled={loading || page <= 1} onClick={() => onPage(page - 1)} className="rounded border border-slate-300 p-2 disabled:opacity-50"><FiChevronLeft /></button>
          <button type="button" aria-label="Next page" disabled={loading || page >= pages} onClick={() => onPage(page + 1)} className="rounded border border-slate-300 p-2 disabled:opacity-50"><FiChevronRight /></button>
        </div>
      </div>
    </div>
  )
}
