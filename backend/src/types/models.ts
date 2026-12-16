/**
 * Row shapes as they come back from PostgreSQL via node-postgres.
 *
 * Driver mapping notes:
 *   - bigint and numeric arrive as strings (JS numbers cannot hold them
 *     losslessly), so those fields are typed `string`;
 *   - date and time arrive as strings because the queries cast them with
 *     ::text, which keeps a `date` column from drifting a day across timezones;
 *   - timestamptz arrives as a Date.
 */
import type {
  AppointmentStatus,
  ComplaintStatus,
  DocumentStatus,
  UserRole,
  UserVerificationStatus,
  VerificationLogStatus,
} from "../config/constants.ts";

export type UserRow = {
  id: number;
  name: string;
  email: string;
  phone_number: string;
  password: string;
  auth_version: string;
  profile_photo: string | null;
  role: UserRole;
  verification_status: UserVerificationStatus;
  verification_updated_at: Date | null;
  verification_notes: string | null;
  created_at: Date;
  updated_at: Date;
};

/** A user without the password hash. Never send UserRow to a client. */
export type PublicUser = {
  id: number;
  name: string;
  email: string;
  phone_number: string;
  profile_photo: string | null;
  role: UserRole;
  verification_status: UserVerificationStatus;
  created_at: Date;
};

export type ResidentRow = {
  id: number;
  user_id: number | null;
  first_name: string | null;
  middle_name: string | null;
  last_name: string | null;
  suffix: string | null;
  birthdate: string | null;
  place_of_birth: string | null;
  gender: string | null;
  civil_status: string | null;
  nationality: string | null;
  occupation: string | null;
  educational_attainment: string | null;
  masterlist_status: string;
  resident_code: string | null;
  height: string | null;
  weight: string | null;
  weight_unit: string | null;
  record_source: string;
  address: string | null;
  house_no: string | null;
  purok: string | null;
  contact_number: string | null;
  face_image: string | null;
  verification_status: "pending" | "verified" | "rejected";
  created_at: Date;
};

export type AppointmentRow = {
  id: number;
  user_id: number;
  resident_id: number | null;
  request_source: "online" | "walk_in";
  created_by: number | null;
  reason: string;
  appointment_date: string;
  start_time: string;
  end_time: string;
  status: AppointmentStatus;
  official_id: number | null;
  official_name_snapshot: string | null;
  official_position_snapshot: string | null;
  rejection_reason: string | null;
  created_at: Date;
};

export type AppointmentSettingsRow = {
  date: string;
  start_working_time: string;
  end_working_time: string;
  uses_default: boolean;
};

export type AppointmentAnnouncementRow = {
  id: number;
  date: string;
  message: string;
  type: "info" | "warning" | "unavailable";
  created_at: Date;
};

export type BarangayOfficialRow = {
  id: number;
  full_name: string;
  position: string;
  is_active: boolean;
  appointment_eligible: boolean;
  created_at: Date;
  updated_at: Date;
};

export type DocumentTypeRow = {
  id: number;
  name: string;
  description: string | null;
  is_active: boolean;
  created_at: Date;
  updated_at: Date;
};

export type DocumentRequestRow = {
  id: number;
  user_id: number | null;
  resident_id: number | null;
  request_source: "online" | "walk_in";
  created_by: number | null;
  document_type: string;
  purpose: string;
  status: DocumentStatus;
  admin_notes: string | null;
  created_at: Date;
  updated_at: Date;
  processed_at: Date | null;
  approved_by: number | null;
};

export type BusinessClearanceDetailsRow = {
  id: number;
  document_request_id: number;
  application_type: "new" | "renewal";
  business_name: string;
  business_location: string;
  owner_manager: string;
  postal_address: string;
};

export type DocumentStatusLogRow = {
  id: string;
  document_request_id: number;
  previous_status: string | null;
  new_status: string;
  actor_id: number | null;
  created_at: Date;
};

export type DocumentFeeVersionRow = {
  sequence_id: string;
  id: string;
  document_type: string;
  amount_centavos: number;
  currency: string;
  policy_ref: string;
  actor_id: number;
  created_at: Date;
};

export type DocumentRequestFeeRow = {
  request_id: number;
  fee_version_id: string | null;
  amount_centavos: number | null;
  currency: string;
  created_at: Date;
};

