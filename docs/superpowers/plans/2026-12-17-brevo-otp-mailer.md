# Brevo OTP Mailer Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deliver OTP verification emails through Brevo's transactional HTTP API while preserving the existing three-way delivery outcome.

**Architecture:** A dependency-free transport module POSTs to Brevo and maps HTTP results onto `accepted` / `rejected` / `unknown`. `sendEmail` becomes a selector over `env.mail.provider`, keeping the nodemailer SMTP path and the development log-only path intact. The transport takes its config and its `fetch` as parameters so it is testable without network access and without importing `env.ts` (which throws at import when `DATABASE_URL` is unset).

**Tech Stack:** TypeScript 7, Node 26 (native type stripping, built-in `node:test`), Hono, Neon Functions. No new runtime dependencies.

**Spec:** `docs/superpowers/specs/2026-12-17-brevo-otp-mailer-design.md`

## Global Constraints

- `tsconfig.json` sets `erasableSyntaxOnly`: no `enum`, no `namespace`, no parameter properties. Use union string literals and plain `const` objects.
- `verbatimModuleSyntax` is on: type-only imports must use `import type`.
- Relative imports carry the `.ts` extension (`rewriteRelativeImportExtensions`).
- `strict` is on.
- The three-way `DeliveryOutcome` contract is load-bearing for `notificationService.ts`. Never widen, rename, or add a fourth state.
- Never log or return a plaintext OTP or the Brevo API key in any provider response, error message, or console line.
- Brevo endpoint: `POST https://api.brevo.com/v3/smtp/email`, headers `api-key`, `content-type: application/json`, `accept: application/json`. Success is `201`.
- Resident-facing copy keeps the existing sign-off: `Barangay 34 Oro Site, Legazpi City`.

## Review Focus

Input classes the spec implies but which no obvious happy-path test exercises. Each has a test assigned to the task that owns the code.

1. **Request timeout / network drop** must map to `unknown`, never `rejected` — the message may already be queued at Brevo. (Task 1)
2. **HTTP 429 rate limit** must map to `rejected` with a provider response that names rate limiting, so an operator reading the ledger sees a transient cause rather than a bad address. (Task 1)
3. **2xx with an unparseable or `messageId`-less body** must still be `accepted` — a response-parsing failure after acceptance must not be reported as a delivery failure. (Task 1)
4. **The API key must never appear** in any returned `providerResponse` or thrown error text, including on a 401. (Task 1)
5. **An oversized Brevo error body** must be truncated before it reaches the `provider_response` ledger column. (Task 1)

---

### Task 1: Brevo transport

**Files:**
- Create: `backend/src/services/mail/types.ts`
- Create: `backend/src/services/mail/templates.ts`
- Create: `backend/src/services/mail/brevoTransport.ts`
- Create: `backend/tests/brevoTransport.test.ts`
- Modify: `backend/src/services/mailService.ts` (re-export the moved types and templates)
- Modify: `backend/package.json` (add `test:unit` script)
- Modify: `backend/tsconfig.json` (add `tests` to `include`)

**Interfaces:**
- Consumes: nothing from earlier tasks.
- Produces:
  - `backend/src/services/mail/types.ts`:
    - `export type DeliveryOutcome = { state: "accepted"; providerResponse: string } | { state: "rejected"; providerResponse: string } | { state: "unknown"; providerResponse: string }`
    - `export type MailMessage = { to: string; subject: string; text: string; html?: string }`
    - `export type MailBody = Omit<MailMessage, "to">`
    - (moved verbatim out of `mailService.ts`)
  - `backend/src/services/mail/templates.ts`:
    - `export function otpEmail(code: string, purpose: string, minutes: number): MailBody`
    - `export function plainEmail(subject: string, body: string): MailBody`
    - (moved verbatim out of `mailService.ts`; must not import `env.ts`, so it stays unit-testable)
  - `backend/src/services/mail/brevoTransport.ts`:
    - `export type BrevoConfig = { apiKey: string; fromEmail: string; fromName: string; replyTo: string; timeoutMs: number; endpoint: string }`
    - `export const BREVO_ENDPOINT: string` — `"https://api.brevo.com/v3/smtp/email"`
    - `export const MAX_PROVIDER_RESPONSE = 500`
    - `export function sendViaBrevo(message: MailMessage, config: BrevoConfig, fetchImpl?: typeof fetch): Promise<DeliveryOutcome>`

