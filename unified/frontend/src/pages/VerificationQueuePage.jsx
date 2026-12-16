/**
 * OroConnect — Admin page: operational verification queue.
 */
import AutoApprovalReview from '../admin/verification/AutoApprovalReview.jsx'
import EnrichmentReview from '../admin/verification/EnrichmentReview.jsx'
import VerificationQueue from '../admin/verification/VerificationQueue.jsx'

export default function VerificationQueuePage() {
  return (
    <div className="min-w-0 space-y-4">
      <VerificationQueue />
      <AutoApprovalReview />
      <EnrichmentReview />
    </div>
  )
}
