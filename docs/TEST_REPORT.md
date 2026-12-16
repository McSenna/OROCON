# Test Report

What has been verified, with the output, and what has not. Written for the
reviewers assessing this work and for the developers who will run these checks
again.

Run on 17 December 2026 against branch `neon-migration` and the live Neon
project (PostgreSQL 18.7).

---

## Summary

| Suite | Command | Result |
| --- | --- | --- |
| Backend types | `npm run typecheck` | clean |
| Backend HTTP behaviour | `npm run smoke:http` | **42 passed, 0 failed, 0 skipped** |
| PDF rendering | `npm run smoke:pdf` | **3 of 3 installed templates rendered** |
| Migrations | `npm run db:verify` | **8 of 8 applied and rolled back** |
| Admin dashboard | `cd frontend && npx vitest run` | **188 passed (30 files)** |
| Administrative API shapes | `npm run smoke:admin` | **blocked** — needs an administrator account |
| Mobile | `cd mobile && npm run typecheck && npm test` | **not run** — `node_modules` absent |

No test was run against production, and no test deleted, corrupted or disabled
anything. Every check below is a read, a rejected mutation, or a transaction
that rolls back.

---

## 1. Backend types

```
$ npx tsc -p . --noEmit
(no output: clean)
```

`erasableSyntaxOnly` is enabled, so no constructor parameter properties and no
enums — the code compiles by having types erased, with nothing generated.

---

## 2. HTTP behaviour — 42 checks

`scripts/http-smoke.ts` drives the assembled application in-process through
Hono's own `app.request()`. Routing, middleware, the response envelope and the
database wiring are all exercised for real; no HTTP server is bound and nothing
is mocked.

```
http-smoke: 2026-12-16T16:16:50.926Z

health
  ok       GET /health returns 200 — status=200
  ok       database reachable — postgres=18.7 (fc890652)
  ok       Cache-Control is no-store
  ok       X-Content-Type-Options is nosniff
  ok       Content-Security-Policy forbids everything

cors
  ok       allowed origin is echoed — header=http://localhost:5173
  ok       credentials are allowed
  ok       unlisted origin is not echoed — header=null

csrf
  ok       GET /csrf-token returns 200 — status=200
  ok       token is 64 hex characters
  ok       seed cookie is httpOnly — oroconnect_csrf=2584c514…
  ok       seed cookie is not readable as the token
  ok       mutation without X-CSRF-Token is rejected — status=403 code=CSRF_INVALID
  ok       token bound to another seed is rejected — status=403 code=CSRF_INVALID

validation
  ok       valid CSRF reaches the handler — status=422
  ok       code is VALIDATION_ERROR — code=VALIDATION_ERROR
  ok       field errors are nested under data.errors
  ok       no stack trace in the body
  ok       the envelope has no keys beyond success, message and data — success,message,data
  ok       a missing body is a 400, not a 500 — status=400 code=VALIDATION_ERROR

guards
  ok       GET /me requires a session — status=401 code=UNAUTHENTICATED
  ok       GET /profile requires a session — status=401 code=UNAUTHENTICATED
  ok       GET /notifications/my requires a session — status=401 code=UNAUTHENTICATED
  ok       GET /verification/status requires a session — status=401 code=UNAUTHENTICATED
  ok       GET /residents is not open to a guest — status=401 code=UNAUTHENTICATED
  ok       GET /admin/dashboard is not open to a guest — status=401 code=UNAUTHENTICATED
  ok       GET /face/queue is not open to a guest — status=401 code=UNAUTHENTICATED
  ok       a forged session cookie is refused — status=401 code=UNAUTHENTICATED

routing
  ok       unknown path returns the standard 404 envelope — status=404 code=NOT_FOUND
  ok       wrong method on a known path is a 404 — status=404

database-backed routes
  ok       GET /documents/types returns the three supported services — status=200 count=3
  ok       each entry carries is_active and its purpose options
             Barangay Business Clearance:7 Barangay Certification:8 Certificate of Indigency:10
  ok       the provisional-purposes notice is present
  ok       GET /announcements answers a guest — status=200
  ok       GET /registration/status answers a guest harmlessly — status=200
  ok       unknown account fails without revealing that it is unknown
             status=401 message=Those sign-in details are not correct.

search escaping
  ok       searching "50%" in "Discount 50% off" — matched=true expected=true
  ok       searching "50%" in "Discount 50 off" — matched=false expected=false
  ok       searching "_3" in "purok_3" — matched=true expected=true
  ok       searching "_3" in "purokX3" — matched=false expected=false
  ok       searching "=" in "a=b" — matched=true expected=true
  ok       searching "%" in "plain text" — matched=false expected=false

42 passed, 0 failed, 0 skipped
```

