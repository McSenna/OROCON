// Drives the assembled HTTP application in-process, through Hono's own
// `app.request()`, so routing, middleware, the error envelope and the database
// wiring are all exercised for real without binding a port.
//
// Usage: node --env-file=.env scripts/http-smoke.ts
//
// Read-only: every request below is either a GET or a mutation that is expected
// to be rejected before it reaches a write. Nothing is inserted, updated or
// deleted, so this is safe to run against any branch.
import { app } from "../src/app.ts";
import { closeDatabase, pool } from "../src/database/pool.ts";

const ORIGIN = "http://localhost:5173";
const HEX64 = /^[a-f0-9]{64}$/;

let passed = 0;
let failed = 0;
let skipped = 0;

function check(name: string, condition: boolean, detail = ""): void {
  if (condition) {
    passed += 1;
    console.log(`  ok       ${name}${detail ? ` — ${detail}` : ""}`);
  } else {
    failed += 1;
    console.error(`  FAILED   ${name}${detail ? ` — ${detail}` : ""}`);
  }
}

function skip(name: string, reason: string): void {
  skipped += 1;
  console.log(`  skipped  ${name} — ${reason}`);
}

/** A minimal cookie jar: name=value pairs, as a browser would send them back. */
const jar = new Map<string, string>();

function storeCookies(res: Response): void {
  for (const raw of res.headers.getSetCookie()) {
    const [pair] = raw.split(";");
    const index = pair.indexOf("=");
    if (index < 1) continue;
    jar.set(pair.slice(0, index).trim(), pair.slice(index + 1).trim());
  }
}

function cookieHeader(override?: Record<string, string>): string {
  const merged = new Map(jar);
  for (const [k, v] of Object.entries(override ?? {})) merged.set(k, v);
  return [...merged].map(([k, v]) => `${k}=${v}`).join("; ");
}

type CallOptions = {
  method?: string;
  body?: unknown;
  headers?: Record<string, string>;
  cookies?: Record<string, string>;
  /** Omit the jar entirely, to act as a browser with no cookies at all. */
  noCookies?: boolean;
  keepCookies?: boolean;
};

type Called = { status: number; body: any; res: Response };

async function call(path: string, options: CallOptions = {}): Promise<Called> {
  const headers: Record<string, string> = { Origin: ORIGIN, ...options.headers };
  if (options.body !== undefined) headers["Content-Type"] = "application/json";
  if (!options.noCookies) {
    const cookie = cookieHeader(options.cookies);
    if (cookie) headers["Cookie"] = cookie;
  }

  const res = await app.request(path, {
    method: options.method ?? "GET",
    headers,
    body: options.body === undefined ? undefined : JSON.stringify(options.body),
  });

  if (options.keepCookies !== false) storeCookies(res);

  const text = await res.text();
  let body: unknown = text;
  try {
    body = JSON.parse(text);
  } catch {
    // Non-JSON (a PDF or an image) is reported by length only.
    body = { _nonJson: text.length };
  }
  return { status: res.status, body, res };
}

/** True when the core migrations have been applied to the connected branch. */
async function coreSchemaPresent(): Promise<boolean> {
  const { rows } = await pool.query<{ present: boolean }>(
    "SELECT to_regclass('public.users') IS NOT NULL AS present",
  );
  return rows[0].present;
}

console.log(`http-smoke: ${new Date().toISOString()}`);

// -- Health and database connectivity ----------------------------------------
console.log("\nhealth");
{
  const { status, body, res } = await call("/health");
  check("GET /health returns 200", status === 200, `status=${status}`);
  check("database reachable", body?.ok === true, `postgres=${body?.postgres?.version ?? "?"}`);
  check("Cache-Control is no-store", res.headers.get("Cache-Control") === "no-store");
  check("X-Content-Type-Options is nosniff", res.headers.get("X-Content-Type-Options") === "nosniff");
  check(
    "Content-Security-Policy forbids everything",
    (res.headers.get("Content-Security-Policy") ?? "").includes("default-src 'none'"),
  );
}

