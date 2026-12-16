# Feature and Endpoint Matrix

Every feature the system offers, the endpoints that serve it, the backend
modules behind it, and the client screens that use it. Written for the
developers who will extend or debug any one of those layers.

Status key:

- **Complete** — implemented and exercised; evidence in `TEST_REPORT.md`
- **Implemented, unexercised** — written and typechecked, but no test has run
  against it (most administrative routes, which need an administrator account)
- **Blocked** — cannot work until something outside the code is supplied
- **Deliberately absent** — a decision, with its reason in `SYSTEM_AUDIT.md`

---

## Accounts and sign-in

| Feature | Endpoints | Backend | Clients | Status |
| --- | --- | --- | --- | --- |
| Register a resident account | `POST /register` | `authService.registerResident` | mobile registration, web | Complete |
| Confirm the email address | `POST /register/email-otp/request`, `/verify` | `authService.generateEmailOtp`, `verifyEmailOtp`, `otpRepository` | mobile registration | Implemented, unexercised |
| Sign in | `POST /login` | `authService.authenticate`, `sessionService` | all | Complete |
| Administrator second factor | `POST /admin/auth/verify-otp`, `/resend-otp` | `authService.verifyAdminOtp`, `resendAdminOtp` | web login | Implemented, unexercised |
| Sign out | `POST /logout` | `authService.recordLogout` | all | Implemented, unexercised |
| Who am I | `GET /me` | `authService.getAuthenticatedUser` | all | Complete (guard verified) |
| Change own password | `POST /profile/change-password` | `authService.changePassword` | web, mobile | Implemented, unexercised |
| Password recovery | `POST /password/recovery/request`, `/verify`, `/complete` | `authService.requestPasswordReset`, `verifyPasswordResetOtp`, `resetPassword` | web, mobile | Implemented, unexercised |
| Security token bootstrap | `GET /csrf-token` | `middleware/csrf` | all | Complete |

Account enumeration is prevented across all of these: a request for a code, a
password reset and a failed sign-in read identically whether or not the address
is registered.

---

## Resident profile

| Feature | Endpoints | Backend | Clients | Status |
| --- | --- | --- | --- | --- |
| View own profile | `GET /profile`, `GET /resident/profile[/:id]` | `profileService.getProfile`, `residentService.getOwnProfile` | mobile, web | Complete (guard verified) |
| Update own profile | `POST /profile/update` | `profileService.updateProfile` | mobile, web | Implemented, unexercised |
| Profile photo | `POST /profile/photo`, `/photo/remove`, `GET /profile/photo` | `profileService.setProfilePhoto`, `removeProfilePhoto`, `readProfilePhoto`, `storageService` | mobile, web | Implemented, unexercised |
| Own service history | `GET /resident/history` | `residentService.getResidentServiceHistory` | mobile | Implemented, unexercised |

Identity names (first, middle, last, suffix) are **not** in the editable field
map. A resident cannot rename themselves on the masterlist; that is an
administrative action with its own audit trail.

---

## The masterlist

| Feature | Endpoints | Backend | Clients | Status |
| --- | --- | --- | --- | --- |
| List residents | `GET /residents` | `residentService.listMasterlist` | `Residents.jsx`, `WalkInDocumentModal.jsx` | Implemented, unexercised |
| One resident | `GET /resident/:id` | `residentService.getResident` | web | Implemented, unexercised |
| Create a record | `POST /admin/resident/create` | `residentService.createResidentRecord` | web | Implemented, unexercised |
| Update a record | `POST /admin/resident/update` | `residentService.updateResidentProfile` | web | Implemented, unexercised |
| Change status | `POST /admin/resident/status` | `residentService.changeMasterlistStatus` | web | Implemented, unexercised |
| Export | `GET /admin/masterlist/export` | `residentService.exportMasterlist` | web | Implemented, unexercised |
| A resident's documents / appointments / complaints | `GET /admin/residents/:id/{documents,appointments,complaints}` | the three services | web | Implemented, unexercised |
| Enrichment proposals | `GET /admin/enrichment-proposals`, `POST /admin/enrichment/{approve,reject}` | `residentService.listEnrichmentProposals`, `decideEnrichmentProposal` | web | Implemented, unexercised |

Creating a record takes an advisory lock on the normalised name, shared with
registration, so two administrators cannot create the same person concurrently
and a registration cannot slip between the check and the insert. A likely
duplicate returns a warning the administrator must acknowledge rather than being
silently merged or silently duplicated.

Export escapes values that would otherwise be read as formulas by a spreadsheet.

---

## Documents

