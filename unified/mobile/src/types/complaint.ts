import type { ApiResponse } from '@/src/types/user';

export type ComplaintStatus = 'received' | 'under_review' | 'in_progress' | 'resolved' | 'closed' | 'pending' | 'rejected';
export type ComplaintEvent={event_id:number;event:string;staff_name:string|null;recorded_at:string;status:ComplaintStatus|null;reason:string|null;response:string|null;resolution:string|null;closure_reason:string|null};

export interface Complaint {
  id: number;
  user_id: number;
  category: string;
  reference?:string;
  subject?:string|null;
  resolution?:string|null;
  closure_reason?:string|null;
  history?:ComplaintEvent[];
  history_truncated?:boolean;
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
  replayed?:boolean;
}>;

export type ListComplaintsApiResponse = ApiResponse<{
  complaints?: Complaint[];
}>;
