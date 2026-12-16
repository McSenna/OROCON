import type { ApiResponse } from '@/src/types/user';

export type ComplaintStatus = 'pending' | 'in_progress' | 'resolved' | 'rejected';

export interface Complaint {
  id: number;
  user_id: number;
  category: string;
  complaint_text: string;
  image: string | null;
  status: ComplaintStatus;
  response: string | null;
  revision: string;
  created_at?: string;
  updated_at?: string;
}

export type CreateComplaintApiResponse = ApiResponse<{
  complaint?: Complaint;
}>;

export type ListComplaintsApiResponse = ApiResponse<{
  complaints?: Complaint[];
}>;
