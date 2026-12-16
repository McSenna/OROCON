# OroConnect: full-system technical audit, 2026-12-16

Scope: the authoritative worktree `development/defense2/unified` (backend, admin frontend, resident Android app), as named in `README.md` and `AUTHORITATIVE-BASELINE.json`. The root-level `backend/`, `frontend/` and `mobile/` folders are legacy reference trees and were not audited or changed.

Environment: Linux, PHP 8.4.26 CLI (pdo_mysql only, no pdo_sqlite), Node 22.23.5. There was no MariaDB, no Docker access, no Composer, no Apache, no Tesseract and no Android device. Nothing touched production or any real database.

## Update: second pass, same day

After the first report, the owner approved the fixes below. Each one was verified. **The sections after this update describe the first pass. Where they conflict with this update, this update wins.**

| Item | Outcome |
|---|---|
| H-1 PHP libraries | **Fixed.** Root cause: the three vendor packages had been committed as empty git submodule pointers (mode 160000, no `.gitmodules`), while `vendor/composer/installed.json` claimed they were installed. That is why a plain `composer install` reported "Nothing to install" and then crashed. Fix: Composer 2.11.4 (installer signature checked) ran `reinstall --prefer-dist` for the exact locked versions (PHPMailer 7.0.2, FPDI 2.6.8, TCPDF 6.8.2). In the git index, the 3 pointers were replaced with the 344 real files (staged, not committed). A clean export of the index loads all three libraries. Certification, Indigency and Business Clearance PDFs render as valid A4 pages with every field in place (checked with poppler and by eye). `ScheduledGmailTransportTest` now passes. The two legacy backend copies still contain the same empty pointers and were left alone, per the README. |
| M-1 name rule | **Fixed (owner decision).** `Jr.`/`JR` share the comparison key. A middle *initial* may stand for a full middle name ("M." ≈ "María"), but two *different* full middle names ("Santos" vs "Sison") now count as a conflict for review instead of a possible match. New helper `ResidentMatchingService::sameComparisonIdentity()` is used for registration classification, manual-resolution eligibility and the admin duplicate warning. Namesake lock keys stay coarse on purpose. Without ext-intl, non-ASCII full middle names fall back to the earlier coarse behaviour, so they are flagged rather than wrongly treated as a conflict. **Correction to the first pass:** the legacy `RegistrationAutoApprovalPolicy` *can* approve automatically on the coarse key when birthdate or address also matches. It is hard-disabled when `OROCONNECT_ENV` is `production` and off by default elsewhere, and this change makes it stricter. |
| L-6 stale fixtures | **Fixed.** Four fake-database tests were updated to model `RegistrationIntakeActivationGuard`, `RegistrationTransaction`/`RegistrationMasterlistLock` named locks, the optional demo-migration probe, and newer service imports. No assertion was weakened. `ResidentCreateSecurityTest` gained a check that `Jr.` ≠ `Sr.`. |
| Backend suites | **156 pass** (was 149). The full re-run found **0 regressions**. Newly passing: ManualApprovalMasterlistVisibility, RegistrationEnrichmentController, RegistrationEnrichmentEligibility, RegistrationManualLinkSynthetic, ResidentCreateSecurity, ScheduledGmailTransport, SyntheticDemoAssociation. |
| New observation | PDFs print the raw `purok` value after the form's own "Purok" label, so a stored value of "Purok 1" would print "Purok Purok 1". Not changed: the real masterlist format is unknown. |
| Not verified | The ext-intl branch of the new middle-name check (intl is not installed on this machine). |

## 1. Executive summary

The code is in good condition. The review found **no critical or high-severity defects in application code**:

- Authentication, session handling, CSRF, role checks, per-record ownership checks, SQL construction, file uploads and password recovery were each traced through the source, and each is implemented carefully.
- All 141 backend routes resolve to existing handlers.
- Every API path that the admin frontend and the mobile app call exists on the backend.

The main problems are with setup and verification, not with the code:

