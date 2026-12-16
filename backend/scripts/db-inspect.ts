// Reports the live Neon PostgreSQL schema: tables, columns, constraints, indexes,
// enum types and triggers. Read-only.
// Usage: node --env-file=.env scripts/db-inspect.ts [--full]
import pg from "pg";

const url = process.env.DATABASE_URL_UNPOOLED ?? process.env.DATABASE_URL;
if (!url) throw new Error("DATABASE_URL_UNPOOLED is not set");

const full = process.argv.includes("--full");
const client = new pg.Client({ connectionString: url.replace("sslmode=require", "sslmode=verify-full") });
await client.connect();
try {
  const info = await client.query<{ db: string; usr: string; ver: string }>(
    "SELECT current_database() AS db, current_user AS usr, current_setting('server_version') AS ver",
  );
  console.log(`database=${info.rows[0].db} user=${info.rows[0].usr} postgres=${info.rows[0].ver}`);

  const schemas = await client.query<{ nspname: string }>(
    "SELECT nspname FROM pg_namespace WHERE nspname NOT LIKE 'pg\_%' AND nspname <> 'information_schema' ORDER BY 1",
  );
  console.log(`schemas: ${schemas.rows.map((r) => r.nspname).join(", ") || "(none)"}`);

  const tables = await client.query<{ table_schema: string; table_name: string; n: string }>(
    `SELECT t.table_schema, t.table_name,
            (SELECT count(*) FROM information_schema.columns c
              WHERE c.table_schema = t.table_schema AND c.table_name = t.table_name)::text AS n
       FROM information_schema.tables t
      WHERE t.table_schema NOT IN ('pg_catalog','information_schema') AND t.table_type = 'BASE TABLE'
      ORDER BY 1, 2`,
  );
  console.log(`\ntables (${tables.rowCount}):`);
  for (const r of tables.rows) console.log(`  ${r.table_schema}.${r.table_name} (${r.n} cols)`);

  const enums = await client.query<{ typname: string; labels: string }>(
    `SELECT t.typname, string_agg(e.enumlabel, ',' ORDER BY e.enumsortorder) AS labels
       FROM pg_type t JOIN pg_enum e ON e.enumtypid = t.oid
       JOIN pg_namespace n ON n.oid = t.typnamespace
      WHERE n.nspname NOT LIKE 'pg\_%'
      GROUP BY t.typname ORDER BY 1`,
  );
  console.log(`\nenum types (${enums.rowCount}):`);
  for (const r of enums.rows) console.log(`  ${r.typname} = {${r.labels}}`);

  const triggers = await client.query<{ tgname: string; relname: string }>(
    `SELECT tg.tgname, cl.relname
       FROM pg_trigger tg JOIN pg_class cl ON cl.oid = tg.tgrelid
       JOIN pg_namespace n ON n.oid = cl.relnamespace
      WHERE NOT tg.tgisinternal AND n.nspname NOT LIKE 'pg\_%'
      ORDER BY 2, 1`,
  );
  console.log(`\ntriggers (${triggers.rowCount}):`);
  for (const r of triggers.rows) console.log(`  ${r.relname}.${r.tgname}`);

  if (full) {
    for (const t of tables.rows) {
      const cols = await client.query<{ column_name: string; data_type: string; is_nullable: string; column_default: string | null }>(
        `SELECT column_name, data_type, is_nullable, column_default
           FROM information_schema.columns WHERE table_schema = $1 AND table_name = $2
          ORDER BY ordinal_position`,
        [t.table_schema, t.table_name],
      );
      console.log(`\n-- ${t.table_schema}.${t.table_name}`);
      for (const c of cols.rows) {
        console.log(
          `   ${c.column_name} ${c.data_type}${c.is_nullable === "NO" ? " NOT NULL" : ""}${c.column_default ? ` DEFAULT ${c.column_default}` : ""}`,
        );
      }
    }
  }
} finally {
  await client.end();
}
