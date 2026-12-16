# Database Mapping

Every table in the PostgreSQL schema: which migration creates it, what it holds,
and which backend module reads or writes it. Written for the developers who will
maintain the schema.

Conversion rules are in `DATABASE_MIGRATION.md`. This document is the map.

---

## Reading this

- **Immutable** means the table carries a trigger that raises SQLSTATE `45000`
  on `UPDATE` or `DELETE`. The error handler maps that to HTTP 409 with the
  trigger's own message. These are the records that must survive a dispute.
- **Touched by** names the repository or service module. Controllers never
  reach a table directly.

---

## 001 — Neon starter

| Table | Purpose | Touched by |
| --- | --- | --- |
| `resident_documents` | The Neon starter's own table. Not used by the API; left in place rather than dropped. | — |

---

## 002 — Core (27 tables)

### Accounts and credentials

| Table | Purpose | Notes | Touched by |
| --- | --- | --- | --- |
| `users` | Accounts: name, email, phone, bcrypt password, role, verification status | `auth_version` retires every session issued before a password change. Unique on `lower(email)`. | `userRepository`, `authService`, `sessionService` |
| `password_reset_otps` | Hashed recovery codes | Never a plaintext code; digest only | `otpRepository`, `authService` |
| `password_recovery_audit` | Every recovery attempt | **Immutable** | `authService` |
| `admin_login_otps` | Hashed second-factor codes for administrator sign-in | | `otpRepository`, `authService` |
| `registration_email_otps` | Hashed email-confirmation codes for new registrations | | `otpRepository`, `authService` |
| `rate_limit_events` | Attempt counters keyed by action and caller | Backs login, OTP and OCR limits | `authService`, `ocrService` |
| `admin_action_audit_logs` | Every administrative action and its actor | **Immutable** | `auditRepository` |

### Residents and the masterlist

| Table | Purpose | Notes | Touched by |
| --- | --- | --- | --- |
| `residents` | The barangay masterlist | Status is one of `active`, `inactive`, `moved_out`, `deceased`. Identity names are not editable through the profile API. | `residentRepository`, `residentService`, `residentMatchingService` |
| `resident_field_history` | Field-level change history for a resident record | **Immutable** | `residentRepository` |

### Documents

| Table | Purpose | Notes | Touched by |
| --- | --- | --- | --- |
| `document_types` | The catalogue rows | Only the three supported services are requestable; other rows remain as history | `documentRepository` |
| `document_requests` | One request | Lifecycle `pending → approved → in_progress → ready_for_pickup → released`; rejection only before work starts | `documentRepository`, `documentQueueRepository`, `documentService` |
| `document_request_status_log` | Every status change | **Immutable** | `documentRepository` |
| `business_clearance_details` | The extra fields a Business Clearance needs | Keyed by `document_request_id`. `owner_manager` and `postal_address` are `NOT NULL`. | `documentRepository`, `documentPdfService` |

### Officials and appointments

| Table | Purpose | Notes | Touched by |
| --- | --- | --- | --- |
| `barangay_officials` | Who signs, and their position | Nine seeded in `007`. Updates require `expected_revision` (optimistic concurrency). | `officialService` |
| `appointments` | Resident bookings | Idempotent on a request key, so a double submission returns the existing booking | `appointmentRepository`, `appointmentService` |
| `appointment_settings` | Working hours and capacity | | `appointmentRepository` |
| `appointment_announcements` | Closures and notices attached to dates | | `appointmentRepository` |

### Complaints, notices, notifications

| Table | Purpose | Notes | Touched by |
| --- | --- | --- | --- |
| `complaints` | Filed complaints | Columns are `complaint_text` and `image`, as the clients send them | `complaintRepository`, `complaintService` |
| `announcements` | Barangay notices | Residents see active ones; administrators see all | `announcementService` |
| `user_notifications` | In-app notifications | | `notificationRepository` |
| `notification_logs` | Delivery outcomes | Records `accepted`, `rejected` or `unknown` as it happened | `notificationRepository`, `notificationService` |
| `scheduled_notifications` | The outbox | Claimed with `FOR UPDATE SKIP LOCKED`, so two workers never claim the same row | `notificationRepository`, `notificationService` |

### Verification

| Table | Purpose | Notes | Touched by |
| --- | --- | --- | --- |
| `face_verification_logs` | One verification case per submission | Stores `match_confidence: 0` and `liveness_passed: false` — no score is fabricated | `verificationRepository`, `verificationService` |
| `registration_submissions` | What the applicant submitted | | `verificationRepository` |
| `verification_timelines` | Case history | **Immutable** | `verificationRepository` |
| `verification_review_logs` | Who reviewed, when, and the outcome | **Immutable**; `approval_turnaround_minutes` is computed in the database | `verificationRepository` |
| `ocr_logs` | Text-extraction attempts | `image_path` is always `NULL`: a government ID photograph is not retained for an extraction attempt. `raw_text` is withheld from list responses. | `ocrService` |

