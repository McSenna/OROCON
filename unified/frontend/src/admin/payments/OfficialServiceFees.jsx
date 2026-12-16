import { Link } from 'react-router-dom'
import { FiInfo, FiLock } from 'react-icons/fi'
import Card from '../../components/Card.jsx'
import { formatCentavos, formatWhen } from './paymentFormat.js'

/**
 * Read-only view of the current approved fee versions (GET /services/fees).
 * Prices are changed only through the existing Document pricing control,
 * which requires an approved policy reference and pricing permission.
 */
export default function OfficialServiceFees({ services, loading, error }) {
  return (
    <Card
      title="Official Barangay Service Fees"
      subtitle="Current approved prices. Read-only on this page."
      actions={<span className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600"><FiLock aria-hidden /> Fixed fees</span>}
    >
      {error ? <p className="mb-3 text-sm text-red-600" role="alert">{error}</p> : null}
      <ul className="grid gap-3 md:grid-cols-3" aria-busy={loading ? 'true' : 'false'}>
        {(loading ? [] : services).map(({ document_type: name, fee }) => {
          const free = fee?.amount_centavos === 0
          const missing = fee == null
          return (
            <li key={name} className={`flex flex-col rounded-xl border p-4 ${missing ? 'border-slate-200 bg-slate-50' : free ? 'border-blue-200 bg-blue-50/60' : 'border-amber-200 bg-amber-50/50'}`}>
              <div className="flex items-start justify-between gap-2">
                <p className="text-sm font-semibold text-navy-900">{name}</p>
                <span className={`whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide ${missing ? 'bg-slate-200 text-slate-700' : free ? 'bg-blue-600 text-white' : 'bg-gold-500 text-navy-900'}`}>
                  {missing ? 'Awaiting policy' : free ? 'Free' : 'Paid Service'}
                </span>
              </div>
              <p className={`mt-2 text-2xl font-bold tracking-tight ${missing ? 'text-slate-500' : free ? 'text-blue-700' : 'text-navy-900'}`}>
                {missing ? 'Not configured' : free ? 'FREE' : formatCentavos(fee.amount_centavos)}
              </p>
              <p className="mt-0.5 text-xs font-medium text-slate-500">
                {missing ? 'No price is assumed until an approved fee is saved' : free ? '₱0.00 — no payment required' : 'Pay upon pickup at the Barangay Hall'}
              </p>
              {!missing ? <p className="mt-2 text-xs text-slate-500">Policy {fee.policy_ref} · since {formatWhen(fee.created_at)}</p> : null}
            </li>
          )
        })}
        {loading ? [0, 1, 2].map((i) => <li key={i} className="h-32 animate-pulse rounded-xl bg-slate-100" aria-hidden />) : null}
      </ul>
      <p className="mt-4 flex items-start gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600">
        <FiInfo className="mt-0.5 shrink-0 text-navy-700" aria-hidden />
        <span>
          These are the official fixed fees for barangay services. All transaction amounts are automatically determined based on the selected service.
          {' '}Each request keeps the fee saved when it was submitted. Authorized pricing changes are made in <Link className="font-semibold text-navy-800 underline" to="/document-finance#document-pricing">Document pricing</Link>.
        </span>
      </p>
    </Card>
  )
}
