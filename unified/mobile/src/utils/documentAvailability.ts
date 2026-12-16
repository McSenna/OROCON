import type { DocumentTypeOption } from '@/src/types/document'

/** Mirrors existing submission prerequisites; grants no policy/financial authority. */
export function documentAvailability(type: DocumentTypeOption | null) {
  const requirements = !!type?.policy?.configured && /^[a-f0-9]{64}$/.test(type.policy.sha256 ?? '')
  const fee = typeof type?.fee?.id === 'string' && type.fee.id.trim().length > 0
    && Number.isSafeInteger(type?.fee?.amount_centavos) && Number(type?.fee?.amount_centavos) >= 0
  return {ready:requirements && fee, message:!requirements && !fee
    ? 'Awaiting approved requirements and a current fee policy.'
    : !requirements ? 'Awaiting approved document requirements.'
    : !fee ? 'Awaiting a current approved fee or explicit free-document policy.'
    : 'Available under the current approved requirements and fee policy.'}
}