---

## 003 — Alerts and dispatch (2 tables)

| Table | Purpose | Touched by |
| --- | --- | --- |
| `admin_alert_reads` | Which administrator has read which alert | `notificationRepository` |
| `scheduled_email_dispatches` | The transactional outbox for email | `notificationService`, `mailService` |

---

## 004 — Document finance and PDFs (12 tables)

Eleven of these twelve are immutable. Money and issued documents are the records
most likely to be disputed, so they are append-only by construction: a fee is
superseded by a new version, never edited.

| Table | Purpose | Notes |
| --- | --- | --- |
| `document_fee_versions` | The fee in force, per document type | **Immutable**. Records the administrator who set it. |
| `document_request_fees` | The fee snapshotted onto a request | **Immutable**. A later fee change never alters what a resident was quoted. |
| `document_requester_checks` | Identity checks performed at the counter | **Immutable** |
| `document_receipts` | Official receipts | **Immutable**. `payment_ref` is also the idempotency key. |
| `document_receipt_events` | Receipt lifecycle | **Immutable** |
| `document_finance_audit` | Financial audit trail | **Immutable** |
| `document_request_policy_snapshots` | The policy in force when a request was decided | **Immutable** |
| `document_requester_contexts` | Who collected, and on whose behalf | **Immutable** |
| `document_eligibility_decisions` | Eligibility outcomes | **Immutable** |
| `document_pdf_artifacts` | Rendered PDF records | **Immutable** |
| `document_pdf_heads` | The current artifact per request | Mutable: a pointer, not a record |
| `document_pdf_events` | Render and release events | **Immutable** |

All touched by `documentRepository` and `documentPdfService`.

---

## 005 — Registration intake (8 tables)

The applicant-facing intake, with its own revision and evidence trail. Fourteen
triggers across these tables enforce immutability, insert-only behaviour and
preservation rules.

| Table | Purpose | Notes |
| --- | --- | --- |
| `registration_intakes` | One application in progress | Association with a case is trigger-enforced |
| `registration_intake_revisions` | Each saved revision | **Immutable**, preserved |
| `registration_intake_evidence` | Evidence attached to a revision | **Immutable**, insert-only, preserved |
| `registration_intake_operations` | Operations performed on an intake | **Immutable**, preserved |
| `registration_intake_manual_photos` | Photographs captured at the counter | No update, no delete |
| `registration_kyc_attempts` | Each identity-check attempt | No delete |
| `registration_kyc_audit` | The audit trail | No update, no delete |
| `registration_kyc_deletions` | Recorded deletions, where one was permitted | The record of a removal outlives the removal |

Touched by `verificationRepository` and `verificationService`.

---

## 006 — Demonstration identities (9 tables)

Two generations of the same idea, both kept because both have rows in the
reference dump: `synthetic_demo_*` and `demo_identity_*`.

| Table | Purpose |
| --- | --- |
| `synthetic_demo_batches` / `demo_identity_batches` | A generated batch, its anchor date and generator version |
| `synthetic_demo_accounts` / `demo_identity_accounts` | Which `users` and `residents` rows are synthetic |
| `demo_identity_residents` | Synthetic masterlist rows |
| `synthetic_demo_operations` / `demo_identity_operations` | Generation operations |
| `synthetic_demo_events` / `demo_identity_events` | Generation events |

`synthetic_demo_accounts` is the exclusion list every operational count in
`analyticsService.ts` subtracts:

```sql
WITH demo AS (SELECT user_id, resident_id FROM synthetic_demo_accounts)
SELECT (SELECT count(*) FROM users u
         WHERE NOT EXISTS (SELECT 1 FROM demo WHERE demo.user_id = u.id)) AS accounts_total,
```

`NOT EXISTS` rather than `NOT IN`, because `document_requests.user_id` and
`face_verification_logs.user_id` are both nullable and `NOT IN` against a set
containing `NULL` silently drops those rows.

Read-only through the API: `demoController.ts` exposes reads only.

---

## 007 / 008 — Reference and fees

No tables. `007` seeds three document types and nine officials, idempotently.
`008` seeds the official fee schedule, and inserts only once an administrator
exists because each fee version records that administrator as the actor.

---

## Totals

| | Count |
| --- | --- |
| Tables created by migrations | 59 |
| Tables live in `public` (including `schema_migrations`) | 60 |
| Triggers | 36 — 29 refusing a write with SQLSTATE `45000`, 7 maintaining `updated_at` |
| Foreign keys | 101 |
| Check constraints | 158 |
| PL/pgSQL functions | 10 |
