# Neon Setup

Provisioning and operating the Neon project that backs OroConnect: the database,
the private bucket, the deployed function, and the branching workflow. Written
for whoever administers the hosting.

General setup is in `ENVIRONMENT_SETUP.md`.

---

## What the project uses

| Neon service | Used? | Why |
| --- | --- | --- |
| Lakebase PostgreSQL | Yes | The database. PostgreSQL 18.7 |
| Object Storage | Yes | One **private** bucket for resident uploads and generated documents |
| Functions | Yes | Serves the API next to the data |
| Neon Auth | **No** | Authentication runs against the `users` table, so existing password hashes and `auth_version` keep working |
| AI Gateway | **No** | Nothing in the API calls a model provider |
| Realtime | **No** | Nothing subscribes to live queries |

`neon.ts` declares only what is used. The three unused services were removed
from it and their packages removed from `package.json`, so a deploy does not
provision or require them.

---

## 1. The project

Create a Neon project in the region closest to the barangay — for this
deployment, `ap-southeast-1` (Singapore). Then:

```bash
npx neon projects list
npx neon connection-string --pooled
npx neon connection-string            # direct, unpooled
```

Put the pooled string in `DATABASE_URL` and the direct one in
`DATABASE_URL_UNPOOLED`.

### Why both

| Connection | Used for | Reason |
| --- | --- | --- |
| Pooled (`-pooler` host) | Every request | A serverless isolate holds few connections; the pooler multiplexes them |
| Direct | Migrations, long operations, operational scripts | DDL and advisory locks behave predictably only on a direct session |

`scripts/migrate.ts`, `db-verify-migrations.ts`, `db-inspect.ts`,
`create-admin.ts` and `seed-fees.ts` all prefer the direct connection and refuse
to start without one where it matters.

### TLS

Neon issues connection strings with `sslmode=require`. The backend upgrades that
to `sslmode=verify-full` before connecting, in both `pool.ts` and every script:

```ts
function hardenTls(url: string): string {
  return url.replace("sslmode=require", "sslmode=verify-full");
}
```

`require` encrypts but does not verify the server, which leaves the connection
open to interception. Neon's certificate chain is publicly trusted, so
verification costs nothing. **Never weaken this to resolve a connection error** —
a verification failure means something is wrong with the chain or the hostname,
and that is the thing to fix.

---

## 2. Connection pooling

One pool per isolate, created at module scope and never per request:

```ts
export const pool = new pg.Pool({
  connectionString: hardenTls(env.databaseUrl),
  max: env.poolMax,                       // default 5
  statement_timeout: env.statementTimeoutMs,   // default 15s
  connectionTimeoutMillis: 10_000,
  idleTimeoutMillis: 30_000,
});

attachDatabasePool(pool);
```

`attachDatabasePool` lets the Functions runtime drain in-flight queries before
an isolate stops. `max: 5` is deliberately small: serverless scales out rather
than up, and a large per-isolate pool exhausts the project's connection budget
once a handful of isolates are warm.

An idle client failing is logged and tolerated — the pool replaces it — rather
than allowed to take the process down through an unhandled `error` event.

---

## 3. Object storage

One bucket, declared in `neon.ts`:

```ts
buckets: {
  oroconnect: { access: "private" },
}
```

It holds selfies, government ID images, complaint photographs and generated
documents. It must stay `private`.

```bash
npx neon storage buckets list
```

Credentials arrive as the standard `AWS_*` variables, which Neon injects into a
deployed function and which `npx neon` writes into `.env` locally:

```
AWS_ENDPOINT_URL_S3=https://br-…storage.<region>.aws.neon.tech
AWS_ACCESS_KEY_ID=…
AWS_SECRET_ACCESS_KEY=…
AWS_REGION=auto
S3_BUCKET=oroconnect
```

`storageService.ts` constructs its client with `forcePathStyle: true` and reads
nothing else from the environment.

### No presigned URLs

There is no presigned-URL function in the codebase and the
`@aws-sdk/s3-request-presigner` package was removed. A presigned URL is a
bearer token in a link: it works for anyone who has it, for as long as it lives,
with no further check. For government IDs and biometric evidence that is the
wrong trade. Files are read back through authenticated routes that re-check who
is asking on every request.

Object keys are validated before use (`assertValidKey`) and confined to a fixed
set of namespaces, so a crafted key cannot reach outside its area.

---

## 4. Deploying the API

```bash
cd backend
npm run deploy        # neon deploy --env .env
```

`neon.ts` declares one function:

```ts
functions: {
  api: {
    name: "OROCON API",
    source: "./src/index.ts",
    env: {
      ALLOWED_ORIGINS: process.env.ALLOWED_ORIGINS ?? "http://localhost:5173",
      APP_SECRET: { value: process.env.APP_SECRET, required: true },
      NODE_ENV: "production",
    },
  },
}
```

`APP_SECRET` is marked `required`, so a deploy without it fails rather than
starting a service that would mint sessions nobody can validate after the next
cold start.

`DATABASE_URL` is injected automatically by the runtime; it is not listed here
and must not be.

After deploying, add the dashboard's origin to `ALLOWED_ORIGINS` and set the
dashboard's `VITE_API_BASE_URL` to the function's URL.

---

## 5. Branching

A Neon branch is a copy-on-write copy of the database. Use one for anything you
would not want to do to the real data.

```bash
npx neon branches list
npx neon branches create --name schema-change-xyz
npx neon connection-string --branch schema-change-xyz
```

Point `DATABASE_URL` and `DATABASE_URL_UNPOOLED` at the branch, work, and delete
it when finished. `neon.ts` gives a new non-default branch `ttl: "7d"`, so a
forgotten one expires rather than accumulating cost.

**Destructive testing belongs on a branch, never on the default.** That includes
anything that deletes rows, anything that tests a failure path by corrupting
data, and any migration you have not already validated with `npm run db:verify`.

`npm run db:verify` is the lighter-weight alternative for schema work: it applies
every migration inside a throwaway schema on whatever database you are pointed
at and rolls back, so it needs no branch and writes nothing.

---

## 6. Operating

### Inspecting

```bash
npm run db:inspect          # tables, columns, constraints, indexes, triggers
npm run db:inspect -- --full
```

Read-only. Run it before any schema change, so you know what is actually there
rather than what you assume.

### Scheduled work

Notifications that are due are sent by `scripts/process-notifications.ts`, not
by a request. Invoke it from a Neon Function Trigger on a cron schedule, or from
an external scheduler. Two copies can run concurrently without sending anything
twice: each message is claimed in its own transaction with
`FOR UPDATE SKIP LOCKED`.

### Scale-to-zero

The default compute suspends when idle, so the first request after a quiet
period pays a cold start. `GET /health` is cheap and warms it. Do not schedule
requests purely to keep it warm unless the barangay's usage actually justifies
the cost.

---

## 7. Rules observed during this migration

- The MariaDB dump was never executed against Neon.
- The live schema was inspected before anything was applied.
- Migrations were validated in a rolled-back schema first, then applied once,
  with the owner's approval, as an additive change: no table, column or
  constraint was dropped or weakened and no integrity trigger was disabled.
- No destructive test was run against the project at any point.
- No real credential appears in the repository. `.env` is gitignored;
  `.env.example` holds placeholders only.
- TLS verification was never weakened.
