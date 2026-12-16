# API Documentation

Every route the OroConnect backend serves, the envelope it answers in, and the
rules a client must follow. Written for the developers building against this
API — the admin dashboard, the mobile app, and anyone testing with Postman.

Base URL: whatever `VITE_API_BASE_URL` / `EXPO_PUBLIC_API_BASE_URL` is set to.
Locally that is `http://localhost:5000` (`npm start` in `backend/`). There is no
`/index.php` in the path any more; routes sit directly on the base URL.

---

## The envelope

Every response, success or failure, is exactly three keys:

```json
{ "success": true, "message": "Document types loaded.", "data": { … } }
```

```json
{ "success": false, "message": "Request security check failed.",
  "data": { "code": "CSRF_INVALID" } }
```

There is **no top-level `code`**. The error code and any field errors live
inside `data`, which is where both existing clients read them
(`response.data.data.code`, `response.data.data.errors`). This matches the
legacy `jsonResponse()` helper exactly; changing it would, for example, make the
dashboard log an administrator out on a CSRF failure instead of retrying its
security bootstrap.

Field errors are one string per field:

```json
{ "success": false, "message": "Please correct the highlighted fields.",
  "data": { "errors": { "email": "Enter a valid email address.",
                        "password": "Use at least 10 characters." } } }
```

### Error codes

| Code | Status | Meaning |
| --- | --- | --- |
| `VALIDATION_ERROR` | 400 / 422 | 400 when the body is absent or unparseable, 422 when fields fail validation |
| `UNAUTHENTICATED` | 401 | No valid session |
| `FORBIDDEN` | 403 | Signed in, but not permitted |
| `CSRF_INVALID` | 403 | Missing or wrong `X-CSRF-Token`. Re-fetch a token and retry |
| `NOT_FOUND` | 404 | No such record, or no such endpoint |
| `CONFLICT` | 409 | A unique constraint, or a state that moved under you |
| `IMMUTABLE_RECORD` | 409 | An append-only record was asked to change. The message names the rule |
| `RATE_LIMITED` | 429 | Too many attempts. `data.retry_after_seconds` where known |
| `SERVICE_UNAVAILABLE` | 503 | The database or an external dependency is unavailable, or a required template is missing |
| `INTERNAL_ERROR` | 500 | Anything unanticipated. Never carries a stack trace, SQL statement or credential |

---

## Authentication

A signed, stateless session cookie. It carries the account's `auth_version`, so
changing a password retires every session issued before it.

```
POST /login              { email, password }
```

- A resident receives the session cookie and `data.user`.
- An **administrator** receives `data.otp_required: true`, `data.user_id` and
  `data.masked_email`, and must then call `POST /admin/auth/verify-otp` with the
  code emailed to them. Administrator sign-in always requires the second factor.
- A failure is `401` with the same message whether or not the address is
  registered. Requesting a code or a password reset answers identically for a
  registered and an unregistered address. This is deliberate: the API does not
  disclose who has an account.

Cookie attributes: `HttpOnly`, `Path=/`, `SameSite` and `Secure` from
configuration (`None` + `Secure` in production, because the mobile app and the
API are different origins).

### Changing your own password

`POST /profile/change-password` bumps `auth_version`, which retires the cookie
the request arrived with. The response issues a replacement, so the person who
just changed their own password stays signed in **on that device only**. Every
other session is gone.

---

## CSRF

Required on every `POST`, `PUT`, `PATCH` and `DELETE`. Safe methods are never
checked.

```
GET /csrf-token   →   { "data": { "csrf_token": "<64 hex characters>" } }
```

Send it as `X-CSRF-Token`. The token is an HMAC over a random seed held in an
`HttpOnly` cookie, so a third-party site can neither read it nor compute it, and
a token minted for one browser cannot be replayed from another. Tokens roll
hourly and the previous hour stays valid, so a request in flight across the
boundary is not rejected.

Fetch a token before signing in, too: login, registration and password recovery
are all mutations performed while signed out.

