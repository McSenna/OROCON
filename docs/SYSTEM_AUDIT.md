# System Audit

What the OroConnect codebase was before this migration, what it is now, and what
was deliberately left out. Written for the developers who will maintain this
system and for the reviewers assessing it.

Audited against the repository at branch `neon-migration`, December 2026.

---

## 1. What was there

The system served Barangay 34 Oro Site, Legazpi City, as three parts:

| Part | Technology | State at audit |
| --- | --- | --- |
| Backend | Core PHP 8, PDO, MariaDB, XAMPP | 551 PHP files, including 24 controllers and 92 service classes |
| Admin web | React 19 + Vite + Tailwind | Working; 188 unit tests |
| Mobile | React Native (Expo) | Working; dependencies not installed in this checkout |

The PHP backend was a single front controller (`index.php`) dispatching on
`PATH_INFO`, so every URL looked like `…/index.php/<route>`. State lived in PHP
sessions. The schema was a 4,000-line MariaDB dump,
`oroconnect_complete_schema(1).sql`.

### How the old logic was recovered

The PHP files were deleted from the working tree before this work began, but
they remain in the repository's history. Every business rule carried into the
new backend was read from the real source, not reconstructed from memory:

```
git show HEAD:backend/controllers/DocumentController.php
git show HEAD:backend/services/DocumentRequestCatalog.php
git show HEAD:backend/services/ResidentMatchingService.php
git show HEAD:backend/helpers/response.php
…
```

That is how the response envelope, the document purpose catalogue, the queue
semantics, the masterlist matching rules and the registration locks were
transferred. Where this document states that something is "faithful to the
legacy behaviour", it means the PHP was read and matched, and the file is named
so the claim can be checked.

The MariaDB dump is kept, unexecuted, at
`backend/migrations/reference/oroconnect_complete_schema.mariadb.sql`. It
targets a different database engine; running it against PostgreSQL would fail or
corrupt the schema, so `scripts/migrate.ts` refuses to execute any file
containing MariaDB-only syntax.

---

## 2. What it is now

| Part | Technology |
| --- | --- |
| Backend | Node.js 26 + TypeScript 7, Hono 4, `pg`, Neon PostgreSQL 18.7 |
| Admin web | Unchanged, repointed at the new API |
| Mobile | Unchanged, repointed at the new API |

```
backend/src/
  app.ts                  CORS, security headers, error handling
  routes.ts               143 routes with their access rules
  index.ts                Neon Functions entry point
  config/                 env, constants, document purpose catalogue
  database/               one module-scope pool, transaction helper
  errors/                 AppError and its constructors
  http/                   response envelope + 8 controllers
  middleware/             session, CSRF, security headers, validation
  repositories/           10 modules: SQL only
  services/               17 modules: business rules only
  types/                  row types
  utils/                  crypto, Asia/Manila date handling
```

52 TypeScript modules, 13,874 lines. No PHP, no MySQL/MariaDB driver, no PDO,
no XAMPP.

### Layering

Controllers parse and validate input and shape the response. Services hold the
rules and own transactions. Repositories hold SQL and nothing else. A controller
never writes SQL; a repository never decides policy.

The one intentional exception is `documentQueueRepository.ts`, whose return
shape (`requests`, `counts`, `filter`, `pagination`) is dictated by the admin
dashboard rather than by the layering. It is in its own module with that reason
written at the top.

---

## 3. Access control

| Access | Routes | Guard |
| --- | --- | --- |
| Public | 17 | none |
| Signed in | 32 | `requireAuth` |
| Verified resident | 4 | `requireVerifiedResident` |
| Administrator | 90 | `requireAdmin` |

Totals are from `src/routes.ts`, where the guard is declared next to each route
so the whole policy is readable in one place.

The four verified-resident routes are the ones that create an official record on
a resident's behalf: submitting a document request (two legacy paths), booking an
appointment, and filing through the resident intake. Reading one's own records
needs only a session.

---

## 4. Deliberate omissions

These are choices, not gaps. Each one is a case where the honest answer was to
do less.

### 4.1 Automatic approval of registrations stays off

`verificationService.ts` sets:

```ts
const AUTOMATIC_APPROVAL_ENABLED = false;
const INDEPENDENT_IDENTITY_ASSURANCE_AVAILABLE = false;
```

The legacy auto-approval policy was gated on a test rig that no longer exists (a
MariaDB instance on port 3307 with fixed data directories). Those gates could
not be ported, and approving a resident's account without a person looking is
not a behaviour to re-enable by inference. Every approval passes through an
administrator.

Related: a masterlist name match is **not** identity verification. The code and
its comments say so in the places where a reader might assume otherwise. Matching
a name against the barangay masterlist decides whether an account may be
reviewed; it is not government ID authentication, biometric comparison, or
liveness checking.

### 4.2 OCR extracts nothing until a provider is chosen

`ocrService.ts` ships with `OCR_PROVIDER=none`. In that state it returns empty
fields and the registration form asks the resident to type the details from
their ID. `runConfiguredProvider` deliberately throws.

Choosing a third party that will see photographs of residents' government IDs is
a decision for the barangay to make and record, not one to make by writing an
integration. Until then nothing is fabricated: no invented name, no invented
confidence score.

Consistent with that, `ocr_logs.image_path` is always written `NULL`. A
text-extraction attempt does not retain a photograph of someone's government ID.
The OCR detail screen's image panel is therefore always empty — by design.

### 4.3 Demonstration identities are read-only through the API

Synthetic demo identities exist as real rows in `users` and `residents`, which is
what makes them usable in a presentation. They are excluded from every
operational count in `analyticsService.ts` through an explicit `NOT EXISTS`
against `synthetic_demo_accounts`, and `demoController.ts` exposes reads only.
Creating or modifying them is an operator action, not an endpoint.

### 4.4 No presigned URLs

`storageService.ts` has no presigned-URL function and the
`@aws-sdk/s3-request-presigner` dependency was removed. Selfies, government ID
images, complaint photographs and generated documents are read back only through
authenticated routes that re-check who is asking. The mobile app's
`getUploadsBaseUrl()` was removed for the same reason.

### 4.5 SMS is not implemented

The schema has SMS columns because the previous system did. No provider is
approved, so a queued SMS is settled as `rejected` with
`sms_not_implemented`, never silently dropped and never reported as delivered.

---

## 5. Dependencies removed

Six packages the starter brought in that nothing imports were removed from
`package.json`: `openai`, `ws`, `jose`, `@neon/realtime`,
`@aws-sdk/s3-request-presigner`, `@neon/env` (and `@types/ws`). `@neon/config`
moved to `devDependencies`. `neon.ts` no longer declares Neon Auth, the AI
Gateway or Realtime, because the API uses none of them — authentication runs
against the `users` table so that existing password hashes and `auth_version`
keep working.

The remaining runtime dependencies are: `hono`, `pg`, `zod`, `bcryptjs`,
`nodemailer`, `pdf-lib`, `@aws-sdk/client-s3`, `@neon/functions`.

---

## 6. Known blockers

| Blocker | Effect | Owner |
| --- | --- | --- |
| `barangay-clearance.pdf` is absent from the repository | Printing a Barangay Clearance returns 503 naming the missing template. The other three templates are present and render. | Barangay — supply the pre-printed template |
| No administrator account exists yet | `document_fee_versions` is empty, so `fee_centavos` reads `null`; the administrative surface cannot be smoke-tested | Project owner — `npm run db:create-admin` |
| No OCR provider chosen | Registration uses manual entry | Barangay — see 4.2 |
| `mobile/node_modules` is absent | The mobile edits are source-only; they have not been typechecked or run | Developer — `npm install` in `mobile/` |

---

## 7. Verification at the time of writing

| Check | Command | Result |
| --- | --- | --- |
| Backend types | `npm run typecheck` | clean |
| HTTP behaviour | `npm run smoke:http` | 42 passed, 0 failed |
| PDF rendering | `npm run smoke:pdf` | 3 of 3 installed templates rendered |
| Migrations | `npm run db:verify` | 8 of 8 apply in a rolled-back schema |
| Admin dashboard | `cd frontend && npx vitest run` | 188 passed |
| Admin API shapes | `npm run smoke:admin` | blocked: needs an administrator account |

See `TEST_REPORT.md` for the output.
