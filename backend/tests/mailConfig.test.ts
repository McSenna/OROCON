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
