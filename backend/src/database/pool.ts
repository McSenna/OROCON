/**
 * Neon PostgreSQL connectivity.
 *
 * One module-scope pool per isolate — never a pool per request. TLS is pinned
 * to verify-full: Neon's certificate chain is publicly trusted, so there is no
 * reason to weaken verification to fix a connection error.
 */
import { attachDatabasePool } from "@neon/functions";
import pg from "pg";
import { env } from "../config/env.ts";

/** Neon's connection strings ship with sslmode=require; verify the chain too. */
function hardenTls(url: string): string {
  return url.replace("sslmode=require", "sslmode=verify-full");
}

export const pool = new pg.Pool({
  connectionString: hardenTls(env.databaseUrl),
  max: env.poolMax,
  statement_timeout: env.statementTimeoutMs,
  connectionTimeoutMillis: 10_000,
  idleTimeoutMillis: 30_000,
});

// Lets the Functions runtime drain in-flight queries before an isolate stops.
attachDatabasePool(pool);

pool.on("error", (err) => {
  // An idle client failing is not fatal: the pool replaces it. Log and carry on
  // rather than letting an unhandled 'error' event take the process down.
  console.error("[database] idle client error", err.message);
});

/** Postgres database name, needed by Realtime. */
export const databaseName = new URL(env.databaseUrl).pathname.slice(1) || "neondb";

/** Anything that can run a query: the pool, or a client inside a transaction. */
export type Queryable = Pick<pg.PoolClient, "query">;

/** Liveness probe used by GET /health. */
export async function checkDatabaseHealth(): Promise<{ ok: true; now: string; version: string }> {
  const { rows } = await pool.query<{ now: string; version: string }>(
    "SELECT now()::text AS now, current_setting('server_version') AS version",
  );
  return { ok: true, now: rows[0].now, version: rows[0].version };
}

let shuttingDown = false;

/** Closes the pool once, so repeated signals do not throw. */
export async function closeDatabase(): Promise<void> {
  if (shuttingDown) return;
  shuttingDown = true;
  await pool.end();
}
