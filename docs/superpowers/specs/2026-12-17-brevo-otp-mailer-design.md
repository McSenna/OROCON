# Brevo mailer for OTP verification — design

Date: 2026-12-17
Status: approved (small change)

## Intent and why

OTP verification emails do not currently reach anyone. `SMTP_HOST` is empty in
`backend/.env`, so every one-time code is written to the server log and recorded
as `rejected: smtp_not_configured`. Registration, administrator sign-in and
password reset all depend on that code arriving, so all three are effectively
broken outside a developer's console.

This change gives the existing mail service a real delivery provider — Brevo —
so residents and administrators receive their codes in production, without
standing up or operating a mail server.

## Goals

- OTP codes are delivered by Brevo in production.
- The existing three-way delivery outcome (`accepted` / `rejected` / `unknown`)
  is preserved exactly, so the notification ledger keeps behaving as designed.
- A development machine with no provider configured still cannot email a real
  resident.
- The credential reaches the deployed Neon Function, not just `.env`.

## Non-goals

- Brevo template IDs. OTP copy stays in the repository so it is reviewable in a
  diff.
- Brevo webhook ingestion of delivery/bounce events. Separate work.
- SMS. Still deliberately unimplemented.
- Any change to OTP generation, hashing, attempt limits or rate limits.

## Anti-goals

Things that would make this a failure even if mail flows:

- Reporting a message as delivered when delivery is genuinely unknown. A 5xx or
  a timeout from Brevo must never be recorded as `accepted`; the ledger exists
  so a retry is a deliberate decision rather than a blind re-send.
- Removing the nodemailer SMTP path, which remains a supported provider.
- Logging a plaintext OTP, an API key, or a full Brevo response body containing
  either.

## Constraints

- Deployment target is Neon Functions (serverless). Long-lived TCP connections
  and outbound SMTP ports are unreliable there.
- `backend/neon.ts` whitelists which environment variables reach the deployed
  function. An undeclared variable fails silently in production.
- `sendEmail`'s return contract is consumed by `notificationService.ts` in three
  places (immediate send, scheduled drain, operator retry).
- `MAIL_FROM` must be an address Brevo has verified as a sender or domain.

## Approaches

**A. Brevo SMTP relay** (`smtp-relay.brevo.com:587`). No new code — four env
vars and the existing nodemailer transport. Rejected: outbound port 587 from
serverless platforms is frequently blocked or slow, and a cold TCP+TLS
handshake per message adds latency to a time-critical code.

**B. Brevo transactional HTTP API** (`POST https://api.brevo.com/v3/smtp/email`).
One `fetch`, no TCP setup, works wherever outbound HTTPS works, and HTTP status
codes map cleanly onto the existing three-way outcome. **Chosen.**

**C. Neon Auth's own email provider.** Rejected: this backend authenticates
against its own `users` table and deliberately does not use Neon Auth
(documented in `neon.ts`); adopting it for mail alone would not fit.

## The how, as decided

- New `backend/src/services/mail/brevoTransport.ts` exporting a single
  `sendViaBrevo(message)`. POSTs to the Brevo transactional endpoint with an
  `api-key` header and an `AbortSignal` timeout.
- Outcome mapping:
  - **2xx → `accepted`**, carrying Brevo's `messageId` as the provider response.
  - **4xx → `rejected`**, carrying Brevo's error code. A bad address or a bad
    key is a definite refusal.
  - **5xx, timeout, network error → `unknown`**. The message may already be
    queued at Brevo; neither outcome may be claimed.
- `sendEmail` in `mailService.ts` becomes a small selector over
  `env.mail.provider`:
  - `brevo` → the new transport
  - `smtp` → today's nodemailer path, kept
  - unset → today's log-and-`rejected` development behaviour
- `env` gains a `mail` block: `MAIL_PROVIDER`, `BREVO_API_KEY`, `MAIL_FROM`,
  optional `MAIL_REPLY_TO`. The existing `smtp` block stays intact. Import fails
  fast if `MAIL_PROVIDER=brevo` with no key.
- `neon.ts` declares `MAIL_PROVIDER`, `BREVO_API_KEY` and `MAIL_FROM` so they
  reach the deployed function.
- `otpEmail()` gains an HTML body alongside its text: better deliverability, and
  the code set in a large monospace block is far easier to read on a phone.
- `.env.example` documents the new variables in the file's existing voice, and
  notes the Brevo verified-sender requirement.
- The three OTP call sites are untouched.

## Left to the builder

- Exact Brevo request payload shape (`sender`, `to`, `subject`, `textContent`,
  `htmlContent`) per current Brevo API docs.
- Timeout value, HTML styling details, and how the provider response string is
  truncated for the ledger column.
- Test seams: how the transport is exercised without calling Brevo.
