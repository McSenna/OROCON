import type { Appointment, AppointmentAvailability } from '@/src/types/appointment';
const statuses = ['pending', 'approved', 'completed', 'cancelled', 'rejected', 'no_show'];
export function createAppointmentRequestScope(initialAccount?: number) {
  let account = initialAccount, generation = 0;
  return {
    select: (nextAccount?: number) => { account = nextAccount; generation++; },
    begin: () => ({ account, generation: ++generation }),
    cancel: () => { generation++; },
    isCurrent: (token: { account?: number; generation: number }, expectedAccount?: number) =>
      token.account === account && account === expectedAccount && token.generation === generation,
  };
}
export function ownedAppointments(value: unknown, userId: number): Appointment[] | null {
  if (!Array.isArray(value) || !value.every((row) => row && Number(row.user_id) === userId && Number.isSafeInteger(Number(row.id)) && Number(row.id) > 0
    && typeof row.reason === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(row.appointment_date) && statuses.includes(row.status)
    && typeof row.start_time === 'string' && typeof row.end_time === 'string')) return null;
  return value as Appointment[];
}
export function appointmentAvailability(value: unknown, date: string): AppointmentAvailability | null {
  if (!value || typeof value !== 'object') return null;
  const row = value as AppointmentAvailability;
  if (row.date !== date || row.settings?.date !== date || row.timezone !== 'Asia/Manila' || !Number.isInteger(row.duration_minutes) || row.duration_minutes < 5 || row.duration_minutes > 480 || row.auto_assign !== true
    || typeof row.settings?.is_unavailable !== 'boolean' || !Array.isArray(row.slots) || !Array.isArray(row.announcements)
    || !row.slots.every((slot) => typeof slot?.available === 'boolean' && /^(?:[01]\d|2[0-3]):[0-5]\d:00$/.test(slot.start) && /^(?:[01]\d|2[0-3]):[0-5]\d:00$/.test(slot.end))
    || !row.announcements.every((notice) => notice.date === date && typeof notice.message === 'string' && ['info', 'warning', 'unavailable'].includes(notice.type))
    || row.available_count !== row.slots.filter((slot) => slot.available).length) return null;
  return row;
}

export function appointmentOfficials(value: unknown): import('@/src/types/appointment').AppointmentOfficial[] | null {
  if (!Array.isArray(value) || !value.every((row) => row && Number.isSafeInteger(Number(row.id)) && Number(row.id)>0
    && typeof row.full_name==='string' && row.full_name.trim()!=='' && typeof row.position==='string' && row.position.trim()!=='')) return null;
  return value.map((row) => ({ id:Number(row.id), full_name:row.full_name.trim(), position:row.position.trim() })) as import('@/src/types/appointment').AppointmentOfficial[];
}

export function validAppointmentOfficial(value: unknown, officials: import('@/src/types/appointment').AppointmentOfficial[]): value is number {
  return typeof value==='number' && Number.isSafeInteger(value) && officials.some((official) => official.id===value);
}