1. **The PHP dependencies are not installed in this checkout.** The `backend/vendor/` package folders are empty, so PHPMailer, TCPDF and FPDI are missing. Until `composer install` runs, PDF certificates and email (including the admin login OTP) fail with a fatal error.
2. **Most of the backend test suite cannot run on a stock machine.** It needs at least four different PHP configurations (SQLite-only, no PDO drivers, a pinned private MariaDB lab, and a Windows XAMPP install), and no runner is documented. Here, 149 of 342 suites ran and passed. Most of the other 193 stop at deliberate environment guards.
3. **Two generations of tests disagree about a business rule** (how names are compared for duplicates). An owner decision is needed before either side is changed.

Three small fixes were made and verified (section 9). Frontend tests went from 356/360 to **360/360**. Mobile lint errors went from 6 to **0**.

## 2. System architecture (as implemented)

| Layer | Implementation |
|---|---|
| Backend | Plain PHP 8 front controller (`backend/index.php`) with a route map (`routes/api.php`, 141 routes) and a second router for registration intake (`integration/router.php`). Static controller classes call services, which use PDO. No framework. |
| Database | MariaDB/MySQL through PDO with prepared statements. The connection is pinned to `127.0.0.1` and a hash-pinned private configuration (`config/UnifiedDevelopment.php`). There is no fallback to production. |
| Admin frontend | React 19, Vite 8, Tailwind, React Router 7, Axios, Recharts. The build refuses to run unless the API endpoint matches an approved profile (`vite.config.js`). |
| Mobile | Expo 54 / React Native 0.81, TypeScript, React Navigation 7, Axios. |
| Authentication | Server-side PHP session in an HttpOnly cookie (SameSite Strict in the unified build, Lax on legacy paths, Secure in production and staging). Admin accounts need an email OTP second factor. A credential version invalidates old sessions after a password change. |
| Authorization | `oroconnect_require_admin()`, `oroconnect_require_session_user_id()`, `oroconnect_assert_session_owns_user()`, verification gates, and service-level actor checks. |
| CSRF | A per-session 64-hex-character token in the `X-CSRF-Token` header, required on every POST, PUT, PATCH and DELETE, plus an Origin allowlist. |
| Uploads | `IdentityUploadService`: `is_uploaded_file`, finfo MIME check, decode in an isolated subprocess and re-check the type, random 256-bit filenames, bucket allowlist, symlink checks, and a deny `.htaccess` that must be present. |
| External services | SMTP/Gmail (PHPMailer), TextBee SMS, optional local OCR (Tesseract) and a local LLM assistant. These are gated off by default. |

## 3. Module-by-module status

"Static" means traced in source. "Tests" means automated tests ran in this audit.

| Module | Status | Evidence |
|---|---|---|
| Login, logout, session, admin OTP | Works (static) | Throttle, `password_verify`, session ID rotation, OTP path always exits before a session is granted. DB-backed tests are gated. |
| Public registration and role restriction | Works (tests) | 7/7 role-escalation attempts refused before any DB access (Linux-path copy of `RegistrationPublicRoleTest`). |
| Registration name matching | Partly verified, rule conflict | `RegistrationExactNamesTest` 76/76 pass, but older suites assert the opposite rule (see issue M-1). |
| Password recovery | Works (static) | Hashed OTP, 5 attempts, expiry, replay guard, uniform responses. |
| Documents (requests, queue, PDFs, fees, receipts) | Code OK. PDFs fail without vendor | TCPDF/FPDI are missing (H-1). PDF suites fail on the missing `tcpdf_parser.php`. |
| Appointments | Works (frontend and mobile tests) | Frontend and mobile suites pass. Backend atomicity suites are gated (need SQLite or the lab). |
| Complaints | Works (frontend and mobile tests) | Image serving checks the owner or admin role. |
| Residents and masterlist (admin) | Works (static) | Admin-only. SQL allowlisted. |
| Notifications and scheduled email | Works (static and tests) | Email delivery needs PHPMailer (H-1). |
| Identity / KYC screens | Deliberately locked | Policy-gated off pending institutional approval. The lock notice regression was fixed (M-2). |
| Analytics and reports | Works (tests) | Frontend suites pass. `AdministrativeRecordsTest` needs SQLite. |
| Mobile app (all screens) | Typecheck clean. 564/571 tests | The 7 failures are environmental (section 10). |

