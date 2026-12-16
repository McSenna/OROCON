import type { ServiceCapabilities, VerificationStatus } from '../types/user';

type Tone = 'success' | 'warning' | 'danger' | 'info';
export type VerificationPresentation = { label: string; subtitle: string; tone: Tone };

/** Display only. Never grants services, proves linkage, or changes authentication. */
export function verificationPresentation(
  status: VerificationStatus | string,
  assurance?: ServiceCapabilities['identity_assurance'] | string,
): VerificationPresentation {
  switch (status) {
    case 'verified':
      if (assurance === 'full') return {
        label: 'Account approved', subtitle: 'Identity verified. Available services follow your account permissions.', tone: 'success',
      };
      if (assurance === 'name_only') return {
        label: 'Account approved', subtitle: 'Additional identity verification is required for documents and appointments.', tone: 'warning',
      };
      return {
        label: 'Account approved',
        subtitle: assurance === 'restricted'
          ? 'Service access is restricted. Contact the barangay office.'
          : 'Identity assurance is unavailable. Refresh your account status to confirm service access.',
        tone: 'warning',
      };
    case 'pending': return { label: 'Awaiting review', subtitle: 'Your submission is awaiting administrator review.', tone: 'warning' };
    case 'rejected': return { label: 'Submission rejected', subtitle: 'Open Verification Center for review details and next steps.', tone: 'danger' };
    case 'suspended': return { label: 'Account suspended', subtitle: 'Service access is suspended. Contact the barangay office.', tone: 'danger' };
    default: return { label: 'Verification needed', subtitle: 'Complete identity verification and await administrator review.', tone: 'info' };
  }
}