// -- CORS ---------------------------------------------------------------------
console.log("\ncors");
{
  const allowed = await call("/health", { headers: { Origin: ORIGIN } });
  check(
    "allowed origin is echoed",
    allowed.res.headers.get("Access-Control-Allow-Origin") === ORIGIN,
    `header=${allowed.res.headers.get("Access-Control-Allow-Origin")}`,
  );
  check(
    "credentials are allowed",
    allowed.res.headers.get("Access-Control-Allow-Credentials") === "true",
  );

  const foreign = await call("/health", {
    headers: { Origin: "https://not-the-barangay.example" },
    keepCookies: false,
  });
  check(
    "unlisted origin is not echoed",
    foreign.res.headers.get("Access-Control-Allow-Origin") === null,
    `header=${foreign.res.headers.get("Access-Control-Allow-Origin")}`,
  );
}

// -- CSRF bootstrap -----------------------------------------------------------
console.log("\ncsrf");
let csrfToken = "";
{
  // Asked with no cookies at all, so the seed is minted on this response and
  // its attributes can be inspected.
  const { status, body, res } = await call("/csrf-token", { noCookies: true });
  csrfToken = body?.data?.csrf_token ?? "";
  check("GET /csrf-token returns 200", status === 200, `status=${status}`);
  check("token is 64 hex characters", HEX64.test(csrfToken));
  const setCookies = res.headers.getSetCookie().join(" | ");
  check("seed cookie is httpOnly", /HttpOnly/i.test(setCookies), setCookies.split(";")[0]);
  check("seed cookie is not readable as the token", !setCookies.includes(csrfToken));
}

{
  const { status, body } = await call("/login", { method: "POST", body: {} });
  check(
    "mutation without X-CSRF-Token is rejected",
    status === 403 && body?.data?.code === "CSRF_INVALID",
    `status=${status} code=${body?.data?.code}`,
  );
}

{
  // A valid-looking token presented with somebody else's seed must not pass.
  const foreignSeed = "0".repeat(64);
  const { status, body } = await call("/login", {
    method: "POST",
    body: {},
    headers: { "X-CSRF-Token": csrfToken },
    cookies: { [process.env.CSRF_COOKIE_NAME?.trim() || "oroconnect_csrf"]: foreignSeed },
    keepCookies: false,
  });
  check(
    "token bound to another seed is rejected",
    status === 403 && body?.data?.code === "CSRF_INVALID",
    `status=${status} code=${body?.data?.code}`,
  );
}

// -- Validation and the error envelope -----------------------------------------
console.log("\nvalidation");
{
  const { status, body } = await call("/login", {
    method: "POST",
    body: {},
    headers: { "X-CSRF-Token": csrfToken },
  });
  check("valid CSRF reaches the handler", status === 422, `status=${status}`);
  check("code is VALIDATION_ERROR", body?.data?.code === "VALIDATION_ERROR", `code=${body?.data?.code}`);
  check(
    "field errors are nested under data.errors",
    typeof body?.data?.errors?.email === "string" && typeof body?.data?.errors?.password === "string",
    JSON.stringify(body?.data?.errors ?? null),
  );
  check("no stack trace in the body", !JSON.stringify(body).includes("    at "));
  // The envelope is exactly { success, message, data }. Both clients read the
  // error code as response.data.data.code, so a top-level `code` would be
  // invisible to them and a CSRF failure would log the user out instead of
  // retrying the security bootstrap.
  check(
    "the envelope has no keys beyond success, message and data",
    Object.keys(body ?? {}).sort().join(",") === "data,message,success",
    Object.keys(body ?? {}).join(","),
  );
}

{
  const { status, body } = await call("/login", {
    method: "POST",
    headers: { "X-CSRF-Token": csrfToken, "Content-Type": "application/json" },
  });
  check(
    "a missing body is a 400, not a 500",
    status === 400 && body?.data?.code === "VALIDATION_ERROR",
    `status=${status} code=${body?.data?.code}`,
  );
}

// -- Authorization guards -------------------------------------------------------
console.log("\nguards");
for (const path of ["/me", "/profile", "/notifications/my", "/verification/status"]) {
  const { status, body } = await call(path);
  check(
    `GET ${path} requires a session`,
    status === 401 && body?.data?.code === "UNAUTHENTICATED",
    `status=${status} code=${body?.data?.code}`,
  );
}

for (const path of ["/residents", "/admin/dashboard", "/face/queue"]) {
  const { status, body } = await call(path);
  check(
    `GET ${path} is not open to a guest`,
    status === 401 || status === 403,
    `status=${status} code=${body?.data?.code}`,
  );
}

