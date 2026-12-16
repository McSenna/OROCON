import { FiFilter, FiSearch } from 'react-icons/fi'
import { DATE_PRESETS, PAYMENT_STATUSES } from './paymentFormat.js'

/**
 * Draft filters are sent on Apply; presets apply at once. The period and
 * service filters also drive the summary cards. A period is always required.
 */
export default function PaymentFilters({ draft, onChange, onApply, onClear, onPreset, services }) {
  const set = (key) => (e) => onChange({ ...draft, [key]: e.target.value, ...(key === 'from' || key === 'through' ? { preset: '' } : {}) })
  return (
    <form onSubmit={(e) => { e.preventDefault(); onApply() }} className="space-y-3" aria-label="Payment record filters">
      <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Date range presets">
        <span className="text-xs font-semibold text-slate-600">Period:</span>
        {DATE_PRESETS.map((p) => (
          <button
            key={p.value}
            type="button"
            aria-pressed={draft.preset === p.value}
            onClick={() => onPreset(p.value)}
            className={`rounded-full border px-3 py-1 text-xs font-semibold transition ${draft.preset === p.value ? 'border-navy-800 bg-navy-800 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'}`}
          >
            {p.label}
          </button>
        ))}
        {draft.preset === '' ? <span className="rounded-full bg-gold-100 px-3 py-1 text-xs font-semibold text-gold-700">Custom range</span> : null}
      </div>
      <div className="grid gap-3 md:grid-cols-3 xl:grid-cols-7">
        <label className="md:col-span-3 xl:col-span-2">
          <span className="text-xs font-semibold text-slate-600">Search</span>
          <span className="relative mt-1 block">
            <FiSearch className="absolute left-3 top-3 text-slate-400" aria-hidden />
            <input aria-label="Search payment records" value={draft.q} onChange={set('q')} maxLength={150} className="oc-input pl-9" placeholder="Resident name or request number" />
          </span>
        </label>
        <label>
          <span className="text-xs font-semibold text-slate-600">Service</span>
          <select aria-label="Service type" value={draft.document_type} onChange={set('document_type')} className="oc-input mt-1">
            <option value="">All services</option>
            {services.map((s) => <option key={s.document_type} value={s.document_type}>{s.document_type}</option>)}
          </select>
        </label>
        <label>
          <span className="text-xs font-semibold text-slate-600">Payment status</span>
          <select aria-label="Payment status" value={draft.payment_status} onChange={set('payment_status')} className="oc-input mt-1">
            <option value="">All statuses</option>
            {PAYMENT_STATUSES.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
          </select>
        </label>
        <label>
          <span className="text-xs font-semibold text-slate-600">From</span>
          <input aria-label="Start date" type="date" required value={draft.from} onChange={set('from')} className="oc-input mt-1" />
        </label>
        <label>
          <span className="text-xs font-semibold text-slate-600">To</span>
          <input aria-label="End date" type="date" required value={draft.through} onChange={set('through')} className="oc-input mt-1" />
        </label>
        <label>
          <span className="text-xs font-semibold text-slate-600">Sort</span>
          <select aria-label="Sort order" value={draft.sort} onChange={set('sort')} className="oc-input mt-1">
            <option value="newest">Newest first</option>
            <option value="oldest">Oldest first</option>
          </select>
        </label>
      </div>
      <div className="flex flex-wrap justify-end gap-2">
        <button type="button" onClick={onClear} className="oc-btn-secondary">Clear</button>
        <button type="submit" className="oc-btn-primary inline-flex items-center gap-2"><FiFilter aria-hidden /> Apply</button>
      </div>
    </form>
  )
}
