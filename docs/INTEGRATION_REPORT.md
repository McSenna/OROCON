# Integration Report

How the admin dashboard and the mobile app were connected to the new backend:
what changed in each client, what did not, what broke and was fixed, and what
remains unverified. Written for the developers who will work on either client.

---

## The approach

The clients were **not** rewritten. The new backend serves the paths the
existing clients already call, recovered from the legacy route map and
dispatcher, so both apps work against it with their base URL changed and almost
nothing else.

Where a legacy client used two spellings of the same action — for example
`POST /admin/documents/approve` and `POST /admin/documents/:id/approve` — both
are served, rather than making the client pick one.

That left three categories of real work:

1. Taking the base URL off the PHP entry point.
2. Fixing response shapes where the new backend did not emit what the clients
   read.
3. Removing client code that assumed static file access.

---

## 1. Base URL

The previous backend was a single PHP front controller, so every URL was
`…/index.php/<route>` and that assumption was embedded in both clients,
including their guards and their tests.

### Admin dashboard

`frontend/src/api/stagingApiConfig.js`, rewritten:

| Before | After |
| --- | --- |
| `STAGING_API_BASE = 'https://oroconnect-staging.test:8443/index.php'` | `…:8443` |
| `DEFAULT_API_PATH = '/oroconnect/backend/index.php'`, resolved against the page origin | `DEFAULT_DEV_API_BASE = 'http://localhost:5000'` |
| Production required a URL **ending in `/index.php`** | Production requires an HTTPS origin and **rejects a `.php` path** |

The security guards that mattered were kept unchanged: HTTPS in production, no
loopback host, no embedded credentials, no query string, no fragment. A trailing
slash is now normalised away so that appending a route cannot produce `//login`.

The development fallback became an absolute origin rather than a path under the
page, because the API is a separate process on its own port rather than a
directory under the web server.

`frontend/src/api/axios.js` comments updated; its interceptor logic is unchanged.

### Mobile app

| File | Change |
| --- | --- |
| `src/config/apiResolution.ts` | `STAGING_API_BASE` → `https://oroconnect-staging.test:8443`; `CLOUD_STAGING_API_BASE` → `https://staging.oroconnect.tech/api`; `DEFAULT_LAN_API_BASE` → `http://10.31.121.32:5000`. `isValidApiBaseUrl` now rejects a `.php` path |
| `src/config/api.ts` | Comments; `getUploadsBaseUrl()` removed (see §3) |
| `src/services/api.ts` | Comments and the example override |
| `app.json` | `expo.extra.apiBase` → `http://10.31.121.32:5000` |

The resolution order, the staging pinning and the HTTPS requirement outside
development are all unchanged.

### Left alone

`mobile/src/features/module01aIntegration/client.ts` still points at
`http://127.0.0.1:33939/api/index.php/`. That is a development-only synthetic
integration harness talking to a fixed loopback stub, not the real API, and its
path is the stub's own. It was deliberately not touched.

### Fail-closed, both clients

A base URL that still names a PHP entry point is now **rejected** rather than
silently used. It would address a backend that no longer exists, and failing at
configuration time is better than failing at every request.

---

## 2. Response shapes — three real defects

The clients read specific keys. Three of the backend's payloads did not match,
and each would have broken a screen. All three were diagnosed by reading the
deleted PHP in git history, so the fix matches what the clients were built
against rather than a guess.

### 2.1 The error code was in the wrong place

`failure()` emitted the code as a top-level key. Both clients read it nested:

```js
// frontend/src/api/axios.js:47
status === 403 && err.response?.data?.data?.code !== 'CSRF_INVALID'

// mobile/src/utils/identityImage.ts:90
failure?.response?.data?.data?.code === 'CSRF_INVALID'
```

The legacy helper settles it:

```php
// backend/helpers/csrf.php:24 (git history)
jsonResponse(false, 'Request security validation failed…', ['code' => 'CSRF_INVALID'], 403);
```