| Feature | Endpoints | Backend | Clients | Status |
| --- | --- | --- | --- | --- |
| Catalogue with purposes and fees | `GET /documents/types` | `documentService.getDocumentCatalogue`, `config/documentPurposes` | `RequestDocument.jsx`, `RequestDocumentScreen.tsx`, `WalkInDocumentModal.jsx` | Complete |
| Submit a request | `POST /documents/request`, `POST /document/create` | `documentService.createDocumentRequest` | mobile, web | Implemented, unexercised |
| Own requests | `GET /documents/my-requests[/:id]`, `/documents/history`, `/document/user/:id`, `/document/:id` | `documentService.listRequestsForUser` | mobile, web | Implemented, unexercised |
| Administrative queue | `GET /admin/documents/queue` | `documentQueueRepository.readQueue` | `DocumentQueue.jsx` | Implemented, unexercised (SQL and search escaping verified) |
| Approve / reject / advance | `POST /admin/documents/{approve,reject,update-status}` (and `/:id/…`) | `documentService.changeStatus` | `DocumentQueue.jsx` | Implemented, unexercised |
| Walk-in request | `POST /admin/document-request/create` | `documentService.createWalkInRequest` | `WalkInDocumentModal.jsx` | Implemented, unexercised |
| Receipt | `POST /admin/document-request/receipt`, `GET /document/:id/receipt` | `documentService.issueReceipt` | web | Implemented, unexercised |
| Verify the requester | `POST /admin/document-request/verify-requester` | `documentService.verifyRequester` | web | Implemented, unexercised |
| Document types administration | `GET /admin/document-types`, `POST /admin/document-type/{create,update,status,fee}` | `documentService` | `DocumentTypes.jsx` | Implemented, unexercised |

Each request snapshots the fee in force, so a later fee change never alters what
a resident was quoted. Status changes carry the status the administrator was
looking at (`expected_status`) and are applied with a compare-and-set, so a
decision made against a stale screen is rejected rather than silently
overwriting someone else's.

### Printing

| Document | Endpoint | Template | Status |
| --- | --- | --- | --- |
| Barangay Certification | `GET /admin/document-request/:id/certification-pdf` | `certification.pdf` | Complete (renders) |
| Certificate of Indigency | `…/indigency-pdf` | `certificate-of-indigency.pdf` | Complete (renders) |
| Barangay Business Clearance | `…/business-clearance-pdf` | `barangay-business-clearance.pdf` | Complete (renders) |
| Barangay Clearance | `…/clearance-pdf`, `…/clearance-preview` | `barangay-clearance.pdf` | **Blocked** — template absent from the repository; returns 503 naming it |

All three installed templates are A4 (595×842), matching the coordinate maps
recovered from the legacy print policy, and `pdf-lib`'s `setCharacterSqueeze`
reproduces the legacy horizontal condensing.

---

## Appointments

| Feature | Endpoints | Backend | Clients | Status |
| --- | --- | --- | --- | --- |
| Book | `POST /appointment/create` | `appointmentService.bookAppointment` | mobile | Implemented, unexercised |
| Own appointments | `GET /appointment/user/:id`, `/appointment/:id` | `appointmentService` | mobile | Implemented, unexercised |
| Availability | `GET /appointment/availability` | `appointmentService` | mobile | Implemented, unexercised |
| Administrative list and decisions | `GET /appointments`, `POST /admin/appointment/*` | `appointmentService` | web | Implemented, unexercised |
| Officials | `GET /officials`, `GET /admin/officials`, `POST /admin/officials/{create,update}` | `officialService` | web | Implemented, unexercised |
| Settings and closures | `GET`/`POST /admin/appointment-settings`, `/admin/appointment-announcement` | `appointmentRepository` | web | Implemented, unexercised |

Booking is idempotent on a request key, so a double submission returns the
existing booking rather than creating a second one. Scheduling is Asia/Manila
wall-clock, stored in UTC.

---

## Complaints

| Feature | Endpoints | Backend | Clients | Status |
| --- | --- | --- | --- | --- |
| File (multipart, optional photo) | `POST /complaint/create` | `complaintService`, `storageService` | mobile | Implemented, unexercised |
| Own complaints | `GET /complaint/user/:id`, `/complaint/:id` | `complaintService` | mobile | Implemented, unexercised |
| Administrative list and decisions | `GET /complaints`, `POST /admin/complaint/*` | `complaintService` | web | Implemented, unexercised |

The request contract is `{ user_id, category, complaint_text, image? }` as
multipart or JSON, and the columns are `complaint_text` and `image` — both taken
from the real client code, not invented.

---

## Verification and registration review

| Feature | Endpoints | Backend | Clients | Status |
| --- | --- | --- | --- | --- |
| Submit for verification | `POST /face/verify` | `verificationService.submitVerification` | mobile | Implemented, unexercised |
| Own status and timeline | `GET /verification/status[/:id]`, `/verification/timeline[/:id]`, `/registration/status` | `verificationService` | mobile, web | Complete (`/registration/status` answers a guest) |
| Review queue | `GET /face/queue` | `verificationRepository.listReviewQueue` | `VerificationQueue.jsx` | Implemented, unexercised |
| Case detail and evidence | `GET /face/detail/:id`, `/face/selfie/:id`, `/face/id-image/:id` | `verificationService.readEvidenceImage` | `VerificationDetailModal.jsx` | Implemented, unexercised |
| Begin / approve / reject | `POST /face/review/{begin,approve,reject}` | `verificationService` | web | Implemented, unexercised |
| Resolve a registration | `POST /face/review/resolve-registration` | `verificationService` | web | Implemented, unexercised |
| Name-only approval disputes | `GET /admin/auto-approvals`, `POST /admin/auto-approval/{suspend,reinstate,release}` | `verificationService` | web | Implemented, unexercised |
| Automatic approval | — | `AUTOMATIC_APPROVAL_ENABLED = false` | — | **Deliberately absent** |