- [ ] **Step 1: Add the test runner script and include path**

In `backend/package.json` scripts add: `"test:unit": "node --test tests/"`. Leave the existing `test` script (http-smoke) unchanged.
In `backend/tsconfig.json`, add `"tests"` to the `include` array.

- [ ] **Step 2: Split the pure pieces out of `mailService.ts`**

Move `DeliveryOutcome`, `MailMessage` and `MailBody` into `mail/types.ts`, and `otpEmail` and `plainEmail` into `mail/templates.ts`, all unchanged. Add re-export lines to `mailService.ts` for all five, so every existing importer (`authService.ts`, `notificationService.ts`) keeps working untouched. Neither new module may import `env.ts`: it throws at import when `DATABASE_URL` is unset, which would make every unit test unrunnable.

- [ ] **Step 3: Write the failing tests**

```ts
// backend/tests/brevoTransport.test.ts
import { test } from "node:test";
import assert from "node:assert/strict";
import { sendViaBrevo, type BrevoConfig } from "../src/services/mail/brevoTransport.ts";

const config: BrevoConfig = {
  apiKey: "xkeysib-SECRET-VALUE",
  fromEmail: "no-reply@oroconnect.ph",
  fromName: "OroConnect",
  replyTo: "",
  timeoutMs: 5000,
  endpoint: "https://api.brevo.com/v3/smtp/email",
};
const message = { to: "resident@example.com", subject: "Code", text: "123456" };

function stub(status: number, body: unknown) {
  return async () => new Response(typeof body === "string" ? body : JSON.stringify(body), { status });
}

test("201 with a messageId is accepted and carries it", async () => {
  const out = await sendViaBrevo(message, config, stub(201, { messageId: "<abc@brevo>" }) as typeof fetch);
  assert.equal(out.state, "accepted");
  assert.match(out.providerResponse, /abc@brevo/);
});

test("2xx with an unparseable body is still accepted", async () => {
  const out = await sendViaBrevo(message, config, stub(201, "not json at all") as typeof fetch);
  assert.equal(out.state, "accepted");
});

test("400 is rejected and carries the Brevo error code", async () => {
  const out = await sendViaBrevo(message, config, stub(400, { code: "invalid_parameter", message: "bad email" }) as typeof fetch);
  assert.equal(out.state, "rejected");
  assert.match(out.providerResponse, /invalid_parameter/);
});

test("429 is rejected and names rate limiting", async () => {
  const out = await sendViaBrevo(message, config, stub(429, { code: "too_many_requests", message: "slow down" }) as typeof fetch);
  assert.equal(out.state, "rejected");
  assert.match(out.providerResponse, /429|too_many_requests/);
});

test("500 is unknown", async () => {
  const out = await sendViaBrevo(message, config, stub(500, { code: "internal" }) as typeof fetch);
  assert.equal(out.state, "unknown");
});

test("a network failure is unknown", async () => {
  const boom = (async () => { throw new TypeError("fetch failed"); }) as unknown as typeof fetch;
  const out = await sendViaBrevo(message, config, boom);
  assert.equal(out.state, "unknown");
});

test("a timeout is unknown, never rejected", async () => {
  const hang = ((_u: unknown, init?: RequestInit) =>
    new Promise((_res, rej) => {
      init?.signal?.addEventListener("abort", () => rej(new DOMException("aborted", "AbortError")));
    })) as unknown as typeof fetch;
  const out = await sendViaBrevo(message, { ...config, timeoutMs: 20 }, hang);
  assert.equal(out.state, "unknown");
});

test("the api key never appears in a provider response", async () => {
  const out = await sendViaBrevo(message, config, stub(401, { code: "unauthorized", message: "Key not found" }) as typeof fetch);
  assert.equal(out.state, "rejected");
  assert.ok(!out.providerResponse.includes("xkeysib-SECRET-VALUE"));
});

test("an oversized error body is truncated", async () => {
  const out = await sendViaBrevo(message, config, stub(400, { code: "x", message: "z".repeat(5000) }) as typeof fetch);
  assert.equal(out.state, "rejected");
  assert.ok(out.providerResponse.length <= 500);
});

test("the request carries the api-key header, the sender and both bodies", async () => {
  let seen: RequestInit | undefined;
  const spy = (async (_u: unknown, init?: RequestInit) => { seen = init; return new Response(JSON.stringify({ messageId: "<m>" }), { status: 201 }); }) as unknown as typeof fetch;
  await sendViaBrevo({ ...message, html: "<b>123456</b>" }, config, spy);
  const headers = new Headers(seen?.headers);
  assert.equal(headers.get("api-key"), "xkeysib-SECRET-VALUE");
  const body = JSON.parse(String(seen?.body));
  assert.equal(body.sender.email, "no-reply@oroconnect.ph");
  assert.deepEqual(body.to, [{ email: "resident@example.com" }]);
  assert.equal(body.textContent, "123456");
  assert.equal(body.htmlContent, "<b>123456</b>");
  assert.ok(!("replyTo" in body), "an empty replyTo is omitted");
});
```