---

## CORS

Credentialed, with an explicit origin allow-list (`ALLOWED_ORIGINS`). A wildcard
is not permitted and is not accepted: the session cookie travels with every
request, so any listed site can act as a signed-in resident.

Exposed response headers: `X-Oroconnect-Document-State`,
`X-Oroconnect-Issue-Date`, `X-Oroconnect-Row-Count`.

---

## Pagination

Two shapes, both inherited from the previous system, both still read by a
screen:

| Routes | Shape |
| --- | --- |
| `GET /admin/documents/queue` | `pagination: { page, per_page, total, total_pages }`, alongside `requests`, `counts`, `filter` |
| `GET /notifications`, `GET /admin/activity-logs` | `pagination: { page, limit, total, pages }` |

Routes with no existing client use `{ items, total, page, page_size, total_pages }`.

### The document queue

Query: `status`, `page`, `per_page`, `q`.

`status` accepts the two pseudo-filters the dashboard sends — `all`, and `queue`
meaning pending plus in_progress — as well as any real status. `counts` is
returned for every tab and is computed with the search applied but **without**
the status filter, so each tab's badge reflects the current search. A page past
the end reports the real last page rather than an empty list.

`q` is matched literally: `%`, `_` and the escape character are escaped, so
searching for `50%` does not match every row.

---

## Documents: choosing a type and a purpose

`GET /documents/types` returns, per entry:

```json
{ "id": 3, "name": "Certificate of Indigency",
  "description": "…", "is_active": true,
  "fee_centavos": 0, "currency": "PHP",
  "purpose_options": [ { "value": "medical_assistance", "label": "Medical Assistance" },
                       { "value": "other", "label": "Other (Specify)", "custom": true } ],
  "purposes_provisional": true }
```

plus a top-level `purpose_options_provisional`. Suggested purposes are
provisional, pending barangay confirmation, and the clients say so to the
resident.

`fee_centavos` is `null` when no fee version has been published, which is
deliberately different from a published fee of zero.

When submitting, identify the document by `document_type` (name or numeric id)
or `document_type_id`, and the purpose by `purpose_code` from that list, with
`custom_purpose` only for the `other` entry. **The server resolves the code to
the stored purpose**, so a listed option is stored with the barangay's own
wording rather than text a client composed. A literal `purpose` is still
accepted for a direct API caller, but a code wins.

A rejected type returns `422` with `data.allowed_document_types`.

---

## Files

Selfies, government ID images, complaint photographs and generated documents are
held in a **private** bucket. There are no presigned URLs and no static uploads
path. Each file is served by an authenticated route that re-checks who is
asking:

```
GET /profile/photo               own photo
GET /face/selfie/:id             administrator only
GET /face/id-image/:id           administrator only
GET /admin/document-request/:id/clearance-pdf        (and the other three)
```

PDFs are drawn onto the barangay's pre-printed templates. A draft and a released
document carry different `X-Oroconnect-Document-State` headers; a draft is never
presented as a released official document.

`barangay-clearance.pdf` is not in the repository, so printing a Barangay
Clearance returns `503` naming the missing template rather than rendering
something approximate.

---

## Route table

143 routes. Access is declared per route in `backend/src/routes.ts`.

- **public** — no session needed
- **signed in** — `requireAuth`
- **verified resident** — `requireVerifiedResident`, for the four routes that
  create an official record on a resident's behalf
- **administrator** — `requireAdmin`

Paths are those the existing clients already call, recovered from the legacy
route map, so both apps work against this backend with only their base URL
changed. Where a legacy client used two spellings of the same action (for
example `POST /admin/documents/approve` and `POST /admin/documents/:id/approve`),
both are served.

