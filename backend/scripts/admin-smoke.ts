// Checks the administrative routes against the shapes the dashboard reads.
//
// The dashboard does not read a flat list: each screen reads a named key, and
// some read a `pagination` object with its own field names. Those names came
// from the legacy controllers and are part of the contract, so this script
// asserts them against the running application rather than against a fixture.
//
// Administrator sign-in sends a one-time code by email, which a script cannot
// read, so the session here is minted directly from APP_SECRET. That is a
// development shortcut available only to someone who already holds the signing
// secret and the database credentials — it is not an API route, and nothing in
// src/ can do it.
//
// Read-only: every request is a GET.
//
// Usage:
//   node --env-file=.env scripts/admin-smoke.ts [--actor <admin user id>]
import { app } from "../src/app.ts";
import { closeDatabase, pool } from "../src/database/pool.ts";
import { env } from "../src/config/env.ts";
import { issueSessionToken } from "../src/services/sessionService.ts";

if (env.isProduction) {
  throw new Error("admin-smoke.ts mints a session and must never be run against production.");
}

function arg(name: string): string | undefined {
  const index = process.argv.indexOf(`--${name}`);
  return index === -1 ? undefined : process.argv[index + 1];
}

let passed = 0;
let failed = 0;

function check(name: string, condition: boolean, detail = ""): void {
  if (condition) {
    passed += 1;
    console.log(`  ok       ${name}${detail ? ` — ${detail}` : ""}`);
  } else {
    failed += 1;
    console.error(`  FAILED   ${name}${detail ? ` — ${detail}` : ""}`);
  }
}

/** The administrator this run acts as: the one named, or the earliest created. */
async function resolveAdmin(): Promise<{ id: number; auth_version: string; email: string }> {
  const requested = arg("actor");
  const { rows } = requested
    ? await pool.query<{ id: number; auth_version: string; email: string }>(
        "SELECT id, auth_version::text, email FROM users WHERE id = $1 AND role = 'admin'",
        [Number(requested)],
      )
    : await pool.query<{ id: number; auth_version: string; email: string }>(
        "SELECT id, auth_version::text, email FROM users WHERE role = 'admin' ORDER BY id LIMIT 1",
      );

  if (rows.length === 0) {
    throw new Error(
      "No administrator account exists. Create one with `npm run db:create-admin`, then run this again.",
    );
  }
  return rows[0];
}

const admin = await resolveAdmin();
const token = issueSessionToken(admin.id, Number(admin.auth_version), 300);
const cookie = `${env.sessionCookieName}=${token}`;

async function get(path: string): Promise<{ status: number; data: any; message: string }> {
  const res = await app.request(path, {
    method: "GET",
    headers: { Origin: env.allowedOrigins[0], Cookie: cookie },
  });
  const text = await res.text();
  try {
    const body = JSON.parse(text);
    return { status: res.status, data: body?.data, message: body?.message ?? "" };
  } catch {
    return { status: res.status, data: { _nonJson: text.length }, message: "" };
  }
}

console.log(`admin-smoke: acting as administrator id=${admin.id}`);
console.log("(session minted locally; administrator sign-in itself requires an emailed code)\n");