The envelope is exactly `{success, message, data}` with the code inside `data`.

**Would have caused:** every CSRF failure logging the administrator out instead
of letting the dashboard retry its security bootstrap — an unexplained logout
loop whenever a token rolled.

**Fixed** in `respond.ts`; `smoke:http` now asserts the envelope has no keys
beyond those three.

### 2.2 The document catalogue was missing most of itself

`GET /documents/types` returned `{id, name, description, fee_centavos, currency}`.
The legacy payload (recovered from `DocumentController::getDocumentTypes`) also
carried `is_active`, `purpose_options` and `purposes_provisional` per row, plus
a top-level `purpose_options_provisional`.

Two separate breaks followed:

```js
// frontend/src/admin/documents/WalkInDocumentModal.jsx:47
typeResponse.data.data.document_types.filter((type) => Number(type.is_active) === 1)
```

With `is_active` absent, `Number(undefined)` is `NaN` and the filter removed
everything: **the admin walk-in form would have shown zero document types.**

And all three clients choose a purpose from `purpose_options` and submit a
`purpose_code`:

```js
// frontend/src/admin/documents/WalkInDocumentModal.jsx:102
purpose_code: purposeCode,
...(selectedPurposeOption?.custom === true ? { custom_purpose: customPurpose.trim() } : {}),
```

```ts
// mobile/src/utils/documentPurposeWorkflow.ts
return option.custom === true
  ? { purpose_code: purposeCode, custom_purpose: customPurpose.trim() }
  : { purpose_code: purposeCode };
```

None of them sends a free-text `purpose`, which was the only thing the backend
accepted. **No client could have submitted a document request at all.**

**Fixed** by porting `DocumentRequestCatalog` to
`backend/src/config/documentPurposes.ts` (7 / 8 / 10 purposes, verified against
the live payload) and adding `resolveDocumentTypeName`, which accepts a name, a
numeric id, or `document_type_id` exactly as the legacy resolver did. The server
resolves the code to the stored purpose, so a listed option is stored with the
barangay's own wording rather than text a client composed.

A rejected type returns 422 with `data.allowed_document_types`, which
`RequestDocumentScreen.tsx` renders.

### 2.3 The document queue returned the wrong shape entirely

```js
// frontend/src/admin/documents/DocumentQueue.jsx:227-229
setRows(Array.isArray(data.data?.requests) ? data.data.requests : [])
setCounts(data.data.counts)      // unguarded
setPagination(data.data.pagination)
```

and it sends `{status, page, per_page, q}` with `status` including the
pseudo-filters `all` and `queue`:

```js
// frontend/src/admin/documents/documentWorkflow.js:6
return { status, page, per_page: 8, q: search.trim() }
```

The backend returned `{items, total}` and took `search` / `page_size`.
`setCounts(undefined)` followed by a render that reads `counts.all` means
**the main administrative screen would have broken on load.**

**Fixed** with `backend/src/repositories/documentQueueRepository.ts`, a faithful
port of `DocumentQueueService::read`:

- `all` and `queue` (pending plus in_progress) accepted alongside real statuses;
- `counts` for every tab, computed with the search applied but **without** the
  status filter, so each badge reflects the current search;
- a page past the end reports the real last page rather than an empty list;
- `q` matched literally.

### 2.4 Other keys realigned

Found by comparing every key the clients read against every key the backend
emits:

| Route | Was | Now | Screen |
| --- | --- | --- | --- |
| `GET /notifications` | `{items, total}` | `{notifications, pagination{page, limit, total, pages}}` | `NotificationAnalytics.jsx` |
| `GET /notifications/recent` | `{items, total}` | `{notifications, total}` | `NotificationAnalytics.jsx` |
| `GET /notifications/scheduled` | `{items, total}` | `{notifications, total}` | `ScheduledNotifications.jsx` |
| `GET /notifications/analytics` | the statistics object | `{analytics: …}` | `NotificationAnalytics.jsx` |
| `GET /admin/activity-logs` | `{items, total}` | `+ pagination{page, limit, total, pages}` | `ActivityLogs.jsx` |
| `GET /ocr/recent` | `{logs}` | `{scans}` | `OcrAnalytics.jsx` |
| `GET /face/queue` | `{queue, total}` | `{items, total}` | `VerificationQueue.jsx` |
| `GET /admin/document-types` | `{document_types}` | `+ supported_services`, and each row annotated `canonical_name`, `is_supported`, `is_requestable`, `name_editable` | `DocumentTypes.jsx` |