### /(root)

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/` | public | service banner (inline) |

### /admin

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| POST | `/admin/auth/verify-otp` | public | `auth.verifyAdminOtp` |
| POST | `/admin/auth/resend-otp` | public | `auth.resendAdminOtp` |
| GET | `/admin/documents/queue` | administrator | `documents.getAdminQueue` |
| GET | `/admin/documents/history` | administrator | `documents.getAdminStatusHistory` |
| POST | `/admin/documents/approve` | administrator | `documents.approveRequest` |
| POST | `/admin/documents/:id/approve` | administrator | `documents.approveRequest` |
| POST | `/admin/documents/reject` | administrator | `documents.rejectRequest` |
| POST | `/admin/documents/:id/reject` | administrator | `documents.rejectRequest` |
| POST | `/admin/documents/update-status` | administrator | `documents.updateStatus` |
| POST | `/admin/documents/:id/update-status` | administrator | `documents.updateStatus` |
| POST | `/admin/document-request/create` | administrator | `documents.createWalkInRequest` |
| POST | `/admin/document-request/receipt` | administrator | `documents.issueReceipt` |
| POST | `/admin/document-request/verify-requester` | administrator | `documents.verifyRequester` |
| GET | `/admin/document-types` | administrator | `documents.getAdminDocumentTypes` |
| POST | `/admin/document-type/create` | administrator | `documents.createDocumentType` |
| POST | `/admin/document-type/update` | administrator | `documents.updateDocumentType` |
| POST | `/admin/document-type/status` | administrator | `documents.updateDocumentTypeStatus` |
| POST | `/admin/document-type/fee` | administrator | `documents.publishFee` |
| GET | `/admin/document-request/:id/clearance-pdf` | administrator | `documents.clearancePdf` |
| GET | `/admin/document-request/:id/certification-pdf` | administrator | `documents.certificationPdf` |
| GET | `/admin/document-request/:id/indigency-pdf` | administrator | `documents.indigencyPdf` |
| GET | `/admin/document-request/:id/business-clearance-pdf` | administrator | `documents.businessClearancePdf` |
| GET | `/admin/document-request/:id/clearance-preview` | administrator | `documents.clearancePreview` |
| GET | `/admin/officials` | administrator | `appointments.getAdminOfficials` |
| POST | `/admin/officials/create` | administrator | `appointments.createOfficial` |
| POST | `/admin/officials/update` | administrator | `appointments.updateOfficial` |
| POST | `/admin/complaint/create` | administrator | `complaints.createWalkInComplaint` |
| POST | `/admin/resident/create` | administrator | `residents.createResident` |
| POST | `/admin/resident/update` | administrator | `residents.updateResident` |
| POST | `/admin/resident/status` | administrator | `residents.changeStatus` |
| GET | `/admin/residents/:id/documents` | administrator | `documents.getResidentDocuments` |
| GET | `/admin/residents/:id/appointments` | administrator | `appointments.getResidentAppointments` |
| GET | `/admin/residents/:id/complaints` | administrator | `complaints.getResidentComplaints` |
| GET | `/admin/masterlist/export` | administrator | `residents.exportMasterlist` |
| GET | `/admin/enrichment-proposals` | administrator | `residents.getEnrichmentProposals` |
| POST | `/admin/enrichment/approve` | administrator | `residents.approveEnrichment` |
| POST | `/admin/enrichment/reject` | administrator | `residents.rejectEnrichment` |
| GET | `/admin/auto-approvals` | administrator | `verification.autoApprovals` |
| POST | `/admin/auto-approval/suspend` | administrator | `verification.suspend` |
| POST | `/admin/auto-approval/reinstate` | administrator | `verification.reinstate` |
| POST | `/admin/auto-approval/release` | administrator | `verification.release` |
| GET | `/admin/alerts` | administrator | `system.listAlerts` |
| POST | `/admin/alerts/read` | administrator | `system.markAlertRead` |
| GET | `/admin/announcements` | administrator | `system.listAllAnnouncements` |
| POST | `/admin/announcement/create` | administrator | `system.createAnnouncement` |
| POST | `/admin/announcement/update` | administrator | `system.updateAnnouncement` |
| POST | `/admin/announcement/status` | administrator | `system.updateAnnouncementStatus` |
| GET | `/admin/dashboard` | administrator | `system.dashboard` |
| GET | `/admin/statistics/appointments` | administrator | `system.appointmentStatistics` |
| GET | `/admin/statistics/documents` | administrator | `system.documentStatistics` |
| GET | `/admin/statistics/financial` | administrator | `system.financialStatistics` |
| GET | `/admin/reports` | administrator | `system.systemReport` |
| GET | `/admin/recent-activity` | administrator | `system.recentActivity` |
| GET | `/admin/activity-logs` | administrator | `system.activityLogs` |
| GET | `/admin/activity-logs/summary` | administrator | `system.activityLogSummary` |
| GET | `/admin/activity-logs/:id` | administrator | `system.activityLogDetail` |
| GET | `/admin/demo-batches` | administrator | `demo.listDemoBatches` |

### /announcements

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/announcements` | public | `system.listPublishedAnnouncements` |

