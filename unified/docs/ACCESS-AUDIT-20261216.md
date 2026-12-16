# OroConnect: feature access audit, 2026-12-16

Scope: the authoritative worktree `development/defense2/unified`, covering the backend, the admin web app and the resident Android app. This audit follows `FULL-SYSTEM-AUDIT-20261216.md` from the same day. Nothing touched production or a live database.

## Result in one paragraph

No accidental access blockers were found. Every one of the 141 routed handlers enforces its gate on the server, either directly or through a shared helper. No resident-facing client calls an admin-only endpoint. The admin sidebar and the router list the same set of pages. Each restriction that exists is intentional and enforced on the server, and the UI explains it. The exception was the **Cashier & pricing** page (`/document-finance`). Its three action buttons could be disabled with no explanation. That is fixed (section 5).

## 1. How access works today

| Layer | Mechanism | Source |
|---|---|---|
| Role | `users.role` ENUM(`admin`,`resident`). There are no other roles. | `backend/schema.sql` |
| Admin gate | `oroconnect_require_admin()` returns 401 if signed out and 403 if the role is not admin. Admin sessions expire after 30 minutes of inactivity. | `backend/helpers/admin.php`, `session.php` |
| Resident gate | `oroconnect_require_session_user_id()`, plus the ownership check `oroconnect_assert_session_owns_user()` | `backend/helpers/session.php` |
| Account status | Suspended accounts lose their session. An unverified resident gets only a read-only registration-status session. | `session.php` |
| Service eligibility | Documents and appointments need `verified` status and full identity assurance. Complaints need `verified` status with full or name-only assurance. This is exposed to clients as `/me` → `service_capabilities`. | `helpers/verification.php`, `helpers/service_capabilities.php` |
| Separation of duties (finance) | `UnifiedServerAuthority` grants `fees.configure`, `cashier.collect`, `receipts.issue`, `requester.verify`, `documents.eligibility` and `documents.correct_snapshot` to individual admin IDs. The grants come **only** from the hash-pinned private server configuration (`staff_capabilities`), and each needs an approved policy reference. | `services/UnifiedServerAuthority.php` |
| Feature activation | `CoreReleasePolicy` disables registration, OCR, facial KYC and automatic approval until there is institutional approval. The admin UI locks only the four identity pages, and only when the server reports that release scope. | `config/CoreReleasePolicy.php`, `frontend/src/components/Layout.jsx` |

## 2. Restricted-feature inventory and classification

| Feature | Who is restricted | Where enforced | Intentional? | Type | Action |
|---|---|---|---|---|---|
| All admin pages and APIs | Residents and signed-out users | Backend `require_admin` and frontend `ProtectedRoute` | Yes | none | Kept |
| Documents and appointments (resident) | Unverified, pending, rejected or suspended residents, and residents with name-only assurance | Backend verification gates and mobile `useVerificationAccess` | Yes: identity policy | 6 | Kept. Mobile already shows a specific reason for each state. |
| Complaints (resident) | Residents who are not verified | Backend session gate and mobile gate | Yes | 6 | Kept |
| Identity pages (OCR, Verification Analytics, Verification Queue, Registration intake) | Everyone, while the release scope is `core-services-kyc-disabled` | `CoreReleasePolicy::blocked()` and `IdentityPolicyBoundary` | Yes: awaiting institutional authorization | 6 / 8 | Kept. A clear notice is shown. |
| Fee configuration | Admins without a `fees.configure` grant, or who are not `verified` | `DocumentFinanceService::canConfigureFee` / `configureFee` | Yes: separation of duties | 2 (by design) | Kept. The UI says "Only administrators with document pricing permission may change prices." |
| Cash collection and receipts | Admins without `cashier.collect` and `receipts.issue`, or when the cashier policy is not approved | `DocumentFinanceService` | Yes | 2 / 6 | Kept. **The disabled button now explains why** (section 5). |
| Payment records page section | Admins who are not `verified`, including the preserved legacy admin #1 | `DocumentFinance.jsx` and a server 403 | Yes: "core administrator compatibility does not confer financial access" | 2 | Kept. The UI says to ask the authorized administrator. |
| DEMO Linked Accounts page | All production builds | `privateSyntheticToolsEnabled` (dev server plus an explicit flag) | Yes: synthetic tooling | 6 | Kept |

## 3. What was deliberately **not** built, and why

The audit brief asked, where appropriate, for a database RBAC system, a permission-management screen and an access-request workflow. None was added:

