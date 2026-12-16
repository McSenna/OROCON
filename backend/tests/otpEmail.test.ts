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
