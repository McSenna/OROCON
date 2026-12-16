import { FiCheckCircle, FiGift, FiLayers, FiXCircle } from 'react-icons/fi'
import StatCard from '../../components/StatCard.jsx'
import { formatCentavos } from './paymentFormat.js'

function PesoIcon({ className = '' }) {
  return <span className={`inline-flex items-center justify-center text-lg font-bold leading-none ${className}`}>₱</span>
}

/** All values come from GET /admin/services/payment-summary for the selected period. */
export default function PaymentSummaryCards({ summary, loading }) {
  const v = (value) => (loading || !summary ? '…' : value)
  const reversed = summary ? summary.refunded_transactions + summary.voided_transactions : 0
  return (
    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
      <StatCard label="Total Transactions" value={v(summary?.total_transactions)} icon={FiLayers} tone="navy" subtle="Requests with a saved fee in this period" />
      <StatCard label="Total Revenue Collected" value={v(formatCentavos(summary?.collected_centavos))} icon={PesoIcon} tone="gold"
        subtle={summary && reversed ? `Paid only · ${reversed} refunded/voided excluded` : 'Confirmed paid transactions only'} />
      <StatCard label="Paid Transactions" value={v(summary?.paid_transactions)} icon={FiCheckCircle} tone="green" subtle="Payment recorded" />
      <StatCard label="Unpaid Transactions" value={v(summary?.unpaid_transactions)} icon={FiXCircle} tone="red"
        subtle={summary ? `${formatCentavos(summary.outstanding_centavos)} due at pickup` : ''} subtleTone="text-red-600" />
      <StatCard label="Free Services Issued" value={v(summary?.free_services_issued)} icon={FiGift} tone="blue" subtle="No payment required" />
    </div>
  )
}