### What these actually prove

- **The database is reachable and answering** — not a mock. The PostgreSQL
  version in the output came from the server.
- **CSRF cannot be bypassed** three ways: no token, a token bound to a different
  seed cookie, and a seed cookie that was never issued. The seed is `HttpOnly`
  and is not the token, so a third-party site can neither read it nor derive the
  token from it.
- **The envelope is exactly `{success, message, data}`**. This check exists
  because it caught a real defect: the error code had been emitted as a
  top-level key, where neither client reads it. With the old shape, a CSRF
  failure would have logged an administrator out instead of letting the
  dashboard retry its bootstrap.
- **No route leaks internals.** The body carries no stack trace, and a missing
  body is a 400 rather than an unhandled 500.
- **Guards hold for a guest**, including against a forged session cookie.
- **The document catalogue matches the client contract** — the purpose counts
  (7, 8, 10) are the legacy catalogue's, and `is_active` is present, which the
  admin walk-in form filters on.
- **Account enumeration is prevented**: an unknown address fails with wording
  that does not reveal that it is unknown.
- **Search is literal.** The escaping is checked against the real server,
  because it is the server that interprets `ESCAPE`. A resident searching for
  `50%` does not match every row.

### Over the wire as well

The same behaviour was confirmed through a real socket against
`scripts/serve.ts`, to rule out anything that only works in-process:

```
$ curl -s -i http://localhost:5000/health | head -3
HTTP/1.1 200 OK
access-control-allow-credentials: true
cache-control: no-store

$ curl -s … -d '{}' http://localhost:5000/login            # no CSRF header
{"success":false,"message":"Request security check failed.","data":{"code":"CSRF_INVALID"}}

$ curl -s … -H "X-CSRF-Token: $TOKEN" -d '{}' http://localhost:5000/login
{"success":false,"message":"Please correct the highlighted fields.",
 "data":{"errors":{"email":"…","password":"…"}},"code":"VALIDATION_ERROR"}

$ curl -s -o /dev/null -w "%{http_code}\n" http://localhost:5000/nope
404
```

(The `code` key moved inside `data` after this capture; the current envelope is
the one the in-process run above asserts.)

---

## 3. PDF rendering

```
$ npm run smoke:pdf
certification.pdf: 152570 bytes, header=%PDF-, page=595x842, squeeze=100%
certificate-of-indigency.pdf: 162879 bytes, header=%PDF-, page=595x842, squeeze=100%
barangay-business-clearance.pdf: 217262 bytes, header=%PDF-, page=595x842, squeeze=100%
All installed templates rendered.
```

Each file was produced, begins with the PDF magic bytes, is A4 (595×842 points)
matching the coordinate maps recovered from the legacy print policy, and
`pdf-lib`'s `setCharacterSqueeze` reproduces the legacy horizontal condensing.

**`barangay-clearance.pdf` is absent from the repository.** It is not covered
here because there is nothing to render. Printing a Barangay Clearance returns
503 naming the missing template rather than producing an approximation of an
official document.

---

## 4. Migrations

```
$ npm run db:verify
ok       001_resident_documents.sql
ok       002_core.sql
ok       003_admin_alerts_and_dispatch.sql
ok       004_document_finance_and_pdf.sql
ok       005_registration_intake.sql
ok       006_demo_identities.sql
ok       007_reference_data.sql
ok       008_official_fee_schedule.sql

structure: 59 tables, 36 triggers, 95 foreign keys, 156 check constraints
seeded document types: Barangay Business Clearance | Barangay Certification | Certificate of Indigency
seeded officials: 9

All migrations validated. Nothing was written: the check schema was rolled back.
```

Every migration executed against the real PostgreSQL server, inside a single
transaction in a temporary schema, which was then rolled back.

### Applied to the live database

After approval:

```
$ npm run db:migrate
skip     001_resident_documents.sql
applied  002_core.sql … applied  008_official_fee_schedule.sql
done: 7 migration(s) applied

$ npm run db:inspect
database=neondb user=neondb_owner postgres=18.7
60 public tables, 36 triggers, 101 foreign keys, 158 check constraints
document_types: Barangay Business Clearance | Barangay Certification | Certificate of Indigency
barangay_officials: 9   users: 0   residents: 0   fee versions: 0
```