Two pagination shapes survive, because two different legacy controllers used
two, and a screen reads each. They are documented in `API_DOCUMENTATION.md`
rather than unified, since unifying them would break the screens.

---

## 3. Static file access removed

`mobile/src/config/api.ts` had:

```ts
/** Backend static files (uploads) — strip /index.php from API base. */
export function getUploadsBaseUrl(): string { … }
```

It existed to build direct URLs to uploaded files. The new backend has no static
uploads path: everything is in a private bucket, served by authenticated routes
that re-check who is asking. The function had no remaining callers and was
removed, with the reason recorded in its place.

The dashboard's `resolveOcrImageUrl` still strips `/index.php` from a base. It is
harmless and its own test passes, but it is now dead in practice:
`ocr_logs.image_path` is always `NULL`, because a text-extraction attempt does
not retain a photograph of someone's government ID. The OCR detail modal's image
panel is therefore always empty — by design, not by omission. If that panel
should say so explicitly, that is a client change worth making.

---

## 4. Verification

| Check | Result |
| --- | --- |
| Admin dashboard test suite | **188 passed (30 files)** |
| `stagingApiConfig.race.test.jsx`, rewritten | 6 passed — including that a production build fails closed without an HTTPS origin, rejects loopback and credentials, and refuses a `.php` base |
| Backend types | clean |
| Backend HTTP behaviour | 42 passed, 0 failed |
| Document catalogue payload | verified against the live database: 3 services, purpose counts 7 / 8 / 10, `is_active` present, provisional notice present |
| Queue SQL | all five query shapes execute against the live database |
| Mobile | **not verified** — `node_modules` absent |

---

## 5. What a developer must still do

1. **Install mobile dependencies** and run `npm run typecheck && npm test` in
   `mobile/`. The edits there are source-only.
2. **Create an administrator** (`npm run db:create-admin`) and run
   `npm run smoke:admin`. Until then the 90 administrative routes are
   typechecked and guarded but their responses are unexercised.
3. **Seed the fee schedule** (`npm run db:seed-fees`) once an administrator
   exists. `fee_centavos` currently reads `null`, which the clients render as an
   unpublished fee — correct, but not what the barangay wants to show.
4. **Click through the dashboard against a running backend.** Automated checks
   verify payload shapes; they do not verify that a screen renders. The three
   defects above were all shape mismatches, which suggests more may be hiding in
   screens no test covers.
5. **Decide whether the OCR panel should say the image is not retained** rather
   than showing an empty frame.

---

## 6. Compatibility summary

| Concern | Status |
| --- | --- |
| Route paths | Unchanged. Both legacy spellings served where the clients used two |
| Response envelope | Unchanged: `{success, message, data}`, code and field errors inside `data` |
| Password hashes | Unchanged. `$2y$` hashes written by PHP still verify |
| Session mechanism | Changed from PHP sessions to a signed stateless cookie. Transparent to the clients, which only ever sent credentials and read the envelope |
| CSRF contract | Unchanged: `GET /csrf-token` → `data.csrf_token`, 64 hex characters, sent as `X-CSRF-Token` |
| Pagination | Unchanged per route, including the two differing shapes |
| Document purposes | Unchanged: the same catalogue, the same provisional flag |
| File access | **Changed**: no static paths, no presigned URLs, authenticated routes only |
| Base URL | **Changed**: no `/index.php`. The one configuration change each client needs |
