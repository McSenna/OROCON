/**
 * OROCONNECT — appointment payloads (Core PHP API).
 */

import type { ApiResponse } from '@/src/types/user';

export type AppointmentStatus = 'pending' | 'approved' | 'completed' | 'cancelled' | 'rejected' | 'no_show';

export interface AppointmentOfficial {
  id: number;
  full_name: string;
  position: string;
}

export interface Appointment {
  id: number;
  user_id: number;
  reason: string;
  reference?: string;
  location?: string;
  appointment_date: string;
  start_time: string;
  end_time: string;
  status: AppointmentStatus;
  created_at?: string;
  requested_date?: string;
  official_id?: number | null;
  official_name_snapshot?: string | null;
  official_position_snapshot?: string | null;
  rejection_reason?: string | null;
}

export interface CreateAppointmentResponseData {
  appointment: Appointment;
}

export interface ListAppointmentsResponseData {
  appointments: Appointment[];
}

export interface AppointmentAvailability {
  date: string;
  timezone: 'Asia/Manila';
  auto_assign: true;
  duration_minutes: number;
  available_count: number;
  settings: { date: string; is_unavailable: boolean; unavailable_note: string; start_working_time: string; end_working_time: string };
  announcements: { id: number; date: string; message: string; type: 'info' | 'warning' | 'unavailable' }[];
  slots: { start: string; end: string; available: boolean }[];
}

export interface AppointmentOfficialsResponseData { officials: AppointmentOfficial[]; }

export type CreateAppointmentApiResponse = ApiResponse<CreateAppointmentResponseData>;
export type ListAppointmentsApiResponse = ApiResponse<ListAppointmentsResponseData>;
export type AppointmentOfficialsApiResponse = ApiResponse<AppointmentOfficialsResponseData>;
