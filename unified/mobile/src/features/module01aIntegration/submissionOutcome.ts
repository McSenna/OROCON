/** Navigation only. A pending receipt never grants an authenticated resident session. */
export function registrationSubmissionOutcome(value: unknown): 'approved' | 'manual' | 'enhanced' | null {
  if (!value || typeof value !== 'object' || Array.isArray(value)) return null;
  const r = value as Record<string, unknown>;
  if (r.registration_status === 'verified' && r.automatic_activation === true
    && r.workflow_state === 'auto_approved' && r.submission_recorded === true
    && r.requires_fresh_login === true && typeof r.intake_id === 'string'
    && /^[a-f0-9]{32}$/.test(r.intake_id)
    && Number.isSafeInteger(r.revision) && (r.revision as number) >= 1) return 'approved';
  if (r.registration_status !== 'pending' || r.automatic_activation !== false || r.submission_recorded !== true
    || r.requires_fresh_login !== true || typeof r.intake_id !== 'string' || !/^[a-f0-9]{32}$/.test(r.intake_id)
    || !Number.isSafeInteger(r.revision) || (r.revision as number) < 1) return null;
  if (r.workflow_state === 'admin_review' && r.biometric_status === 'not_required') return 'manual';
  if (r.workflow_state === 'awaiting_biometrics' && r.biometric_status !== 'not_required') return 'enhanced';
  return null;
}
