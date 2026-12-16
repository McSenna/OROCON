/**
 * Why a finance control on the Cashier & pricing page is disabled right now.
 * Each function returns plain-language reasons; an empty list means the
 * control may be used. The page derives `disabled` from these lists so the
 * explanation can never drift from the actual state. The server rechecks
 * every permission and precondition; these lists grant nothing.
 */
const RECONCILE = 'An earlier operation is unconfirmed; reconcile it first.'
const REQUESTER_CHECK = 'Record a verified requester check for processing first.'

export function cashCollectionBlockers({ summary, processingReady, cashAmount, cashConfirmed, mutationBlocked }) {
  const out = []
  if (mutationBlocked) out.push(RECONCILE)
  if (!summary.can_record_cash) out.push('This account does not have cashier and receipt permissions.')
  if (summary.receipt) out.push('A payment record already exists for this request.')
  if (summary.request_status !== 'ready_for_pickup') out.push(`The document is ${String(summary.request_status ?? 'not loaded').replaceAll('_', ' ')}; cash is recorded when it is ready for pickup.`)
  if (!processingReady) out.push(REQUESTER_CHECK)
  if (!cashAmount) out.push('Enter the cash received.')
  if (!cashConfirmed) out.push('Tick the confirmation that you actually received the cash.')
  return out
}

export function requesterOutcomeBlockers({ summary, review, policy, mutationBlocked }) {
  const out = []
  if (mutationBlocked) out.push(RECONCILE)
  if (!summary) out.push('Load a document request first.')
  else if (!review) out.push('No approved requirements policy is configured for this request.')
  if (!policy) out.push('Enter the approved requester policy reference.')
  return out
}

export function eligibilityBlockers({ summary, processingReady, mutationBlocked }) {
  const out = []
  if (mutationBlocked) out.push(RECONCILE)
  if (!summary) out.push('Load a document request first.')
  else if (!processingReady) out.push(REQUESTER_CHECK)
  return out
}
