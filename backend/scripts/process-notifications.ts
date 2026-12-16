// Sends the notifications that are due.
//
// Replaces the legacy cron/process_scheduled_notifications.php. Each message is
// claimed in its own transaction with FOR UPDATE SKIP LOCKED, so running two
// copies of this worker at once is safe: neither claims the same row, and a
// message is sent at most once per claim.
//
// A delivery outcome is recorded as it actually happened — accepted, rejected,
// or unknown when the provider gave no clear answer. Nothing is ever marked
// delivered without the provider having accepted it.
//
// Usage:
//   node --env-file=.env scripts/process-notifications.ts [--max 50] [--actor <admin user id>]
//
// Invoke it from a scheduled Neon Function Trigger, or from an external cron.
import { processScheduledNotifications } from "../src/services/notificationService.ts";
import { closeDatabase, pool } from "../src/database/pool.ts";

function arg(name: string): string | undefined {
  const index = process.argv.indexOf(`--${name}`);
  return index === -1 ? undefined : process.argv[index + 1];
}

const max = Number(arg("max") ?? 50);
if (!Number.isInteger(max) || max < 1 || max > 500) {
  throw new Error("--max must be an integer between 1 and 500");
}

/**
 * The dispatch audit records who ran the batch. A scheduled run has no signed-in
 * administrator, so it is attributed to an administrator account explicitly:
 * the one named with --actor, or the longest-standing one.
 */
async function resolveActor(): Promise<number> {
  const requested = arg("actor");
  if (requested !== undefined) {
    const id = Number(requested);
    if (!Number.isInteger(id) || id < 1) throw new Error("--actor must be a positive integer user id");
    const { rows } = await pool.query<{ id: number }>(
      "SELECT id FROM users WHERE id = $1 AND role = 'admin'",
      [id],
    );
    if (rows.length === 0) throw new Error(`user ${id} is not an administrator`);
    return rows[0].id;
  }

  const { rows } = await pool.query<{ id: number }>(
    "SELECT min(id) AS id FROM users WHERE role = 'admin'",
  );
  if (!rows[0]?.id) {
    throw new Error(
      "No administrator exists to attribute this dispatch run to. Run `npm run db:create-admin` first.",
    );
  }
  return rows[0].id;
}

const startedAt = Date.now();
try {
  const actorId = await resolveActor();
  const summary = await processScheduledNotifications(actorId, max);
  const seconds = ((Date.now() - startedAt) / 1000).toFixed(1);

  console.log(
    `processed=${summary.processed} accepted=${summary.accepted} ` +
      `rejected=${summary.failed} unknown=${summary.unknown} actor=${actorId} in ${seconds}s`,
  );

  // An unknown outcome is not a success and not a failure: the provider never
  // said. Surface it so an operator looks, rather than letting it pass as sent.
  if (summary.unknown > 0) {
    console.warn(
      `${summary.unknown} message(s) have an unknown delivery outcome. ` +
        "They are recorded as unknown, not as delivered; check the provider before retrying.",
    );
  }
  if (summary.failed > 0) process.exitCode = 1;
} finally {
  await closeDatabase();
}
