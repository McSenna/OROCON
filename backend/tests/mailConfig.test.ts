import { test } from "node:test";
import assert from "node:assert/strict";
import { resolveMailProvider, resolveMailTimeoutMs } from "../src/config/mailProvider.ts";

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

test("a brevo key alone selects brevo, symmetrically with SMTP_HOST", () => {
  assert.equal(resolveMailProvider("", true, false), "brevo");
});

test("with both configured and no explicit choice, brevo wins", () => {
  assert.equal(resolveMailProvider("", true, true), "brevo");
});

// -- Timeout ------------------------------------------------------------------
// A bad timeout is the worst failure shape available: AbortSignal.timeout(0)
// or a RangeError turns every single send into `unknown`, which tells an
// operator the message may already be queued when nothing was ever sent.

test("an unset timeout uses the fallback", () => {
  assert.equal(resolveMailTimeoutMs("", 10_000), 10_000);
});

test("a positive integer is accepted", () => {
  assert.equal(resolveMailTimeoutMs("5000", 10_000), 5000);
});

test("a zero timeout throws rather than aborting every send", () => {
  assert.throws(() => resolveMailTimeoutMs("0", 10_000), /MAIL_TIMEOUT_MS/);
});

test("a negative timeout throws", () => {
  assert.throws(() => resolveMailTimeoutMs("-1", 10_000), /MAIL_TIMEOUT_MS/);
});

test("a non-numeric timeout throws", () => {
  assert.throws(() => resolveMailTimeoutMs("abc", 10_000), /MAIL_TIMEOUT_MS/);
});

test("exponent notation throws instead of silently parsing to 1", () => {
  assert.throws(() => resolveMailTimeoutMs("1e9", 10_000), /MAIL_TIMEOUT_MS/);
});