- [ ] **Step 4: Run the tests to verify they fail**

Run: `cd backend && npm run test:unit`
Expected: FAIL — cannot find module `brevoTransport.ts`.

- [ ] **Step 5: Implement `sendViaBrevo` in `backend/src/services/mail/brevoTransport.ts`**

Signature as in Interfaces. Use `AbortSignal.timeout(config.timeoutMs)` for the request signal. Mapping, in order:

- Response `ok` (2xx) → `accepted`. Try to read `messageId` from the JSON body; a parse failure or missing field falls back to the literal `"accepted"` — it must not change the state.
- Status 400–499 → `rejected`, provider response built from the status and the body's `code`/`message`.
- Status ≥ 500 → `unknown`.
- Any thrown error (including `AbortError`) → `unknown`.

Every provider response passes through one truncation helper capped at `MAX_PROVIDER_RESPONSE`. Build the response string only from the status and the parsed Brevo body, never from the config or the request, so the key cannot leak. Omit `replyTo` from the payload when `config.replyTo` is empty.

- [ ] **Step 6: Run the tests to verify they pass**

Run: `cd backend && npm run test:unit`
Expected: PASS, 10 tests.

- [ ] **Step 7: Typecheck**

Run: `cd backend && npm run typecheck`
Expected: no errors.

- [ ] **Step 8: Commit**

```bash
git add -- backend/src/services/mail backend/src/services/mailService.ts backend/tests/brevoTransport.test.ts backend/package.json backend/tsconfig.json
git commit -m "add Brevo transactional email transport" -- backend/src/services/mail backend/src/services/mailService.ts backend/tests/brevoTransport.test.ts backend/package.json backend/tsconfig.json
```

---

### Task 2: Mail configuration

**Files:**
- Create: `backend/src/config/mailProvider.ts`
- Modify: `backend/src/config/env.ts`
- Modify: `backend/.env.example`
- Modify: `backend/neon.ts`
- Create: `backend/tests/mailConfig.test.ts`

**Interfaces:**
- Consumes: nothing.
- Produces: `env.mail`, shaped
  `{ provider: "brevo" | "smtp" | "none"; brevoApiKey: string; from: string; replyTo: string; timeoutMs: number }`.
  `env.smtp` stays exactly as it is today.
  `backend/src/config/mailProvider.ts`:
  - `export type MailProvider = "brevo" | "smtp" | "none"`
  - `export function resolveMailProvider(raw: string, hasKey: boolean, hasSmtpHost: boolean): MailProvider`

  This lives in its own module rather than in `env.ts`, because `env.ts` throws at import when `DATABASE_URL` is unset — a test importing it could never run. `env.ts` imports from here.

