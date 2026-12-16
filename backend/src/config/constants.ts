/**
 * Domain constants taken from the authoritative schema and the legacy
 * implementation. These are the values the database CHECK constraints enforce;
 * keep them in step with migrations/002_core.sql.
 */

export const USER_ROLES = ["admin", "resident"] as const;
export type UserRole = (typeof USER_ROLES)[number];

export const USER_VERIFICATION_STATUSES = [
  "unverified",
  "pending",
  "verified",
  "rejected",
  "suspended",
] as const;
export type UserVerificationStatus = (typeof USER_VERIFICATION_STATUSES)[number];

// -- Appointments -------------------------------------------------------------

/**
 * Statuses the legacy AppointmentWorkflowService accepts. `no_show` exists in
 * the database enum but was never reachable through the API, and that is
 * preserved here rather than silently widened.
 */
export const APPOINTMENT_STATUSES = ["pending", "approved", "completed", "cancelled", "rejected"] as const;
export type AppointmentStatus = (typeof APPOINTMENT_STATUSES)[number];

/** Statuses that hold a slot. Matches AppointmentWorkflowService::OCCUPY. */
export const APPOINTMENT_OCCUPYING_STATUSES = ["pending", "approved", "completed"] as const;

/** Allowed transitions. Matches AppointmentWorkflowService::canTransition. */
export const APPOINTMENT_TRANSITIONS: Record<AppointmentStatus, readonly AppointmentStatus[]> = {
  pending: ["approved", "cancelled", "rejected"],
  approved: ["completed", "cancelled"],
  completed: [],
  cancelled: [],
  rejected: [],
};

export const APPOINTMENT_SLOT_MINUTES = 30;
export const DEFAULT_WORKING_START = "08:00:00";
export const DEFAULT_WORKING_END = "17:00:00";
/** How far forward booking may roll to find a free slot. */
export const APPOINTMENT_SEARCH_DAYS = 120;

// -- Documents ----------------------------------------------------------------

export const DOCUMENT_STATUSES = [
  "pending",
  "approved",
  "rejected",
  "in_progress",
  "ready_for_pickup",
  "released",
] as const;
export type DocumentStatus = (typeof DOCUMENT_STATUSES)[number];

/** Approved document lifecycle. A rejected or released request is terminal. */
export const DOCUMENT_TRANSITIONS: Record<DocumentStatus, readonly DocumentStatus[]> = {
  pending: ["approved", "rejected"],
  approved: ["in_progress", "rejected"],
  in_progress: ["ready_for_pickup"],
  ready_for_pickup: ["released"],
  released: [],
  rejected: [],
};

export const DOCUMENT_CATALOG = [
  "Barangay Business Clearance",
  "Barangay Certification",
  "Certificate of Indigency",
] as const;
export type DocumentTypeName = (typeof DOCUMENT_CATALOG)[number];

/** The document that carries business_clearance_details. */
export const BUSINESS_CLEARANCE = "Barangay Business Clearance";
export const BUSINESS_APPLICATION_TYPES = ["new", "renewal"] as const;

/**
 * Official fee schedule, in integer centavos. The authoritative copy lives in
 * document_fee_versions; this is only the seed reference used by
 * migrations/008 and the fee-seed script. Never read fees from here at
 * request time — always from the database.
 */
export const OFFICIAL_FEE_SCHEDULE_CENTAVOS: Record<DocumentTypeName, number> = {
  "Barangay Business Clearance": 15_000,
  "Barangay Certification": 7_000,
  "Certificate of Indigency": 0,
};

// -- Complaints ---------------------------------------------------------------

export const COMPLAINT_STATUSES = [
  "received",
  "under_review",
  "in_progress",
  "resolved",
  "closed",
  "pending",
  "rejected",
] as const;
export type ComplaintStatus = (typeof COMPLAINT_STATUSES)[number];

/**
 * `pending` and `rejected` are legacy statuses kept for compatibility with rows
 * written by the previous system: they are accepted as a starting point but are
 * not a destination for new transitions.
 */
export const COMPLAINT_TRANSITIONS: Record<ComplaintStatus, readonly ComplaintStatus[]> = {
  received: ["under_review", "in_progress", "resolved", "closed"],
  under_review: ["in_progress", "resolved", "closed"],
  in_progress: ["resolved", "closed"],
  resolved: ["closed"],
  closed: [],
  pending: ["under_review", "in_progress", "resolved", "closed"],
  rejected: ["closed"],
};

// -- Verification -------------------------------------------------------------

export const VERIFICATION_LOG_STATUSES = [
  "pending",
  "under_review",
  "verified",
  "failed",
  "manually_approved",
  "manually_rejected",
  "auto_approved",
] as const;
export type VerificationLogStatus = (typeof VERIFICATION_LOG_STATUSES)[number];

/** The only government IDs the registration workflow supports. */
export const SUPPORTED_ID_TYPES = ["national_id", "drivers_license", "postal_id"] as const;
export type SupportedIdType = (typeof SUPPORTED_ID_TYPES)[number];

// -- Notifications ------------------------------------------------------------

export const NOTIFICATION_TYPES = ["email", "sms"] as const;
export const SCHEDULED_NOTIFICATION_STATUSES = ["pending", "sent", "failed", "cancelled"] as const;
export const ADMIN_ALERT_SOURCES = ["appointment", "document", "complaint", "verification"] as const;
export type AdminAlertSource = (typeof ADMIN_ALERT_SOURCES)[number];

// -- Shared -------------------------------------------------------------------

export const REQUEST_SOURCES = ["online", "walk_in"] as const;
export const MAX_PAGE_SIZE = 100;
export const DEFAULT_PAGE_SIZE = 20;
