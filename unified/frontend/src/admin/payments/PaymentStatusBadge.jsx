import StatusBadge from '../../components/StatusBadge.jsx'
import { statusInfo } from './paymentFormat.js'

/** Paid green, Unpaid red, Not Required blue, Refunded amber, others neutral. */
export default function PaymentStatusBadge({ status }) {
  const info = statusInfo(status)
  return <StatusBadge status={info.label} tone={info.tone} />
}
