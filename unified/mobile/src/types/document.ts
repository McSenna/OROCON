/**
 * OROCONNECT — document request types (matches PHP / MySQL).
 */

import type { ApiResponse } from '@/src/types/user';

/** Status values must match backend ENUM */
export type DocumentRequestStatus =
  | 'pending'
  | 'approved'
  | 'rejected'
  | 'in_progress'
  | 'ready_for_pickup'
  | 'released';

/** One row from `document_types` (GET /documents/types) */
export interface PurposeOption {
  value: string;
  label: string;
  custom?: boolean;
}

export interface DocumentTypeOption {
  id: number;
  name: string;
  description?: string | null;
  is_active?: number;
  purpose_options: PurposeOption[];
  purposes_provisional?: boolean;
  applicant?: { state: 'available'; fields: Record<string, string | null>; correction_instructions: string };
  policy?: { configured: boolean; version?: string; sha256?: string; required_resident_fields?: string[]; supporting_requirements?: { id: string; label: string }[]; representatives_allowed?: boolean };
  fee?: { id: string; amount_centavos: number; currency: 'PHP'; policy_ref: string } | null;
}

/** One row from `document_requests` */
export interface DocumentRequest {
  id: number;
  document_type: string;
  purpose: string;
  status: DocumentRequestStatus;
  /** Present when loaded from API list */
  user_id?: number;
  created_at?: string;
}

/** `data` shape for POST /document/create success */
export interface CreateDocumentResponseData {
  request: DocumentRequest & { user_id: number };
}

/** `data` shape for GET /document/user/{id} success */
export interface ListDocumentsResponseData {
  requests: DocumentRequest[];
}

export interface DocumentTypesResponseData {
  document_types: DocumentTypeOption[];
  purpose_options_provisional?: boolean;
}

export type CreateDocumentApiResponse = ApiResponse<CreateDocumentResponseData>;
export type ListDocumentsApiResponse = ApiResponse<ListDocumentsResponseData>;
export type DocumentTypesApiResponse = ApiResponse<DocumentTypesResponseData>;
