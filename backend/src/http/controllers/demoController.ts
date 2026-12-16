/**
 * Demonstration identities.
 *
 * Read-only on purpose. Creating synthetic residents is a development
 * operation, and exposing it through the production API would let anyone with
 * an administrator session write fabricated people into the barangay's
 * records. Generation therefore lives in a script run by an operator, not in
 * an endpoint.
 *
 * Every response says plainly that the activity is simulated: these batches
 * exist so a demonstration can show a populated system without involving a
 * real resident, and nothing here is an official record of anything.
 */
import type { Context } from "hono";
import { pool } from "../../database/pool.ts";
import type { AppEnv } from "../../middleware/auth.ts";
import { parseQuery, z } from "../../middleware/validate.ts";
import { ok } from "../respond.ts";

const querySchema = z.object({
  batch_id: z
    .string()
    .trim()
    .regex(/^[a-f0-9]{32}$/, "Enter a valid batch id.")
    .optional(),
  limit: z.coerce.number().int().min(1).max(200).optional(),
});

/**
 * Lists demonstration batches and what each simulated.
 *
 * Counts come from the demo tables only. They are never mixed into the
 * operational dashboards, which exclude these identities explicitly.
 */
export async function listDemoBatches(c: Context<AppEnv>) {
  const query = parseQuery(c, querySchema);
  const limit = query.limit ?? 50;

  const { rows } = await pool.query<{
    batch_id: string;
    status: string;
    relationship_mode: string;
    masterlist_count: number;
    created_at: Date;
    rolled_back_at: Date | null;
    account_count: string;
    event_count: string;
  }>(
    `SELECT b.batch_id, b.status, b.relationship_mode, b.masterlist_count,
            b.created_at, b.rolled_back_at,
            (SELECT count(*)::text FROM synthetic_demo_accounts a WHERE a.batch_id = b.batch_id)
              AS account_count,
            (SELECT count(*)::text FROM synthetic_demo_events e WHERE e.batch_id = b.batch_id)
              AS event_count
       FROM synthetic_demo_batches b
      WHERE ($1::text IS NULL OR b.batch_id = $1)
      ORDER BY b.created_at DESC
      LIMIT $2`,
    [query.batch_id ?? null, limit],
  );

  const isolated = await pool.query<{
    batch_id: string;
    status: string;
    anchor_date: string;
    generator_version: string;
    created_at: Date;
    resident_count: string;
    account_count: string;
  }>(
    `SELECT b.batch_id, b.status, b.anchor_date::text AS anchor_date, b.generator_version, b.created_at,
            (SELECT count(*)::text FROM demo_identity_residents r WHERE r.batch_id = b.batch_id)
              AS resident_count,
            (SELECT count(*)::text FROM demo_identity_accounts a WHERE a.batch_id = b.batch_id)
              AS account_count
       FROM demo_identity_batches b
      WHERE ($1::text IS NULL OR b.batch_id = $1)
      ORDER BY b.created_at DESC
      LIMIT $2`,
    [query.batch_id ?? null, limit],
  );

  c.header("Cache-Control", "no-store");
  return ok(
    c,
    {
      // Batches that attach synthetic accounts to real masterlist rows. These
      // are the ones operational statistics must keep excluding.
      linked_batches: rows.map((row) => ({
        ...row,
        account_count: Number(row.account_count),
        event_count: Number(row.event_count),
      })),
      // Fully isolated identities: no foreign key into residents or users, and
      // login is impossible by database constraint.
      isolated_batches: isolated.rows.map((row) => ({
        ...row,
        resident_count: Number(row.resident_count),
        account_count: Number(row.account_count),
      })),
      notice:
        "Simulated activity only. No human participated in these records and no official document was issued for them.",
    },
    "Simulated activity only; no human participation or official issuance asserted.",
  );
}