### /appointment

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| POST | `/appointment/create` | verified resident | `appointments.createAppointment` |
| POST | `/appointment/cancel` | signed in | `appointments.cancelAppointment` |
| GET | `/appointment/user/:id` | signed in | `appointments.getUserAppointments` |
| GET | `/appointment/availability` | signed in | `appointments.getAvailability` |
| GET | `/appointment/settings` | signed in | `appointments.getSettings` |
| GET | `/appointment/officials` | signed in | `appointments.getEligibleOfficials` |
| GET | `/appointment/announcements` | signed in | `appointments.getAnnouncements` |
| POST | `/appointment/update-status` | administrator | `appointments.updateStatus` |
| POST | `/appointment/walk-in` | administrator | `appointments.createWalkInAppointment` |
| POST | `/appointment/settings/update` | administrator | `appointments.updateSettings` |
| POST | `/appointment/announcement/create` | administrator | `appointments.createAnnouncement` |

### /appointments

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/appointments` | administrator | `appointments.getAllAppointments` |

### /complaint

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| POST | `/complaint/create` | verified resident | `complaints.createComplaint` |
| GET | `/complaint/user/:id` | signed in | `complaints.getUserComplaints` |
| GET | `/complaint/mine` | signed in | `complaints.getMyComplaints` |
| GET | `/complaint/image/:id` | signed in | `complaints.serveImage` |
| POST | `/complaint/:id/evidence` | signed in | `complaints.attachEvidence` |
| GET | `/complaint/:id` | administrator | `complaints.getComplaint` |
| POST | `/complaint/update-status` | administrator | `complaints.updateStatus` |
| POST | `/complaint/respond` | administrator | `complaints.respond` |

### /complaints

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/complaints` | administrator | `complaints.getAllComplaints` |
| GET | `/complaints/statistics` | administrator | `complaints.getStatistics` |

### /csrf-token

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/csrf-token` | public | `(inline)` |

### /document

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| POST | `/document/create` | verified resident | `documents.submitRequest` |
| GET | `/document/user/:id` | signed in | `documents.getUserRequests` |
| GET | `/document/:id` | signed in | `documents.getRequestDetail` |
| GET | `/document/:id/receipt` | signed in | `documents.getReceipt` |
| POST | `/document/update-status` | administrator | `documents.updateStatus` |

### /documents

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/documents/types` | public | `documents.getDocumentTypes` |
| POST | `/documents/request` | verified resident | `documents.submitRequest` |
| GET | `/documents/my-requests` | signed in | `documents.getMyRequests` |
| GET | `/documents/my-requests/:id` | signed in | `documents.getMyRequests` |
| GET | `/documents/history` | signed in | `documents.getStatusHistory` |
| GET | `/documents` | administrator | `documents.getAllRequests` |