export type DocumentReceiptRow = {
  id: string;
  receipt_number: string;
  request_id: number;
  owner_user_id: number | null;
  resident_id: number | null;
  amount_centavos: number;
  currency: string;
  payment_ref: string;
  evidence_sha256: string;
  actor_id: number;
  created_at: Date;
};

export type ComplaintRow = {
  id: number;
  user_id: number;
  resident_id: number | null;
  request_source: "online" | "walk_in";
  created_by: number | null;
  category: string;
  subject: string | null;
  complaint_text: string;
  image: string | null;
  status: ComplaintStatus;
  response: string | null;
  resolution: string | null;
  closure_reason: string | null;
  created_at: Date;
  updated_at: Date;
};

export type UserNotificationRow = {
  id: string;
  user_id: number;
  title: string;
  message: string;
  created_at: Date;
};

export type NotificationLogRow = {
  id: number;
  user_id: number | null;
  retry_of_id: number | null;
  type: "email" | "sms";
  recipient: string;
  message: string;
  status: "success" | "failed";
  provider_response: string | null;
  payload_json: Record<string, unknown> | null;
  template_type: string | null;
  retry_count: number;
  max_retries: number;
  created_at: Date;
};

export type ScheduledNotificationRow = {
  id: number;
  user_id: number | null;
  type: "email" | "sms";
  recipient: string;
  payload_json: Record<string, unknown>;
  template_type: string | null;
  scheduled_for: Date;
  status: "pending" | "sent" | "failed" | "cancelled";
  created_at: Date;
};

export type AnnouncementRow = {
  id: number;
  title: string;
  message: string;
  is_active: boolean;
  created_at: Date;
  updated_at: Date;
};

export type FaceVerificationLogRow = {
  id: number;
  user_id: number | null;
  selfie_path: string | null;
  government_id_type: string | null;
  government_id_path: string | null;
  ocr_data_json: string | null;
  liveness_passed: boolean;
  face_detected: boolean;
  match_confidence: number;
  verification_status: VerificationLogStatus;
  masterlist_match_status: string | null;
  matched_resident_id: number | null;
  masterlist_match_reason: string | null;
  verification_notes: string | null;
  reviewed_by: number | null;
  reviewed_at: Date | null;
  review_notes: string | null;
  failure_reason: string | null;
  risk_level: string;
  approval_turnaround_minutes: number | null;
  created_at: Date;
};

export type VerificationTimelineRow = {
  id: number;
  user_id: number | null;
  verification_log_id: number | null;
  event_type: string;
  event_title: string;
  event_description: string | null;
  created_at: Date;
};

export type AdminAuditLogRow = {
  id: string;
  action_type: string;
  actor_user_id: number;
  target_user_id: number | null;
  metadata_json: Record<string, unknown> | null;
  created_at: Date;
};

export type OcrLogRow = {
  id: number;
  user_id: number | null;
  id_type: string;
  extracted_name: string | null;
  extracted_address: string | null;
  extracted_birthdate: string | null;
  extracted_id_number: string | null;
  confidence: "high" | "medium" | "low";
  raw_text: string | null;
  image_path: string | null;
  processing_time_ms: number | null;
  status: "success" | "failed";
  created_at: Date;
};

/** The authenticated caller, as resolved by the session middleware. */
export type AuthenticatedUser = {
  id: number;
  name: string;
  email: string;
  role: UserRole;
  verificationStatus: UserVerificationStatus;
  authVersion: string;
};

/** What a registrant submitted about themselves, kept as it was submitted. */
export type RegistrationSubmissionRow = {
  id: number;
  user_id: number;
  verification_log_id: number | null;
  submitted_name: string;
  first_name: string | null;
  middle_name: string | null;
  last_name: string | null;
  suffix: string | null;
  email: string;
  phone_number: string;
  birthdate: string | null;
  place_of_birth: string | null;
  gender: string | null;
  house_no: string | null;
  address: string | null;
  purok: string | null;
  submitted_id_number: string | null;
  created_at: Date;
};

/** One recorded decision or step in a verification review. Append-only. */
export type VerificationReviewLogRow = {
  id: number;
  verification_log_id: number;
  admin_id: number | null;
  action: string;
  previous_status: string | null;
  new_status: string | null;
  notes: string | null;
  created_at: Date;
};