`users: 0` and `fee versions: 0` are expected: no administrator is seeded, and
each fee version records the administrator who set it.

`db:inspect` was run **before** applying, confirming the database held only the
Neon starter's `resident_documents` and no resident data.

### The new queue SQL

`documentQueueRepository.readQueue` is new, so its five query shapes were
executed against the live database:

```
status=queue  q=""           -> rows=0  pagination={page:1, per_page:8, total:0, total_pages:1}
status=all    q=""           -> rows=0  …
status=pending q="" (unpaged)-> rows=0  pagination={page:1, per_page:null, …}
status=all    q="50%"        -> rows=0  …
status=all    q="o'brien_x"  -> rows=0  …
```

All five parse and execute, including a search containing a quote and an
underscore. Zero rows because the table is empty; the counts and pagination
arithmetic are exercised, and the escaping behaviour is proven separately in
§2.

---

## 5. Admin dashboard

```
$ cd frontend && npx vitest run
 Test Files  30 passed (30)
      Tests  188 passed (188)
   Duration  41.32s
```

This includes the rewritten `stagingApiConfig.race.test.jsx`, which now asserts
that a production build fails closed without an explicit HTTPS origin, rejects
loopback hosts and embedded credentials, and **refuses a base URL that still
points at the retired PHP entry point**.

---

## 6. Not verified

Stated plainly, because an unverified claim is worse than an admitted gap.

### 6.1 The administrative surface — 90 routes

`npm run smoke:admin` exists and checks every administrative payload key against
the dashboard screen that reads it, plus both pagination shapes and the literal
search. It currently stops with:

```
Error: No administrator account exists. Create one with `npm run db:create-admin`,
then run this again.
```

Administrator sign-in requires a one-time code sent by email, which no script
can read, so the suite mints its session from `APP_SECRET` — available only to
someone who already holds the signing secret and the database credentials, and
refused outright when `NODE_ENV=production`.

Everything behind `requireAdmin` is therefore **implemented and typechecked but
not exercised**. The guards are verified (a guest is refused on all of them);
the responses are not.

### 6.2 Anything requiring a signed-in resident

Resident registration confirms an email address with a one-time code, so the
same obstacle applies. Submitting a document request, booking an appointment,
filing a complaint, uploading a photo and submitting for verification are all
implemented and typechecked but unexercised.

### 6.3 The mobile app

`mobile/node_modules` is not present in this checkout. The mobile source changes
— API base URL resolution, the removal of `getUploadsBaseUrl()`, the `app.json`
base — have not been typechecked or run.

### 6.4 Email delivery

No SMTP host is configured, so mail is written to the server log rather than
sent. The three-way delivery outcome (`accepted` / `rejected` / `unknown`) is
implemented but has not been observed against a real provider.

### 6.5 OCR extraction

No provider is configured. The unconfigured path — empty fields and a prompt to
type the details manually — is what runs. No extraction has been performed,
because none can be without choosing a provider.

---

## 7. Defects this testing found

Three, all in the boundary between the new backend and the existing clients, all
fixed:

| Defect | Would have caused | Found by |
| --- | --- | --- |
| The error code was a top-level key; both clients read `data.data.code` | Every CSRF failure logging the administrator out instead of retrying the bootstrap | Reading `helpers/response.php` while writing the envelope check |
| `GET /documents/types` omitted `is_active`, `purpose_options` and `purposes_provisional`, and the backend accepted only free-text `purpose` | The admin walk-in form showing zero document types; no client able to submit a request at all | `smoke:http` asserting the payload shape |
| `GET /admin/documents/queue` returned `{items, total}` instead of `{requests, counts, filter, pagination}` and took the wrong query parameter names | `DocumentQueue.jsx` breaking on load at `setCounts(data.data.counts)` | Comparing emitted keys against client reads |

Each was verified against the deleted PHP in git history before being fixed, so
the correction matches what the clients were built against rather than a guess.

---

## 8. Reproducing this report

```bash
cd backend
npm run typecheck
npm run smoke:http
npm run smoke:pdf
npm run db:verify
npm run db:inspect

cd ../frontend && npx vitest run

# after creating an administrator:
cd ../backend && npm run smoke:admin
```
