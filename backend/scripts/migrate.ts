// Applies migrations/NNN_*.sql in order over the direct (unpooled) connection.
// Usage: node --env-file=.env scripts/migrate.ts [--dry-run]
//
// Only files matching NNN_name.sql are considered. The MariaDB reference schema
// lives in migrations/reference/ and is never executed: it targets a different
// database engine, and running it against Neon would fail or corrupt the schema.
import { readdirSync, readFileSync } from "node:fs";
import { join } from "node:path";
import pg from "pg";

const MIGRATION_FILE = /^\d{3}_[a-z0-9_]+\.sql$/;
// Statements that only ever appear in the MariaDB reference. If one of these
// turns up in a numbered migration the run aborts rather than guessing.
const MARIADB_MARKERS = [
  /\bENGINE\s*=\s*InnoDB\b/i,
  /\bDEFAULT\s+CHARSET\s*=/i,
  /^\s*DELIMITER\b/im,
  /\bAUTO_INCREMENT\b/i,
  /\bON\s+DUPLICATE\s+KEY\s+UPDATE\b/i,
  /\bUSE\s+`?[a-z_]+`?\s*;/i,
  /\bSET\s+FOREIGN_KEY_CHECKS\b/i,
  /\bJSON_VALID\s*\(/i,
  /\bSIGNAL\s+SQLSTATE\b/i,
];

const dryRun = process.argv.includes("--dry-run");

const url = process.env.DATABASE_URL_UNPOOLED ?? process.env.DIRECT_DATABASE_URL;
if (!url) throw new Error("DATABASE_URL_UNPOOLED is not set (migrations need a direct connection)");

const dir = join(import.meta.dirname, "..", "migrations");
const files = readdirSync(dir).filter((f) => MIGRATION_FILE.test(f)).sort();
if (files.length === 0) throw new Error(`no NNN_*.sql migrations found in ${dir}`);

/** Drops comments so the marker scan reads executable SQL, not prose about it. */
function stripComments(sql: string): string {
  return sql.replace(/\/\*[\s\S]*?\*\//g, " ").replace(/--[^\n]*/g, " ");
}

for (const file of files) {
  const sql = stripComments(readFileSync(join(dir, file), "utf8"));
  const marker = MARIADB_MARKERS.find((re) => re.test(sql));
  if (marker) {
    throw new Error(
      `${file} contains MariaDB-only syntax (${marker}). Migrations must be PostgreSQL. Aborting without applying anything.`,
    );
  }
}

const client = new pg.Client({
  connectionString: url.replace("sslmode=require", "sslmode=verify-full"),
  statement_timeout: 120_000,
});
await client.connect();

let applied = 0;
try {
  await client.query(`CREATE TABLE IF NOT EXISTS schema_migrations (
    name text PRIMARY KEY, applied_at timestamptz NOT NULL DEFAULT now())`);

  // Session-level advisory lock: two concurrent deploys cannot both migrate.
  const lock = await client.query<{ locked: boolean }>("SELECT pg_try_advisory_lock(8070421) AS locked");
  if (!lock.rows[0].locked) throw new Error("another migration run holds the lock; try again shortly");

  const done = new Set(
    (await client.query<{ name: string }>("SELECT name FROM schema_migrations")).rows.map((r) => r.name),
  );

  for (const file of files) {
    if (done.has(file)) {
      console.log(`skip     ${file}`);
      continue;
    }
    if (dryRun) {
      console.log(`would apply ${file}`);
      continue;
    }
    await client.query("BEGIN");
    try {
      await client.query(readFileSync(join(dir, file), "utf8"));
      await client.query("INSERT INTO schema_migrations (name) VALUES ($1)", [file]);
      await client.query("COMMIT");
      console.log(`applied  ${file}`);
      applied += 1;
    } catch (err) {
      await client.query("ROLLBACK");
      console.error(`FAILED   ${file}`);
      throw err;
    }
  }
  console.log(dryRun ? "dry run complete" : `done: ${applied} migration(s) applied`);
} finally {
  await client.query("SELECT pg_advisory_unlock(8070421)").catch(() => {});
  await client.end();
}