{
  const forged = `${process.env.SESSION_COOKIE_NAME?.trim() || "oroconnect_session"}=1.9999999999.deadbeef`;
  const { status, body } = await call("/me", {
    noCookies: true,
    headers: { Cookie: forged },
    keepCookies: false,
  });
  check(
    "a forged session cookie is refused",
    status === 401,
    `status=${status} code=${body?.data?.code}`,
  );
}

// -- Routing --------------------------------------------------------------------
console.log("\nrouting");
{
  const { status, body } = await call("/this-endpoint-does-not-exist");
  check(
    "unknown path returns the standard 404 envelope",
    status === 404 && body?.success === false && body?.data?.code === "NOT_FOUND",
    `status=${status} code=${body?.data?.code}`,
  );
}

{
  const { status } = await call("/health", { method: "DELETE", headers: { "X-CSRF-Token": csrfToken } });
  check("wrong method on a known path is a 404", status === 404, `status=${status}`);
}

// -- Routes that read the database -------------------------------------------------
console.log("\ndatabase-backed routes");
if (!(await coreSchemaPresent())) {
  const reason = "core migrations (002+) are not applied to this branch";
  for (const name of [
    "GET /documents/types",
    "GET /announcements",
    "GET /registration/status",
    "POST /login with an unregistered address",
  ]) {
    skip(name, reason);
  }
} else {
  {
    const { status, body } = await call("/documents/types");
    const types = body?.data?.document_types;
    check(
      "GET /documents/types returns the three supported services",
      status === 200 && Array.isArray(types) && types.length === 3,
      `status=${status} count=${Array.isArray(types) ? types.length : "n/a"}`,
    );
    // The admin walk-in modal filters on Number(type.is_active) === 1, and all
    // three clients render purpose_options and submit a code from that list.
    check(
      "each entry carries is_active and its purpose options",
      Array.isArray(types) &&
        types.every(
          (t: any) =>
            Number(t.is_active) === 1 &&
            Array.isArray(t.purpose_options) &&
            t.purpose_options.length > 0 &&
            t.purpose_options.some((o: any) => o.custom === true),
        ),
      Array.isArray(types) ? types.map((t: any) => `${t.name}:${t.purpose_options?.length}`).join(" ") : "",
    );
    check(
      "the provisional-purposes notice is present",
      body?.data?.purpose_options_provisional === true,
    );
  }
  {
    const { status } = await call("/announcements");
    check("GET /announcements answers a guest", status === 200, `status=${status}`);
  }
  {
    const { status, body } = await call("/registration/status");
    check(
      "GET /registration/status answers a guest harmlessly",
      status === 200 && body?.success === true,
      `status=${status}`,
    );
  }
  {
    const { status, body } = await call("/login", {
      method: "POST",
      body: { email: "nobody.smoke.test@example.invalid", password: "not-the-password" },
      headers: { "X-CSRF-Token": csrfToken },
      keepCookies: false,
    });
    check(
      "unknown account fails without revealing that it is unknown",
      status === 401 && !/not found|no account|unregistered/i.test(String(body?.message ?? "")),
      `status=${status} message=${body?.message}`,
    );
  }
}

// -- Literal search matching -----------------------------------------------------
// The administrative queue searches with ILIKE, so a resident searching for
// "50%" must not match every row. The escaping is checked against the real
// server, because it is the server that interprets ESCAPE.
console.log(String.fromCharCode(10) + "search escaping");
{
  const pattern = (value: string) =>
    `%${value.trim().split("=").join("==").split("%").join("=%").split("_").join("=_")}%`;
  const cases: [string, string, boolean][] = [
    ["Discount 50% off", "50%", true],
    ["Discount 50 off", "50%", false],
    ["purok_3", "_3", true],
    ["purokX3", "_3", false],
    ["a=b", "=", true],
    ["plain text", "%", false],
  ];
  for (const [haystack, search, expected] of cases) {
    const { rows } = await pool.query<{ hit: boolean }>(
      "SELECT $1 ILIKE $2 ESCAPE '=' AS hit",
      [haystack, pattern(search)],
    );
    check(
      `searching ${JSON.stringify(search)} in ${JSON.stringify(haystack)}`,
      rows[0].hit === expected,
      `matched=${rows[0].hit} expected=${expected}`,
    );
  }
}

await closeDatabase();

console.log(`\n${passed} passed, ${failed} failed, ${skipped} skipped`);
if (failed > 0) process.exitCode = 1;
