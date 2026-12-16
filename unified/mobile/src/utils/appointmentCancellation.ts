import type { AppointmentStatus } from '@/src/types/appointment';

export interface CancellationApiResponse {
  success: boolean;
  message?: string;
  data?: { id?: number; status?: AppointmentStatus };
}

export function canResidentCancel(status: AppointmentStatus): boolean {
  return status === 'pending' || status === 'approved';
}

/** The server decides time eligibility; the client only validates the response contract. */
export async function submitAppointmentCancellation(
  api: { post: (path: string, body: { id: number }) => Promise<{ data: CancellationApiResponse }> },
  appointmentId: number | string,
): Promise<void> {
  const id = typeof appointmentId === 'number'
    ? appointmentId
    : typeof appointmentId === 'string' && /^[1-9][0-9]*$/.test(appointmentId) ? Number(appointmentId) : NaN;
  if (!Number.isSafeInteger(id) || id < 1) throw new Error('Invalid appointment id.');
  const response = await api.post('/appointment/cancel', { id });
  const body = response.data;
  if (!body?.success || body.data?.id !== id || body.data?.status !== 'cancelled') {
    throw new Error(body?.message || 'The cancellation could not be confirmed. Refresh your appointments.');
  }
}