// -- Shapes the dashboard reads ------------------------------------------------
// Each entry names the screen that depends on the key, so a future change to the
// payload has to answer for the screen it would break.
const shapes: { path: string; key: string; screen: string; list: boolean }[] = [
  { path: "/admin/documents/queue?status=queue&page=1&per_page=8&q=", key: "requests", screen: "DocumentQueue.jsx", list: true },
  { path: "/residents", key: "residents", screen: "WalkInDocumentModal.jsx", list: true },
  { path: "/notifications?page=1&page_size=15", key: "notifications", screen: "NotificationAnalytics.jsx", list: true },
  { path: "/notifications/recent", key: "notifications", screen: "NotificationAnalytics.jsx", list: true },
  { path: "/notifications/scheduled", key: "notifications", screen: "ScheduledNotifications.jsx", list: true },
  { path: "/notifications/analytics", key: "analytics", screen: "NotificationAnalytics.jsx", list: false },
  { path: "/admin/activity-logs?page=1&page_size=15", key: "items", screen: "ActivityLogs.jsx", list: true },
  { path: "/admin/activity-logs/summary", key: "summary", screen: "ActivityLogs.jsx", list: false },
  { path: "/ocr/recent", key: "scans", screen: "OcrAnalytics.jsx", list: true },
  { path: "/face/queue", key: "items", screen: "VerificationQueue.jsx", list: true },
  { path: "/face/recent", key: "verifications", screen: "VerificationAnalytics.jsx", list: true },
  { path: "/admin/officials", key: "officials", screen: "Officials admin", list: true },
  { path: "/admin/announcements", key: "announcements", screen: "Announcements admin", list: true },
  { path: "/admin/document-types", key: "document_types", screen: "DocumentTypes.jsx", list: true },
  { path: "/admin/dashboard", key: "", screen: "Dashboard", list: false },
];

console.log("payload keys");
for (const shape of shapes) {
  const { status, data, message } = await get(shape.path);
  if (status !== 200) {
    check(`GET ${shape.path}`, false, `status=${status} ${message}`);
    continue;
  }
  if (shape.key === "") {
    check(`GET ${shape.path}`, true, "200");
    continue;
  }
  const value = data?.[shape.key];
  check(
    `${shape.path} -> data.${shape.key}`,
    shape.list ? Array.isArray(value) : value !== undefined && value !== null,
    `${shape.screen}; ${shape.list ? `${Array.isArray(value) ? value.length : "not an array"} row(s)` : typeof value}`,
  );
}

// -- Pagination, where a screen reads its field names ----------------------------
console.log("\npagination");
{
  const { data } = await get("/admin/documents/queue?status=queue&page=1&per_page=8&q=");
  const p = data?.pagination;
  check(
    "document queue pagination is { page, per_page, total, total_pages }",
    p !== undefined &&
      ["page", "per_page", "total", "total_pages"].every((k) => k in p),
    JSON.stringify(p ?? null),
  );
  check(
    "document queue counts cover every tab",
    data?.counts !== undefined &&
      ["all", "queue", "pending", "approved", "rejected", "in_progress", "ready_for_pickup", "released"].every(
        (k) => typeof data.counts[k] === "number",
      ),
    JSON.stringify(data?.counts ?? null),
  );
}
for (const path of ["/notifications?page=1&page_size=15", "/admin/activity-logs?page=1&page_size=15"]) {
  const { data } = await get(path);
  const p = data?.pagination;
  check(
    `${path.split("?")[0]} pagination is { page, limit, total, pages }`,
    p !== undefined && ["page", "limit", "total", "pages"].every((k) => k in p),
    JSON.stringify(p ?? null),
  );
}

// -- The queue's search must be literal ---------------------------------------------
console.log("\nsearch");
{
  // '%' is a LIKE wildcard; escaped correctly it matches only a literal percent
  // sign, so a search for it cannot return the whole table.
  const all = await get("/admin/documents/queue?status=all&page=1&per_page=8&q=");
  const wildcard = await get("/admin/documents/queue?status=all&page=1&per_page=8&q=%25");
  check(
    "a '%' in the search is treated literally, not as a wildcard",
    wildcard.data?.pagination?.total <= all.data?.pagination?.total &&
      !(all.data?.pagination?.total > 0 && wildcard.data?.pagination?.total === all.data?.pagination?.total),
    `all=${all.data?.pagination?.total} wildcard=${wildcard.data?.pagination?.total}`,
  );
}

await closeDatabase();

console.log(`\n${passed} passed, ${failed} failed`);
if (failed > 0) process.exitCode = 1;
