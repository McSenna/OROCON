import { test } from "node:test";
import assert from "node:assert/strict";
import { smtpOutcome } from "../src/services/mail/smtpOutcome.ts";

test("a named accepted recipient is accepted", () => {
  const out = smtpOutcome({ accepted: ["r@example.com"], rejected: [], response: "250 OK" });
  assert.equal(out.state, "accepted");
  assert.equal(out.providerResponse, "250 OK");
});

test("an empty accepted list is rejected", () => {
  const out = smtpOutcome({ accepted: [], rejected: ["r@example.com"], response: "250 OK" });
  assert.equal(out.state, "rejected");
  assert.match(out.providerResponse, /r@example\.com/);
});

test("a missing accepted field is never reported as accepted", () => {
  // A transport that omits the field must not be read as a successful delivery:
  // `undefined === 0` is false, which is how a false `accepted` creeps in.
  const out = smtpOutcome({ response: "250 OK" });
  assert.notEqual(out.state, "accepted");
});