## 4. Issue inventory

| ID | Module | Severity | Type | Description | Root cause | Affected files | Status |
|---|---|---|---|---|---|---|---|
| H-1 | PDFs, email, OTP | High (setup) | Configuration | PDF generation and all outbound email fail with a fatal "class not found" error | `backend/vendor/{phpmailer,tecnickcom,setasign}` hold no files (12 metadata files in total). Dependencies are excluded from source on purpose, and `composer install` has not run in this checkout. | `backend/vendor/`, `composer.lock` | **Open.** Run `composer install --no-dev` in `backend/`. Composer is not available on this machine. |
| M-1 | Registration matching | Medium | Business rule / tests | `ResidentCreateSecurityTest` expects `Jr.` ≠ `JR`. The code (and `RegistrationExactNamesTest`) treats them as the same comparison key, and treats a middle initial as matching the full middle name. | `ResidentMatchingService::normalizeComparisonName()` was deliberately extended. The older suites were not updated. Automatic approval uses the separate strict `strictIdentityNames()`, so folded matches only produce "possible match" for human review. | `services/ResidentMatchingService.php`, `tests/ResidentCreateSecurityTest.php`, and probably `RegistrationEnrichment*Test.php`, `ManualApprovalMasterlistVisibilityTest.php`, `RegistrationManualLinkSyntheticTest.php` | **Open: owner decision.** Not changed, because business rules must not be assumed. |
| M-2 | Admin identity screens | Medium | Frontend / policy | The locked-identity notice no longer says it is "not automatic approval or validated anti-spoofing". Activation decision 9 requires that disclosure. | The notice was rewritten for basic registration and the sentence was dropped. | `frontend/src/components/IdentityPolicyContext.jsx` | **Fixed and verified.** |
| M-3 | Admin frontend | Medium | Performance | The whole admin site is one 1.25 MB JS chunk (324 KB gzipped) with no route code splitting | No `React.lazy` routes | `frontend/src/App.jsx` | Open. Recommended, but not done because it changes how every route loads and needs browser regression testing. |
| L-1 | Backend API | Low | API | About 20 error paths return HTTP 200 with `success:false` (for example "Method not allowed", "Database error", "Email and password are required"). | `jsonResponse()` defaults to status 200 and those call sites pass no code. | `controllers/NotificationController.php`, `AuthController.php` (lines 625–721), `ResidentController.php:21`, `DocumentController.php:302`, `ComplaintController.php:137` | Open. Not changed, because the published v11 Android app may rely on 200 responses on login. Change together with a client release. |
| L-2 | Mobile tooling | Low | Configuration | 6 ESLint errors on `tests/*.cjs` (`__dirname` undefined, display-name) | The Expo ESLint config linted Node CommonJS test scripts as browser modules | `mobile/eslint.config.js` | **Fixed and verified** (0 errors). |
| L-3 | Admin frontend | Low | Lint | Unused `i` in the appointment table map | Leftover parameter | `frontend/src/pages/Appointments.jsx` | **Fixed.** |
| L-4 | Admin frontend | Low | Lint | 5 remaining ESLint errors: fast-refresh export rule (dev-only HMR) in `IdentityPolicyContext.jsx` and a test fixture, and a set-state-in-effect report in `AppointmentSettings.jsx:80` | The set-state report is a false positive: state is set after `await` in a fetch-on-mount. | as listed | Open (no runtime effect). |
| L-5 | Test infrastructure | Low | Tests | Tests are hard-wired to Windows: `C:/xampp/php/ext` and `C:/xampp/php/php.exe`, `'junction'` symlinks, a `.codex-tmp` folder, and frozen `releases/…` folders that are not in this checkout | Written for the original Windows workstation | `tests/RegistrationPublicRoleTest.php`, `mobile/tests/kycFoundation.test.cjs`, `mobile/tests/unifiedMetroCache.test.cjs`, and others | Open |
| L-6 | Test infrastructure | Low | Tests | Stale fixtures: `SyntheticDemoAssociationTest`'s in-memory PDO rejects the newer query `SELECT id FROM registration_intakes WHERE user_id=?`. `RegistrationEnrichmentControllerTest` evals a rewritten copy of `AuthController.php`, which has drifted. | Production code changed and the fixtures were not updated | as listed | Open |
| L-7 | Release evidence | Low | Configuration | `SHA256SUMS.txt` does not match this checkout: 2,076 hash mismatches and 1,757 missing files out of 3,155 entries | Line-ending and checkout differences and later edits. It was stale before this audit. | `SHA256SUMS.txt` | Open (regenerate when the next release is frozen) |

