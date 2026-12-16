export type ApplicantStatus = 'unverified' | 'pending' | 'verified' | 'rejected' | 'suspended';
export type RegistrationStatusData = {
  registration_status: ApplicantStatus;
  message: string;
  updated_at: string | null;
  can_resubmit: false;
  requires_fresh_login: boolean;
};

export function loginAccess(body: unknown, status: number): 'resident' | 'status' | 'denied' {
  if (!body || typeof body !== 'object') return 'denied';
  const envelope = body as { success?: unknown; data?: { status_only?: unknown; user?: { role?: unknown; verification_status?: unknown } } };
  if (envelope.data?.status_only === true) return status === 403 && envelope.success === false ? 'status' : 'denied';
  return status === 200 && envelope.success === true && envelope.data?.user?.role === 'resident'
    && envelope.data.user.verification_status === 'verified' ? 'resident' : 'denied';
}

export function parseRegistrationStatus(raw: unknown): RegistrationStatusData | null {
  if (!raw || typeof raw !== 'object') return null;
  const data = raw as Record<string, unknown>;
  if (!['unverified', 'pending', 'verified', 'rejected', 'suspended'].includes(String(data.registration_status))
    || typeof data.message !== 'string' || data.message.trim() === ''
    || data.can_resubmit !== false || data.requires_fresh_login !== (data.registration_status === 'verified')
    || (data.updated_at !== null && typeof data.updated_at !== 'string')) return null;
  return data as RegistrationStatusData;
}
