// Seeds the official fee schedule.
//
// Migration 008 inserts it, but only once an administrator exists: every fee
// version records the administrator who set it. On a database migrated before
// the first administrator was created, 008 inserted nothing and still
// succeeded, so this script re-applies exactly that statement afterwards.
//
// Idempotent: a document type that already has a fee version is left alone, and
// an existing fee version is never rewritten (the table is immutable by
// trigger — a published fee is superseded, not edited).
//
// Usage: node --env-file=.env scripts/seed-fees.ts
import { readFileSync } from "node:fs";
import { join } from "node:path";
import pg from "pg";

const url = process.env.DATABASE_URL_UNPOOLED ?? process.env.DATABASE_URL;
if (!url) throw new Error("DATABASE_URL is not set");

const sql = readFileSync(join(import.meta.dirname, "..", "migrations", "008_official_fee_schedule.sql"), "utf8");

const client = new pg.Client({
  connectionString: url.replace("sslmode=require", "sslmode=verify-full"),
  statement_timeout: 60_000,
});
await client.connect();

try {
  const { rows: admins } = await client.query<{ n: string }>(
    "SELECT count(*)::text AS n FROM users WHERE role = 'admin'",
  );
  if (admins[0].n === "0") {
    throw new Error(
      "No administrator exists yet, so there is nobody to record as having set the fees. " +
        "Run `npm run db:create-admin` first. Nothing was inserted.",
    );
  }

  const before = await client.query<{ n: string }>(
    "SELECT count(*)::text AS n FROM document_fee_versions",
  );
  await client.query(sql);
  const after = await client.query<{ document_type: string; amount_centavos: number; policy_ref: string }>(
    `SELECT document_type, amount_centavos, policy_ref
       FROM document_fee_versions ORDER BY document_type`,
  );

  console.log(`fee versions: ${before.rows[0].n} before, ${after.rowCount} after`);
  for (const row of after.rows) {
    const peso = (row.amount_centavos / 100).toFixed(2);
    console.log(`  ${row.document_type.padEnd(30)} PHP ${peso.padStart(8)}  ${row.policy_ref}`);
  }
} finally {
  await client.end();
}
