import { test } from "node:test";
import assert from "node:assert/strict";
import { parseSender, sendViaBrevo, type BrevoConfig } from "../src/services/mail/brevoTransport.ts";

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

// -- parseSender --------------------------------------------------------------

test("a 'Name <addr>' sender splits into name and address", () => {
  assert.deepEqual(parseSender("OroConnect <no-reply@oroconnect.ph>"), {
    name: "OroConnect",
    email: "no-reply@oroconnect.ph",
  });
});

test("a bare address yields an empty name", () => {
  assert.deepEqual(parseSender("no-reply@oroconnect.ph"), {
    name: "",
    email: "no-reply@oroconnect.ph",
  });
});

test("surrounding whitespace and quotes are stripped from the name", () => {
  assert.deepEqual(parseSender('  "Barangay 34 Oro Site"  <no-reply@oroconnect.ph>  '), {
    name: "Barangay 34 Oro Site",
    email: "no-reply@oroconnect.ph",
  });
});

// -- Observability and secret hygiene -----------------------------------------

/** Captures console.error for the duration of one call. */
async function capturingErrors<T>(fn: () => Promise<T>): Promise<{ result: T; logs: string[] }> {
  const logs: string[] = [];
  const original = console.error;
  console.error = (...args: unknown[]) => { logs.push(args.map(String).join(" ")); };
  try {
    return { result: await fn(), logs };
  } finally {
    console.error = original;
  }
}

test("a rejection is logged, so a silent refusal leaves evidence", async () => {
  const { result, logs } = await capturingErrors(() =>
    sendViaBrevo(message, config, stub(400, { code: "invalid_parameter", message: "unverified sender" }) as typeof fetch),
  );
  assert.equal(result.state, "rejected");
  assert.equal(logs.length, 1, "exactly one line");
  assert.match(logs[0] ?? "", /400/);
});

test("a 5xx unknown is logged too", async () => {
  const { result, logs } = await capturingErrors(() =>
    sendViaBrevo(message, config, stub(503, { code: "unavailable" }) as typeof fetch),
  );
  assert.equal(result.state, "unknown");
  assert.equal(logs.length, 1);
});

test("an accepted send logs nothing", async () => {
  const { logs } = await capturingErrors(() =>
    sendViaBrevo(message, config, stub(201, { messageId: "<m>" }) as typeof fetch),
  );
  assert.deepEqual(logs, []);
});

test("a key echoed back by the provider is redacted, not stored", async () => {
  const { result, logs } = await capturingErrors(() =>
    sendViaBrevo(message, config, stub(401, {
      code: "unauthorized",
      message: "Key not found: xkeysib-SECRET-VALUE",
    }) as typeof fetch),
  );
  assert.equal(result.state, "rejected");
  assert.ok(!result.providerResponse.includes("xkeysib-SECRET-VALUE"), "not in the ledger value");
  assert.ok(!logs.join(" ").includes("xkeysib-SECRET-VALUE"), "not in the log line");
});