## 5. Disabled and broken features

- **Broken in this checkout (setup):** PDF certificates (Barangay Clearance, Certification, Indigency, Business Clearance), payment-record PDFs and all email (registration OTP, admin login OTP, password recovery, scheduled email). Cause: H-1.
- **Disabled on purpose (policy):** identity/KYC processing, facial comparison, automatic identity approval and SMS delivery. These are gated off pending institutional authorization, as described in `AUTHORITATIVE-BASELINE.json` and `docs/OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt`. They are not bugs.
- **Production build:** `npm run build` stops with "Production requires an explicit HTTPS VITE_API_BASE_URL". This is by design. Builds must use an approved mode and endpoint.

## 6. Database audit

No database server was available, so the schema, migrations and data integrity could not be checked live. From reading the source:

- All queries use prepared statements. The dynamic fragments are table and column names from hard-coded allowlists (`UnifiedAnalytics::group`, `ResidentEnrichmentService::ALLOWLIST`, the complaint `status`/`response` field), lock suffixes (`FOR UPDATE`) and placeholder lists. Search uses `LIKE … ESCAPE` with bound values.
- Mutations run inside transactions with row locks, and outcomes the code cannot confirm are reported as "unconfirmed" rather than as success.
- Not verified: migration order, foreign keys and indexes against a live MariaDB. The recommended next step is to run the SQLite and lab suites (section 10).

## 7. API audit

- 141 routes in `routes/api.php` plus 27 intake routes in `integration/router.php`. Every handler exists.
- Every literal API path in `frontend/src` and `mobile/src` matches a backend route. No missing endpoints.
- CORS: explicit origin allowlist with credentials, and `Vary: Origin`. No wildcard.
- Routes with a numeric ID in the path reject a missing ID with 422.
- HTTP status codes are inconsistent on some error paths (L-1).

## 8. Security audit

| Area | Finding |
|---|---|
| Authentication | `password_verify`, a login throttle, session ID rotation on every privilege change, admin email OTP (6 digits, attempt-limited, rate-limited issuance), and credential versioning. |
| Authorization | Each routed handler was checked for an auth call. The only handlers without one are meant to be public: registration, login, password recovery, admin OTP steps (bound to a pending server-side challenge), registration OCR, and the public announcements list. |
| Ownership (IDOR) | `document/user`, `documents/my-requests`, `appointment/user`, `complaint/user` and `resident/profile` compare the path ID with the session user. `complaint/image` and `face/selfie` allow only the owner or an admin. `face/id-image`, `face/detail`, `ocr/detail`, `resident/{id}` and `notifications/detail` are admin-only. |
| Role escalation | Public registration refuses every non-`resident` role. Verified by running the controller: 7/7 refused. |
| CSRF | Synchronizer token plus Origin check on all mutating methods. |
| SQL injection | None found (section 6). |
| XSS | React escapes output. No `dangerouslySetInnerHTML` was found in the app paths reviewed. |
| File uploads | Strong (section 2). The WebP branch also rejects `<?php` content and unsafe filenames. |
| Secrets | No credentials in the worktree. `.env*` and the security configuration are excluded, and only examples are committed. |
| Remaining risks | None found in code. Identity features stay disabled until institutional review. |

## 9. Fixes implemented