- **Moving finance grants into an editable table would lower security.** Today an admin cannot grant themselves cash-collection rights, because grants live in server configuration that is pinned by hash. A web screen editable by admins would make that self-grant possible. That is the user-controlled privilege escalation the brief prohibits.
- **There are only two roles, and the boundary between them is enforced correctly.** Adding Staff, Doctor or other roles would add roles that do not exist in this application. The brief itself says not to.
- **New tables need a production migration.** Production (`oro_live_v2`, R11) is frozen pending consolidated verification, and `README.md` forbids unreviewed schema changes.
- **Residents already have an access-request path.** Verification is that path, through `VerificationCenter`. The admin side works through the Verification Queue and Registration intake.

If the barangay later needs admins to manage finance grants themselves, that is an owner decision. It would need a two-person approval rule so that no admin can grant their own rights.

## 4. Permission matrix

✔ = allowed. Grant = allowed only with the named server-configuration grant. — = denied (401/403).

| Module / operation | Signed out | Resident (unverified/pending) | Resident (verified, name-only) | Resident (verified, full) | Admin (core) | Admin (verified, with grant) |
|---|---|---|---|---|---|---|
| Public announcements, landing, download | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| Own registration status | — | ✔ | ✔ | ✔ | — | — |
| Own profile, photo, password | — | — | ✔ | ✔ | ✔ | ✔ |
| Request documents (own) | — | — | — | ✔ | — | — |
| Book, reschedule or cancel appointments (own) | — | — | — | ✔ | — | — |
| File and view complaints (own) | — | — | ✔ | ✔ | — | — |
| View own receipts and receipt PDFs | — | — | ✔ | ✔ | — | — |
| Document queue, status changes, walk-in, PDFs | — | — | — | — | ✔ | ✔ |
| Residents and masterlist export | — | — | — | — | ✔ | ✔ |
| Appointments admin, settings, officials | — | — | — | — | ✔ | ✔ |
| Announcements, complaints admin, notifications | — | — | — | — | ✔ | ✔ |
| Activity logs, analytics | — | — | — | — | ✔ | ✔ |
| Configure fees | — | — | — | — | — | Grant: `fees.configure` |
| Record requester check / eligibility | — | — | — | — | — | Grant: `requester.verify` / `documents.eligibility` |
| Record cash and issue receipt | — | — | — | — | — | Grant: `cashier.collect` + `receipts.issue`, approved cashier policy |
| Identity / KYC review | — | — | — | — | Locked by release policy | Locked by release policy |

The web and mobile apps follow the same backend rules. Neither keeps a separate permission table.

## 5. Change made

**Problem:** on `/document-finance`, three buttons could be disabled with no explanation: *Confirm physical payment and issue digital receipt*, *Record requester outcome* and *Evaluate using approved eligibility source*. The cash button alone has seven possible reasons. The policy-reference input that unlocks *Record requester outcome* also had no visible label.

**Fix:**

| File | Change |
|---|---|
| `frontend/src/admin/payments/financeBlockers.js` (new) | Three pure functions that return plain-language reasons. Each button's `disabled` state is now derived from these lists, so the explanation and the state cannot drift apart. The new conditions are logically identical to the old ones. |
| `frontend/src/pages/DocumentFinance.jsx` | Renders the reasons under each disabled button and links them with `aria-describedby`. Adds a visible label "Approved requester policy reference" and keeps the existing `aria-label`. |
| `frontend/src/pages/DocumentFinanceBlockers.race.test.jsx` (new) | 6 tests: the pure function for each reason, the reasons appearing and clearing, a missing cashier permission, status and requester prerequisites, and the label and hints. |

No backend, database or permission logic changed.

## 6. Tests

| Check | Result |
|---|---|
| New tests written first, then the change | All 6 failed for the expected reasons, then passed after the change |
| Finance-related suites (4 files) | 28/28 |
| Full frontend Vitest | **366/366** (was 360; +6 new) |
| ESLint on changed files | Clean. The repository total is unchanged at 5 errors (L-4 in the earlier audit). |
| Production build (`--mode unified`, approved local endpoint, output outside the repo) | Success |
| Route-to-auth-gate map (all 141 routes) | Every non-public handler reaches `require_admin`, a session gate or an ownership gate |
| Client API paths (mobile) against admin-only gates | No resident call reaches an admin-only gate |

**Not verified here:** live HTTP 401/403 behaviour against a running MariaDB, session revocation during an active session, concurrent permission changes, and behaviour on a real device. No database or device was available. The DB-backed backend suites need the lab setup described in the earlier audit.

## 7. Remaining restrictions (kept on purpose)

- KYC, OCR, facial verification and automatic approval: locked by `CoreReleasePolicy` until institutional authorization.
- Finance grants: issued only through reviewed server configuration.
- Legacy admin #1: core admin access only, with no financial actions (`preserved_admin_statuses`).
- Synthetic demo tools: development servers only.
