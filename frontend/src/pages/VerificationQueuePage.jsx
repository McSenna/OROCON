/**
 * OroConnect — Admin page: operational verification queue.
 */
import AutoApprovalReview from '../admin/verification/AutoApprovalReview.jsx'
import EnrichmentReview from '../admin/verification/EnrichmentReview.jsx'
import VerificationQueue from '../admin/verification/VerificationQueue.jsx'

export default function VerificationQueuePage() {
  return (
    <div className="mx-auto max-w-7xl space-y-6 px-4 py-6 lg:px-8">
      <VerificationQueue />
      <AutoApprovalReview />
      <EnrichmentReview />
    </div>
  )
}
