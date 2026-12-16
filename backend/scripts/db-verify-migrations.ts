// Validates every migration against the real PostgreSQL server without
// touching the live schema: the whole set is applied inside a throwaway schema
// in a single transaction, inspected, then rolled back. Nothing persists.
//
// Usage: node --env-file=.env scripts/db-verify-migrations.ts
import { readdirSync, readFileSync } from "node:fs";
import { join } from "node:path";
import pg from "pg";

const MIGRATION_FILE = /^\d{3}_[a-z0-9_]+\.sql$/;

const url = process.env.DATABASE_URL_UNPOOLED ?? process.env.DIRECT_DATABASE_URL;
if (!url) throw new Error("DATABASE_URL_UNPOOLED is not set");

const dir = join(import.meta.dirname, "..", "migrations");
const files = readdirSync(dir).filter((f) => MIGRATION_FILE.test(f)).sort();

const schema = `migration_check_${Math.random().toString(36).slice(2, 10)}`;
const client = new pg.Client({
  connectionString: url.replace("sslmode=require", "sslmode=verify-full"),
  statement_timeout: 180_000,
});
await client.connect();

let failed = false;
try {
  await client.query("BEGIN");
  await client.query(`CREATE SCHEMA ${schema}`);
  // Unqualified CREATE lands in the throwaway schema; pg_catalog stays reachable
  // for sha256/encode/md5/convert_to.
  await client.query(`SET LOCAL search_path TO ${schema}, pg_catalog`);

  for (const file of files) {
    try {
      await client.query(readFileSync(join(dir, file), "utf8"));
      console.log(`ok       ${file}`);
    } catch (err) {
      failed = true;
      console.error(`FAILED   ${file}\n         ${(err as Error).message}`);
      break;
    }
  }

  if (!failed) {
    const tables = await client.query<{ n: string }>(
      `SELECT count(*)::text AS n FROM information_schema.tables
        WHERE table_schema = $1 AND table_type = 'BASE TABLE'`,
      [schema],
    );
    const triggers = await client.query<{ n: string }>(
      `SELECT count(*)::text AS n FROM pg_trigger tg
         JOIN pg_class cl ON cl.oid = tg.tgrelid
         JOIN pg_namespace ns ON ns.oid = cl.relnamespace
        WHERE NOT tg.tgisinternal AND ns.nspname = $1`,
      [schema],
    );
    const fks = await client.query<{ n: string }>(
      `SELECT count(*)::text AS n FROM pg_constraint c
         JOIN pg_namespace ns ON ns.oid = c.connamespace
        WHERE c.contype = 'f' AND ns.nspname = $1`,
      [schema],
    );
    const checks = await client.query<{ n: string }>(
      `SELECT count(*)::text AS n FROM pg_constraint c
         JOIN pg_namespace ns ON ns.oid = c.connamespace
        WHERE c.contype = 'c' AND ns.nspname = $1`,
      [schema],
    );
    const docTypes = await client.query<{ name: string }>(
      `SELECT name FROM document_types ORDER BY name`,
    );
    const officials = await client.query<{ n: string }>(
      `SELECT count(*)::text AS n FROM barangay_officials`,
    );

    console.log(
      `\nstructure: ${tables.rows[0].n} tables, ${triggers.rows[0].n} triggers, ` +
        `${fks.rows[0].n} foreign keys, ${checks.rows[0].n} check constraints`,
    );
    console.log(`seeded document types: ${docTypes.rows.map((r) => r.name).join(" | ")}`);
    console.log(`seeded officials: ${officials.rows[0].n}`);
  }
} finally {
  await client.query("ROLLBACK").catch(() => {});
  await client.end();
}

if (failed) process.exit(1);
console.log("\nAll migrations validated. Nothing was written: the check schema was rolled back.");
