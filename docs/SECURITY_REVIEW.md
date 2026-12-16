# Security Review

The security properties of the OroConnect backend: what is enforced, where it is
enforced, what the residual risks are, and what was deliberately not built.
Written for the reviewers assessing this work and for whoever operates the
system.

This system holds personal information, photographs of government IDs,
biometric evidence, complaints and official documents belonging to the residents
of Barangay 34 Oro Site. The Philippine Data Privacy Act applies. The review
below is written with that in mind rather than as a generic checklist.

---

## 1. Credentials and secrets

| Property | Where | How |
| --- | --- | --- |
| Passwords are hashed, never stored | `utils/crypto.ts` | bcrypt, cost 12 |
| Legacy hashes keep working | same | `bcryptjs` accepts `$2a`/`$2b`/`$2y`; PHP's `password_hash()` wrote `$2y` |
| One-time codes are hashed | `otpRepository`, `authService` | Only a digest is stored. A plaintext code exists in memory long enough to be emailed, and nowhere else |
| Reset tokens are hashed | same | Digest only |
| Random values are cryptographic | `utils/crypto.ts` | `randomBytes` for tokens, `randomInt` for numeric codes — `randomInt` avoids the modulo bias a `randomBytes % 10` loop introduces |
| Secret comparison is constant-time | `timingSafeEqual` | Both sides are SHA-256'd first, so the comparison stays constant-time when lengths differ, which a bare `timingSafeEqual` cannot do |
| No secret reaches a client bundle | `config/env.ts` | Every secret is read in one module. `VITE_*` and `EXPO_PUBLIC_*` carry the API base URL and nothing else |
| No real credential in the repository | `.gitignore` | `.env` is ignored, `.env.example` holds placeholders only. Verified: none of the project's real hostnames appear in any example file |

### The signing secret

`APP_SECRET` signs session cookies and CSRF tokens. In production it is
required, and both `config/env.ts` and `neon.ts` refuse to start or deploy
without it — a process-random fallback would silently invalidate every session
on each cold start of a serverless isolate. Minimum 32 characters, enforced.

Rotating it signs every open session out. That is the intended emergency
response to a suspected leak, and it is documented as such in `.env.example`.

---

## 2. Sessions

A signed, stateless cookie carrying the user id, an expiry and the account's
`auth_version`.

| Property | How |
| --- | --- |
| Not readable by script | `HttpOnly` |
| Not sent to other origins | `SameSite`, `Path=/`; `None` + `Secure` in production because the mobile app and the API are different origins |
| Encrypted in transit | `Secure` in production, plus HSTS |
| Revocable | `auth_version`. Changing a password increments it in the same statement that writes the new hash, so every session issued against the old credential stops validating immediately |
| Forgery-resistant | HMAC over the payload with `APP_SECRET`. Verified: a crafted cookie is refused with 401 |

### Changing your own password

`authService.changePassword` bumps `auth_version`, which retires the cookie the
request arrived with. The response issues a replacement so the person stays
signed in **on that device only**; every other session is gone. That is the
correct behaviour when the reason for the change is a suspected compromise.

---

## 3. CSRF

Double-submit, bound to an `HttpOnly` seed cookie.

The token is an HMAC over a random seed held in a cookie a third-party site can
neither read nor set. Binding to that seed also stops a token minted for one
browser being replayed from another. Tokens roll hourly, with the previous hour
still accepted so a request in flight across the boundary is not rejected.

Verified three ways in `smoke:http`: a mutation with no token is refused, a
mutation with a well-formed token bound to a *different* seed is refused, and
the seed cookie is `HttpOnly` and is not itself the token.

Safe methods are never checked, because a `GET` never mutates anything in this
API.

---

## 4. Authorization

Declared per route in `src/routes.ts`, next to the path, so the whole policy is
readable in one place rather than scattered across handlers.

| Guard | Routes |
| --- | --- |
| none | 17 |
| `requireAuth` | 32 |
| `requireVerifiedResident` | 4 |
| `requireAdmin` | 90 |

- **Privilege escalation**: no route can grant the administrator role. An
  administrator is created only by `scripts/create-admin.ts`, run at a server
  console by someone who already holds the database credentials. An endpoint
  that could create one would be an escalation path.
- **Horizontal access**: routes that accept an id in the path call
  `assertCanAccessUser`, so a resident asking for `/documents/my-requests/42`
  gets their own records or a refusal, never someone else's.
- **Administrator sign-in requires a second factor** — a code emailed to the
  account — on every sign-in, not only on new devices.

Verified: a guest is refused on `/me`, `/profile`, `/notifications/my`,
`/verification/status`, `/residents`, `/admin/dashboard` and `/face/queue`, with
401 and no information about what lies behind them.

---