### /face

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| POST | `/face/verify` | signed in | `verification.verify` |
| GET | `/face/queue` | administrator | `verification.queue` |
| GET | `/face/recent` | administrator | `verification.recent` |
| GET | `/face/analytics` | administrator | `verification.analyticsSummary` |
| GET | `/face/detail/:id` | administrator | `verification.detail` |
| GET | `/face/selfie/:id` | administrator | `verification.serveSelfie` |
| GET | `/face/id-image/:id` | administrator | `verification.serveGovernmentId` |
| GET | `/face/review/registration-context` | administrator | `verification.resolutionContext` |
| POST | `/face/review/begin` | administrator | `verification.begin` |
| POST | `/face/review/approve` | administrator | `verification.approve` |
| POST | `/face/review/reject` | administrator | `verification.reject` |
| POST | `/face/review/resolve-registration` | administrator | `verification.resolveRegistration` |

### /health

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/health` | public | `health.ok` |

### /login

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| POST | `/login` | public | `auth.login` |

### /logout

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| POST | `/logout` | public | `auth.logout` |

### /me

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/me` | signed in | `auth.me` |

### /notifications

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/notifications/my` | signed in | `system.myNotifications` |
| GET | `/notifications` | administrator | `system.listNotifications` |
| GET | `/notifications/analytics` | administrator | `system.notificationAnalytics` |
| GET | `/notifications/recent` | administrator | `system.recentNotifications` |
| GET | `/notifications/scheduled` | administrator | `system.scheduledNotifications` |
| GET | `/notifications/detail/:id` | administrator | `system.notificationDetail` |
| POST | `/notifications/retry` | administrator | `system.retryNotification` |
| POST | `/notifications/schedule` | administrator | `system.scheduleNotification` |

### /ocr

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| POST | `/ocr/register-extract-id` | public | `system.registerExtractId` |
| POST | `/ocr/extract-id` | signed in | `system.extractId` |
| GET | `/ocr/analytics` | administrator | `system.ocrAnalytics` |
| GET | `/ocr/recent` | administrator | `system.ocrRecent` |
| GET | `/ocr/detail/:id` | administrator | `system.ocrDetail` |

### /password

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| POST | `/password/recovery/request` | public | `auth.requestPasswordRecovery` |
| POST | `/password/recovery/verify` | public | `auth.verifyPasswordRecovery` |
| POST | `/password/recovery/complete` | public | `auth.completePasswordRecovery` |

### /profile

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| POST | `/profile/change-password` | signed in | `auth.changePassword` |
| GET | `/profile` | signed in | `system.getOwnProfile` |
| POST | `/profile/update` | signed in | `system.updateOwnProfile` |
| POST | `/profile/photo` | signed in | `system.uploadPhoto` |
| POST | `/profile/photo/remove` | signed in | `system.removePhoto` |
| GET | `/profile/photo` | signed in | `system.servePhoto` |

### /register

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| POST | `/register` | public | `auth.register` |
| POST | `/register/email-otp/request` | public | `auth.requestRegistrationOtp` |
| POST | `/register/email-otp/verify` | public | `auth.verifyRegistrationOtp` |

### /registration

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/registration/status` | public | `verification.registrationStatus` |

### /resident

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/resident/profile` | signed in | `residents.getResidentProfile` |
| GET | `/resident/profile/:id` | signed in | `residents.getResidentProfile` |
| GET | `/resident/:id` | administrator | `residents.getResident` |

### /residents

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/residents` | administrator | `residents.getAllResidents` |

### /verification

| Method | Path | Access | Handler |
| --- | --- | --- | --- |
| GET | `/verification/status` | signed in | `verification.status` |
| GET | `/verification/status/:id` | signed in | `verification.status` |
| GET | `/verification/timeline` | signed in | `verification.timeline` |
| GET | `/verification/timeline/:id` | signed in | `verification.timeline` |

---

## Health

`GET /health` reports database connectivity:

```json
{ "ok": true, "postgres": { "ok": true, "now": "…", "version": "18.7" } }
```

It answers 200 when the database responds and 503 when it does not. It is the
only route that does not use the standard envelope, because a load balancer
reads it rather than a client.

---

## Generated from source

The route table above was extracted from `backend/src/routes.ts`, not written
by hand. If it disagrees with the code, the code is right — regenerate it.