- [ ] **Step 1: Write the failing tests**

```ts
// backend/tests/mailConfig.test.ts
import { test } from "node:test";
import assert from "node:assert/strict";
import { resolveMailProvider } from "../src/config/mailProvider.ts";

test("an explicit brevo provider with a key resolves to brevo", () => {
  assert.equal(resolveMailProvider("brevo", true, false), "brevo");
});

test("an explicit brevo provider without a key throws", () => {
  assert.throws(() => resolveMailProvider("brevo", false, false), /BREVO_API_KEY/);
});

test("no provider set falls back to smtp when a host is configured", () => {
  assert.equal(resolveMailProvider("", false, true), "smtp");
});

test("no provider and no smtp host resolves to none", () => {
  assert.equal(resolveMailProvider("", false, false), "none");
});

test("an unrecognised provider throws", () => {
  assert.throws(() => resolveMailProvider("sendgrid", false, false), /MAIL_PROVIDER/);
});
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `cd backend && npm run test:unit`
Expected: FAIL — cannot find module `mailProvider.ts`.

- [ ] **Step 3: Implement the config**

Create `backend/src/config/mailProvider.ts` with `MailProvider` and `resolveMailProvider` as specified. Then in `backend/src/config/env.ts`, import it and add a `mail` block to the `env` object reading `MAIL_PROVIDER`, `BREVO_API_KEY`, `MAIL_FROM` (same default as `env.smtp.from`), `MAIL_REPLY_TO` and `MAIL_TIMEOUT_MS` (default 10000), calling `resolveMailProvider` so a misconfiguration fails at import. Leave the `smtp` block untouched.

- [ ] **Step 4: Run the tests to verify they pass**

Run: `cd backend && npm run test:unit`
Expected: PASS.

- [ ] **Step 5: Document the variables in `backend/.env.example`**

Rewrite the `--- Email ---` section in the file's existing voice: `MAIL_PROVIDER` (`brevo`, `smtp`, or empty to log instead of send — the safe development default, so no real resident is contacted from a dev machine), `BREVO_API_KEY`, `MAIL_FROM`, `MAIL_REPLY_TO`, `MAIL_TIMEOUT_MS`. Keep the existing `SMTP_*` lines. State that Brevo only accepts a `MAIL_FROM` whose address or domain is verified in the Brevo dashboard, and that nothing in the file is a real credential.

- [ ] **Step 6: Declare the variables in `backend/neon.ts`**

Add to `functions.api.env`: `MAIL_PROVIDER`, `MAIL_FROM`, and `BREVO_API_KEY: { value: process.env.BREVO_API_KEY, required: true }`, each with a comment matching the file's existing style. Without this they never reach the deployed function.

- [ ] **Step 7: Typecheck**

Run: `cd backend && npm run typecheck`
Expected: no errors.

- [ ] **Step 8: Commit**

```bash
git add -- backend/src/config/mailProvider.ts backend/src/config/env.ts backend/.env.example backend/neon.ts backend/tests/mailConfig.test.ts
git commit -m "add mail provider configuration" -- backend/src/config/mailProvider.ts backend/src/config/env.ts backend/.env.example backend/neon.ts backend/tests/mailConfig.test.ts
```

---

### Task 3: Route `sendEmail` through the selected provider

**Files:**
- Modify: `backend/src/services/mailService.ts`

**Interfaces:**
- Consumes: `sendViaBrevo`, `BrevoConfig`, `BREVO_ENDPOINT` (Task 1); `env.mail` (Task 2).
- Produces: `sendEmail(message: MailMessage): Promise<DeliveryOutcome>` — unchanged signature and unchanged three-way contract.

- [ ] **Step 1: Implement the selector**

Rewrite the body of `sendEmail` to branch on `env.mail.provider`:
- `"brevo"` → `sendViaBrevo(message, config)`, where the config is built once from `env.mail` (split `env.mail.from` into name and address when it is in `Name <addr>` form, else use the bare address with an empty name).
- `"smtp"` → the existing nodemailer path, moved unchanged into its own `sendViaSmtp` function in this file.
- `"none"` → the existing `console.warn` plus `{ state: "rejected", providerResponse: "mail_not_configured" }`.

Keep the module-level transporter cache for the SMTP path only. The re-exports added in Task 1 stay, so no caller changes.

- [ ] **Step 2: Typecheck**

Run: `cd backend && npm run typecheck`
Expected: no errors.

- [ ] **Step 3: Verify the unconfigured path still refuses to send**

Run: `cd backend && npm run test:unit && npm run smoke:http`
Expected: unit tests PASS; the smoke run reports no new failures against its previous baseline.

- [ ] **Step 4: Commit**

```bash
git add -- backend/src/services/mailService.ts
git commit -m "route email through the configured provider" -- backend/src/services/mailService.ts
```

---

### Task 4: HTML body for the OTP email

**Files:**
- Modify: `backend/src/services/mail/templates.ts`
- Create: `backend/tests/otpEmail.test.ts`

**Interfaces:**
- Consumes: `MailBody` and `templates.ts` (Task 1).
- Produces: `otpEmail(code: string, purpose: string, minutes: number): MailBody` — same signature, now returning `html` as well as `text`.

- [ ] **Step 1: Write the failing tests**

```ts
// backend/tests/otpEmail.test.ts
import { test } from "node:test";
import assert from "node:assert/strict";
import { otpEmail } from "../src/services/mail/templates.ts";