## 5. Account enumeration

A request for a verification code, a password reset request and a failed sign-in
all answer identically whether or not the address is registered:

> "If that email address can receive mail, a verification code is on its way."

> "Those sign-in details are not correct."

Sign-in also compares against a fixed invalid hash when no account exists, so the
response time does not reveal whether the address is known.

Verified in `smoke:http`: an unregistered address fails with wording that does
not say it is unregistered.

---

## 6. Rate limiting

Counted in `rate_limit_events`, keyed by action and caller.

| Action | Limit | Window |
| --- | --- | --- |
| Sign-in | 10 attempts | 15 minutes |
| One-time code requests | 5 | 1 hour |
| Incorrect code attempts | 5 per challenge | code lifetime (10 minutes) |
| OCR extraction | 12 | 1 minute |

The caller key comes from `X-Forwarded-For` / `X-Real-IP`. It is used **only**
to spread limits across callers — never as identity and never for
authorization — because a proxy header is attacker-controlled.

---

## 7. Injection

- **SQL**: every query is parameterised. There is no string concatenation of
  user input into SQL anywhere in `repositories/`. Where a clause must be built
  dynamically (the queue's status filter and `LIMIT`/`OFFSET`), the *shape* is
  chosen from a fixed set and the *values* are still bound.
- **LIKE wildcards**: search input is escaped (`=` → `==`, `%` → `=%`,
  `_` → `=_`) and matched with `ESCAPE '='`, so a resident searching for `50%`
  does not match every row. Verified against the real server — it is the server
  that interprets `ESCAPE`.
- **Spreadsheet formulas**: the masterlist CSV export escapes leading `=`, `+`,
  `-` and `@`, so a value typed into a resident record cannot execute when the
  export is opened.
- **File type**: uploads are identified by magic bytes, not by filename or the
  client-supplied content type. JPEG and PNG only for images.
- **Object keys**: validated and confined to a fixed set of namespaces, so a
  crafted key cannot address storage outside its area.

---

## 8. Error handling

```ts
console.error("[error]", (err as Error).stack ?? err);
return failure(c, 500, "The request could not be completed.", "INTERNAL_ERROR");
```

Stack traces, SQL statements and connection strings are logged server-side and
never returned. Deliberate `AppError`s keep their message, because those
messages were written to be read by a resident. Database error codes are mapped
to safe responses: `45000` (an immutability trigger) becomes 409 with the
trigger's own message, which names the rule violated; `23505` becomes a generic
conflict; connection and timeout codes become 503.

Verified: no response body in the smoke suite contains a stack trace, and a
request with no body is a 400 rather than an unhandled 500.

---

## 9. Transport and headers

TLS to the database is `verify-full`, not `require`. Neon issues connection
strings with `sslmode=require`, which encrypts but does not verify the server;
the backend upgrades every connection string before connecting. **This is never
weakened to resolve a connection error** — a verification failure means
something is wrong with the chain or the hostname.

Response headers on every route:

```
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
Referrer-Policy: no-referrer
Cross-Origin-Resource-Policy: same-site
Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox
Permissions-Policy: camera=(), geolocation=(), microphone=()
Cache-Control: no-store
Strict-Transport-Security: max-age=31536000; includeSubDomains   (production)
```

The CSP forbids everything because this API serves JSON and file downloads, never
HTML. `sandbox` neutralises any response a browser sniffs as a document.
`Cache-Control: no-store` keeps personal data, government IDs and official
documents out of shared proxies and off disk.

CORS is credentialed with an explicit origin allow-list. A wildcard is not
permitted and is not accepted — the session cookie travels with every request,
so any listed site can act as a signed-in resident.

---

## 10. Personal data

| Data | Protection |
| --- | --- |
| Government ID images | Private bucket; served only by `GET /face/id-image/:id` behind `requireAdmin` |
| Selfies | Private bucket; `GET /face/selfie/:id` behind `requireAdmin` |
| Complaint photographs | Private bucket; authenticated route |
| Generated documents | Private bucket; authenticated route, with draft and released states distinguished by header |
| Profile photos | Private bucket; `GET /profile/photo`, own photo only |
| OCR raw text | Withheld from list responses; visible only in a single-record view |
| ID photographs submitted for OCR | **Not retained.** `ocr_logs.image_path` is always written `NULL` |

**There are no presigned URLs.** A presigned URL is a bearer token in a link: it
works for anyone holding it, for as long as it lives, with no further check. For
government IDs and biometric evidence that is the wrong trade, so
`storageService.ts` has no presigned-URL function and the
`@aws-sdk/s3-request-presigner` package was removed. The mobile app's
`getUploadsBaseUrl()` was removed for the same reason — it existed to construct
static file paths.

The web and mobile apps never connect to PostgreSQL. Database credentials exist
only in `backend/.env` and in the deployed function's environment.

---

## 11. Integrity

29 of the 36 database triggers exist to refuse a write that would rewrite or
remove a protected record: audit
logs, fee versions, receipts and their events, financial audit, policy
snapshots, eligibility decisions, PDF artifacts and events, verification
timelines and review logs, and the registration intake trail. These are the
records most likely to be disputed, so they are append-only by construction
rather than by convention. A fee is superseded by a new version; it is never
edited.

No integrity trigger was disabled at any point, including during testing.

Concurrency:

- Status changes carry the status the administrator was looking at and are
  applied with a compare-and-set, so a decision made against a stale screen is
  refused rather than silently overwriting someone else's.
- Official records use an opaque revision token (`expected_revision`), so two
  administrators editing the same record cannot both win.
- Registration and administrative record creation share an advisory transaction
  lock on the normalised name, so the same person cannot be created twice
  concurrently. The lock is transaction-scoped, so a crashed worker cannot hold
  it indefinitely.
- The notification outbox is claimed with `FOR UPDATE SKIP LOCKED`, so two
  workers never claim the same message.

---

## 12. Honesty constraints

These are security properties too: a system that overstates what it knows is a
system that will be trusted further than it deserves.

| Constraint | How it is held |
| --- | --- |
| No fabricated OCR results | With no provider configured, fields are empty and the resident is asked to type them. `runConfiguredProvider` throws rather than inventing anything |
| No fabricated biometric scores | A verification submission records `match_confidence: 0` and `liveness_passed: false` |
| No claimed identity assurance | `INDEPENDENT_IDENTITY_ASSURANCE_AVAILABLE = false`. A masterlist name match decides account access, and the code says in as many words that it is **not** government ID authentication, biometric verification or liveness verification |
| No approval without a person | `AUTOMATIC_APPROVAL_ENABLED = false` |
| No draft presented as official | Draft and released PDFs carry different `X-Oroconnect-Document-State` headers |
| No delivery claimed without evidence | A message is `accepted`, `rejected` or `unknown`. SMS, having no approved provider, is settled as `rejected` with `sms_not_implemented` — never silently dropped, never reported as sent |
| No silent failure | A failed transaction never returns success |
| Demonstration data never counted as real | Excluded from every operational figure via `NOT EXISTS` against `synthetic_demo_accounts`. Demo identities cannot sign in and never receive a real notification |

---

## 13. Residual risks

Stated plainly rather than omitted.

| Risk | Severity | Mitigation / status |
| --- | --- | --- |
| **90 administrative routes have not been exercised.** Their guards are verified, their responses are not | Medium | `npm run smoke:admin` is written and ready; it needs an administrator account to exist. Until then the authorization boundary is tested but the behaviour behind it is not |
| **Rate limits are keyed on a proxy-supplied address.** Someone with many addresses can spread attempts | Low | Inherent to IP-based limiting. Per-account limits on codes and attempts bound the damage. Worth revisiting if abuse appears |
| **No account lockout**, only rate limiting | Low | Deliberate: lockout is itself a denial-of-service vector against a resident. The 10-attempts-per-15-minutes limit plus bcrypt cost 12 makes online guessing impractical |
| **`scripts/admin-smoke.ts` can mint a session** | Low | Only with `APP_SECRET` and the database credentials, which is already full control. It refuses to run with `NODE_ENV=production`, and nothing in `src/` can do it |
| **A single `APP_SECRET` signs both sessions and CSRF tokens** | Low | The two are domain-separated by a prefix in the signed payload. Separate secrets would be marginally better and are a reasonable future change |
| **Mobile changes are unverified** | Low | `mobile/node_modules` is absent; the edits are source-only. Install and typecheck before release |
| **Email is not configured**, so codes are written to the server log | Medium in production, correct in development | Intentional default: no real resident is contacted from a development machine. **Must be configured before the system is used for real**, and the log must not be the delivery channel in production |
| **Barangay Clearance cannot be printed** | Not a security risk | Returns 503 naming the missing template rather than approximating an official document |

---

## 14. Not built, on purpose

| Not built | Why |
| --- | --- |
| Automatic registration approval | Its legacy enablement gates were tied to a test rig that no longer exists. Approving a resident's account without a person looking is not a behaviour to re-enable by inference |
| An OCR provider integration | Choosing a third party that will see photographs of residents' government IDs is a decision for the barangay to make and record. Writing the integration would pre-empt it |
| Presigned URLs | See §10 |
| SMS delivery | No approved provider |
| Demo identity creation through the API | An operator action. A development-only capability must not be reachable through a production endpoint |
| Retention of ID photographs submitted for OCR | A text-extraction attempt does not need to keep a photograph of someone's government ID |