A submission records `match_confidence: 0` and `liveness_passed: false`. No
score is fabricated, and no independent identity assurance is claimed. Every
approval passes through an administrator.

---

## Identity document text extraction (OCR)

| Feature | Endpoints | Backend | Clients | Status |
| --- | --- | --- | --- | --- |
| Extract during registration | `POST /ocr/register-extract-id` | `ocrService.extractIdentityDocument` | mobile registration | **Blocked** — no provider configured; returns empty fields and asks for manual entry |
| Extract for a signed-in account | `POST /ocr/extract-id` | same | mobile | Blocked, as above |
| Analytics and history | `GET /ocr/analytics`, `/ocr/recent`, `/ocr/detail/:id` | `ocrService.getOcrAnalytics`, `getRecentOcrLogs`, `getOcrLogDetail` | `OcrAnalytics.jsx` | Implemented, unexercised |
| Stored ID image | — | — | `OcrDetailModal.jsx` image panel | **Deliberately absent** — `image_path` is always `NULL`; an extraction attempt does not retain a photograph of a government ID |

Limits that do apply regardless of provider: 12 attempts per minute per caller,
5 MB, JPEG or PNG only (verified by magic bytes, not by file extension).
`raw_text` is withheld from list responses. `success_rate` is `null`, not zero,
when there have been no attempts.

---

## Notices and notifications

| Feature | Endpoints | Backend | Clients | Status |
| --- | --- | --- | --- | --- |
| Public announcements | `GET /announcements` | `announcementService` | mobile, web | Complete |
| Announcement administration | `GET /admin/announcements`, `POST /admin/announcement/{create,update,status}` | `announcementService` | web | Implemented, unexercised |
| Own notifications | `GET /notifications/my` | `notificationService.getUserNotifications` | mobile, web | Complete (guard verified) |
| Notification administration | `GET /notifications`, `/notifications/{analytics,recent,scheduled,detail/:id}` | `notificationRepository`, `analyticsService` | `NotificationAnalytics.jsx`, `ScheduledNotifications.jsx` | Implemented, unexercised |
| Retry a failed delivery | `POST /notifications/retry` | `notificationService.retryFailedNotification` | web | Implemented, unexercised |
| Schedule one | `POST /notifications/schedule` | `notificationService.scheduleNotification` | web | Implemented, unexercised |
| Send what is due | — (operator script) | `scripts/process-notifications.ts` | cron / Neon trigger | Implemented, unexercised |
| Admin alerts | `GET /admin/alerts`, `POST /admin/alerts/read` | `notificationRepository` | web | Implemented, unexercised |
| SMS delivery | — | — | — | **Deliberately absent** — settled as `rejected` with `sms_not_implemented` |

A delivery is recorded as it happened: `accepted`, `rejected`, or `unknown` when
the provider gave no clear answer. Nothing is marked delivered without the
provider having accepted it. With no SMTP host configured, mail is written to
the server log instead of sent, so no real resident is contacted from a
development machine.

---

## Dashboards and reports

| Feature | Endpoints | Backend | Clients | Status |
| --- | --- | --- | --- | --- |
| Dashboard | `GET /admin/dashboard` | `analyticsService.getDashboardStatistics` | web | Implemented, unexercised |
| Statistics | `GET /admin/statistics/{appointments,documents,complaints,notifications,financial,verification}` | `analyticsService` | web | Implemented, unexercised |
| Recent activity | `GET /admin/recent-activity` | `analyticsService.getRecentActivity` | web | Implemented, unexercised |
| System report | `GET /admin/reports/system` | `analyticsService.generateSystemReport` | web | Implemented, unexercised |
| Activity log | `GET /admin/activity-logs[/summary,/:id]` | `auditRepository` | `ActivityLogs.jsx` | Implemented, unexercised |

Every figure comes from the database; none is hardcoded. Demonstration
identities are subtracted from every operational count.

---

## Demonstration identities

| Feature | Endpoints | Backend | Status |
| --- | --- | --- | --- |
| Inspect batches | `GET /admin/demo-batches`, `/admin/demo-batch/:id` | `demoController` | Implemented, unexercised |
| Create or modify a batch | — | — | **Deliberately absent** from the API; an operator action only |

Demo identities never log in, never receive a real notification, and never
appear in an operational count.

---

## Totals

| | Count |
| --- | --- |
| Routes | 143 |
| Public | 17 |
| Signed in | 32 |
| Verified resident | 4 |
| Administrator | 90 |
| Features complete and exercised | 11 |
| Blocked on something external | 3 (Barangay Clearance template, OCR provider, administrator account) |
| Deliberately absent | 5 |

The large "implemented, unexercised" population is a direct consequence of the
administrator account not existing yet: administrator sign-in requires an
emailed one-time code, so no automated run can reach those 90 routes. Once an
administrator exists, `npm run smoke:admin` covers their response shapes.