test("the code and the expiry appear in both bodies", () => {
  const mail = otpEmail("123456", "registration", 10);
  assert.match(mail.text, /123456/);
  assert.ok(mail.html);
  assert.match(mail.html, /123456/);
  assert.match(mail.html, /10 minutes/);
  assert.match(mail.html, /registration/);
});

test("the barangay sign-off is in both bodies", () => {
  const mail = otpEmail("123456", "password reset", 10);
  assert.match(mail.text, /Barangay 34 Oro Site, Legazpi City/);
  assert.match(mail.html ?? "", /Barangay 34 Oro Site, Legazpi City/);
});

test("html-significant characters in the purpose are escaped", () => {
  const mail = otpEmail("123456", "<script>alert(1)</script>", 10);
  assert.ok(!(mail.html ?? "").includes("<script>"));
});
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `cd backend && npm run test:unit`
Expected: FAIL — `html` is undefined.

- [ ] **Step 3: Add the HTML body**

In `backend/src/services/mail/templates.ts`, give `otpEmail` an `html` body alongside its unchanged `text`: inline-styled only (no stylesheet, no external image), the six-digit code in a large monospace block as the visual focus, then the expiry line, the "you can ignore this" line, and the sign-off. Escape `purpose` and `code` before interpolation.

- [ ] **Step 4: Run the tests to verify they pass**

Run: `cd backend && npm run test:unit`
Expected: PASS.

- [ ] **Step 5: Typecheck**

Run: `cd backend && npm run typecheck`
Expected: no errors.

- [ ] **Step 6: Commit**

```bash
git add -- backend/src/services/mail/templates.ts backend/tests/otpEmail.test.ts
git commit -m "add an html body to the otp email" -- backend/src/services/mail/templates.ts backend/tests/otpEmail.test.ts
```

---

## Manual verification (after Task 4)

Not automated: it sends real mail and needs a real key.

1. Set `MAIL_PROVIDER=brevo`, `BREVO_API_KEY=<key>`, `MAIL_FROM=<verified sender>` in `backend/.env`.
2. Start the API: `cd backend && npm run serve`.
3. Request a registration code for an address you control through the registration endpoint.
4. Confirm the mail arrives, the code is readable on a phone, and the `notification_logs` row records `success` with a Brevo `messageId` in `provider_response`.
