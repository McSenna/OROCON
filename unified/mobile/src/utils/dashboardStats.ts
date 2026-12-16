import { ownedAppointments } from '@/src/utils/appointmentWorkflow';
import { ownedComplaints } from '@/src/utils/complaintWorkflow';
import { ownedDocumentRows } from '@/src/utils/documentWorkflow';

export type DashboardStats = { requests: number; appointments: number; complaints: number; pending: number };
type Envelope = { success?: unknown; data?: { requests?: unknown; appointments?: unknown; complaints?: unknown } };

export function parseDashboardStats(userId: number, documents: unknown, appointments: unknown, complaints: unknown): DashboardStats {
  const docs = documents as Envelope | null;
  const appts = appointments as Envelope | null;
  const reports = complaints as Envelope | null;
  const documentRows = docs?.success === true ? ownedDocumentRows(docs.data?.requests, userId) : null;
  const appointmentRows = appts?.success === true ? ownedAppointments(appts.data?.appointments, userId) : null;
  const complaintRows = reports?.success === true ? ownedComplaints(reports.data?.complaints, userId) : null;
  if (!documentRows || !appointmentRows || !complaintRows) throw new Error('Dashboard statistics could not be verified. Please refresh.');
  return {
    requests: documentRows.length,
    appointments: appointmentRows.length,
    complaints: complaintRows.length,
    pending: documentRows.filter(row => row.status === 'pending' || row.status === 'in_progress').length
      + appointmentRows.filter(row => row.status === 'pending').length
      + complaintRows.filter(row => row.status === 'pending' || row.status === 'in_progress').length,
  };
}

export async function loadDashboardStats(
  userId: number,
  request: (url: string, options: { signal?: AbortSignal }) => Promise<{ data: unknown }>,
  signal?: AbortSignal
): Promise<DashboardStats> {
  if (!Number.isSafeInteger(userId) || userId <= 0 || signal?.aborted) throw new Error('Dashboard refresh unavailable.');
  const [documents, appointments, complaints] = await Promise.all([
    request(`/document/user/${userId}`, { signal }),
    request(`/appointment/user/${userId}`, { signal }),
    request(`/complaint/user/${userId}`, { signal }),
  ]);
  return parseDashboardStats(userId, documents.data, appointments.data, complaints.data);
}

export function validateDashboardStats(value: unknown): DashboardStats | null {
  if (!value || typeof value !== 'object') return null;
  const stats = value as DashboardStats;
  if (![stats.requests, stats.appointments, stats.complaints, stats.pending].every(number => Number.isSafeInteger(number) && number >= 0)
    || stats.pending > stats.requests + stats.appointments + stats.complaints) return null;
  return { requests: stats.requests, appointments: stats.appointments, complaints: stats.complaints, pending: stats.pending };
}