| File | Change | Verification |
|---|---|---|
| `frontend/src/components/IdentityPolicyContext.jsx` | Added back the required disclosure to the identity-lock notice: "Staff review is not automatic approval or validated anti-spoofing." The new basic-registration wording is kept. | `LayoutPolicy.race.test.jsx` 9/9. Full frontend suite 360/360. |
| `frontend/src/pages/Appointments.jsx` | Removed the unused map index `i`. | ESLint error gone. Frontend suite 360/360. Build OK. |
| `mobile/eslint.config.js` | Added a block for `tests/**/*.cjs`: CommonJS source type, Node globals declared inline (no new dependency), `react/display-name` off for inline test mocks, and builtin-global redeclare allowed for the existing `/* global */` comments. | `eslint .`: 6 errors → 0 errors (5 earlier warnings remain). Mobile tests unchanged at 564/571. |

No backend, database or production files were changed.

## 10. Testing results (executed in this audit)

| Suite | Result |
|---|---|
| PHP syntax (`php -l`, 808 files) | All pass. The one exception is `tests/support/NotificationTransportProbe.php`, which redefines `curl_init()` on purpose as a test stub. |
| Route-to-handler resolution | 141/141 |
| Client-to-backend API path match | All matched |
| Backend suites (342) | **149 pass**: 72 with the default PHP, plus 77 with `php -n` and no PDO drivers, which is what those suites require. The remaining 193 did not run to completion here: 51 need signed acceptance approval, about 50 need pdo_sqlite (not installed), 11 need the pinned unified lab configuration, 6 need TCPDF (H-1), and about 20 need Apache, Tesseract, Windows paths or frozen release folders. About 7 are real assertion failures, all explained by M-1 or L-6. |
| Frontend Vitest | Before: 356/360. **After: 360/360** (58 files). |
| Frontend ESLint | Before: 6 errors. After: 5 errors (L-4) and 3 warnings. |
| Frontend build (`--mode unified`, local endpoint) | Success (output written outside the repo). |
| Mobile `tsc --noEmit` | Pass |
| Mobile `node --test` | 564/571 before and after. All 7 failures are environmental: #217 needs `C:/xampp/php/php.exe` (the same fixture run manually with Linux PHP exits 0 and its contract holds); #274 and #278 read frozen release folders that are not in this checkout; #558–561 need `unified/.codex-tmp`. Run from a scratch copy that had that folder, 3 of those 4 pass and #561 fails only in Windows-junction cleanup. |
| Mobile ESLint | Before: 6 errors. **After: 0 errors**, 5 warnings. |

## 11. Remaining issues and what could not be verified

- H-1: install the PHP dependencies with Composer, then re-run the 6 PDF suites and the email paths.
- M-1: the owner should decide whether `Jr.`/`JR` and middle initials fold together for duplicate detection and possible-match review. Then align either the older tests or `normalizeComparisonName()`.
- About 193 backend suites need SQLite-only PHP (the official `php:8.4-cli` image works), the private MariaDB lab, or signed acceptance approval. Without them, the following are **not verified** in this audit: DB-backed CRUD atomicity, migrations, concurrency, and live HTTP behaviour.
- Not verified at all: Android device behaviour, browser responsive layout (no browser automation), real SMTP/SMS delivery, and production.
- Optional improvements: M-3 code splitting, L-1 status codes (together with a mobile release), making the tests portable (L-5), refreshing the stale fixtures (L-6), and regenerating the release manifest (L-7).

## 12. Final system health assessment

The application code is secure and well structured, with consistently defensive transaction, authorization and upload handling. Nothing in the source prevents the implemented features from working. The real risks are operational: a checkout without `composer install` cannot produce PDFs or send any email, and the test suite only proves itself on the original Windows and lab setup. Fixing H-1 and adding a documented cross-platform test runner would give the most value next.

| Category | Total |
|---|---:|
| Modules audited | 12 |
| Features tested (automated, frontend + mobile + runnable backend) | 360 + 564 + 149 suites |
| Critical issues | 0 |
| High issues | 1 (setup) |
| Medium issues | 3 |
| Low issues | 7 |
| Bugs fixed | 3 (M-2, L-2, L-3) |
| Features restored | 1 (required identity-lock disclosure) |
| Issues remaining | 8 |
| Tests passed | Frontend 360, mobile 564, backend 149 suites |
| Tests failed | Frontend 0, mobile 7 (environmental), backend 193 not completed (mostly environment-gated) |
