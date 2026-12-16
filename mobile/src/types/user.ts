/**
 * OROCONNECT — shared types for auth / user payloads from the PHP API.
 */

/** Role values must match backend ENUM: admin | staff | resident */
export type UserRole = 'admin' | 'staff' | 'resident';

/** Resident lifecycle gate — matches users.verification_status */
export type VerificationStatus = 'unverified' | 'pending' | 'verified' | 'rejected' | 'suspended';

export interface ServiceCapabilities {
  document_requests: boolean;
  appointments: boolean;
  complaints: boolean;
  identity_assurance: 'full' | 'name_only' | 'restricted' | 'unavailable';
}

/** Logged-in user (password is never returned by the API). */
export interface User {
  id: number;
  name: string;
  email: string;
  phone_number?: string;
  role: UserRole;
  verification_status?: VerificationStatus;
  /** Advisory server-derived access; every mutation still enforces backend gates. */
  service_capabilities?: ServiceCapabilities;
  verification_updated_at?: string | null;
  verification_notes?: string | null;
  /** Cosmetic resident avatar path (users.profile_photo). Null/absent = initials avatar. */
  profile_photo?: string | null;
  /** Optional: backend includes created_at on login response */
  created_at?: string;
}

/** Standard envelope from Core PHP `jsonResponse()` */
export interface ApiResponse<T = unknown> {
  success: boolean;
  message: string;
  data: T;
}

/** `data` shape for POST /login success */
export interface LoginSuccessData {
  user: User;
}
