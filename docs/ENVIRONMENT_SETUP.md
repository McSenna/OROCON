# Environment Setup

How to get OroConnect running from a clean checkout: the backend, the admin
dashboard and the mobile app. Written for a developer joining the project.

Neon-specific provisioning is in `NEON_SETUP.md`.

---

## Prerequisites

| Tool | Version | Why |
| --- | --- | --- |
| Node.js | 26 or later | The backend runs TypeScript directly, with no build step, using Node's own type stripping |
| npm | bundled with Node | |
| A Neon project | PostgreSQL 18 | See `NEON_SETUP.md` |
| Expo CLI | via `npx` | Mobile only |

No PHP, no XAMPP, no MySQL or MariaDB. If any of those are still installed from
the previous system, nothing here uses them.

---

## 1. Backend

```bash
cd backend
npm install
cp .env.example .env
```

Then fill in `.env`. Every variable is documented in `.env.example`; the four
that must be set before anything works:

| Variable | What it is |
| --- | --- |
| `DATABASE_URL` | Neon **pooled** connection string, for request traffic |
| `DATABASE_URL_UNPOOLED` | Neon **direct** connection string, for migrations |
| `APP_SECRET` | At least 32 random characters, signing sessions and CSRF tokens |
| `ALLOWED_ORIGINS` | Comma-separated browser origins permitted to call the API |

Generate a secret:

```bash
node -e "console.log(require('node:crypto').randomBytes(48).toString('base64url'))"
```

In development, `APP_SECRET` may be omitted — it falls back to a value derived
from `DATABASE_URL`, stable across restarts on one machine. In production it is
required, and the application refuses to start without it. Rotating it signs
every open session out, which is the intended response to a suspected leak.

### Apply the schema

```bash
npm run db:inspect      # see what is already there (read-only)
npm run db:verify       # apply all migrations in a rolled-back schema
npm run db:migrate      # apply for real
```

Run `db:verify` first, every time. It executes every migration against the real
server inside a temporary schema and rolls back, so a mistake costs nothing.

### Create the first administrator

No administrator is seeded, deliberately. Create one:

```bash
npm run db:create-admin -- --email you@example.com --name "Full Name" --phone "09171234567"
```

The password is typed at the terminal with echo switched off, so it never
reaches the shell history, the process list or the repository. It must be at
least 10 characters. The script refuses if the email address already has an
account.

For an unattended run, set `ADMIN_PASSWORD` in the environment instead.

### Seed the fee schedule

Each fee version records the administrator who set it, so this comes after the
administrator exists:

```bash
npm run db:seed-fees
```

Expected output:

```
fee versions: 0 before, 3 after
  Barangay Business Clearance    PHP   150.00  OFFICIAL-SCHEDULE-2026
  Barangay Certification         PHP    70.00  OFFICIAL-SCHEDULE-2026
  Certificate of Indigency       PHP     0.00  OFFICIAL-SCHEDULE-2026
```

### Run it

```bash
npm start          # http://localhost:5000
```

`npm start` runs `scripts/serve.ts`, a small Node HTTP adapter over the same
Hono application the Neon Functions runtime serves. It adds no dependency and
refuses to run with `NODE_ENV=production`, where the runtime serves
`src/index.ts` instead.

Check it:

```bash
curl -s http://localhost:5000/health
```

### Verify

```bash
npm run typecheck     # TypeScript, no emit
npm run smoke:http    # 42 checks against the assembled application
npm run smoke:pdf     # render every installed PDF template
npm run smoke:admin   # administrative response shapes (needs an administrator)
```

---

## 2. Admin dashboard

```bash
cd frontend
npm install
cp .env.example .env     # optional in development
npm run dev              # http://localhost:5173
```

With `VITE_API_BASE_URL` unset, the dashboard falls back to
`http://localhost:5000`, which is where `npm start` in `backend/` serves.

`http://localhost:5173` is already in the backend's default `ALLOWED_ORIGINS`.
If you run Vite on a different port, add that origin to the backend's `.env` —
the session cookie only travels to listed origins.

Tests:

```bash
npx vitest run           # 188 tests
```

### Production builds fail closed

A production build requires `VITE_API_BASE_URL` to be an explicit HTTPS origin:
no loopback, no embedded credentials, no query string or fragment. A base URL
that still ends in a `.php` script is rejected outright — it would address a
backend that no longer exists.

---

## 3. Mobile app

```bash
cd mobile
npm install
npx expo start
```

The API base is resolved in this order:

1. `EXPO_PUBLIC_API_BASE`
2. `EXPO_PUBLIC_API_BASE_URL`
3. `app.json` → `expo.extra.apiBase`
4. the LAN fallback, `http://10.31.121.32:5000`

For a physical device, point it at your machine's LAN address, not `localhost`:

```bash
EXPO_PUBLIC_API_BASE_URL=http://192.168.1.21:5000 npx expo start
```

and add `http://192.168.1.21:5000` to the backend's `ALLOWED_ORIGINS`. The app
warns in development when the resolved base is one a physical device cannot
reach.

Outside development the base must be HTTPS. As on the web, a `.php` base is
rejected.

```bash
npm run typecheck
npm test
```

> `mobile/node_modules` is not present in this checkout, so the mobile source
> changes made during the migration have not been typechecked or run. Install
> before trusting them.

---

## 4. Operational scripts

Run from `backend/`:

| Command | What it does | Writes? |
| --- | --- | --- |
| `npm run db:inspect` | Report the live schema | No |
| `npm run db:verify` | Validate migrations in a rolled-back schema | No |
| `npm run db:migrate:dry` | Report what would be applied | No |
| `npm run db:migrate` | Apply migrations | Yes — DDL only |
| `npm run db:create-admin` | Create an administrator | Yes — one row |
| `npm run db:seed-fees` | Seed the fee schedule | Yes — up to 3 rows, idempotent |
| `npm run notifications:process` | Send what is due | Yes — outbox and logs |
| `npm run smoke:http` | 42 behaviour checks | No |
| `npm run smoke:admin` | Administrative response shapes | No |
| `npm run smoke:pdf` | Render installed templates | No |

### Sending notifications on a schedule

```bash
node --env-file=.env scripts/process-notifications.ts --max 50
```

Each message is claimed in its own transaction with `FOR UPDATE SKIP LOCKED`, so
running two copies at once is safe. Invoke it from a scheduled Neon Function
Trigger or an external cron. It exits non-zero if any delivery was rejected, and
warns separately when an outcome is unknown — an unknown outcome is not a
success and is not recorded as one.

---

## 5. What must never go in a client bundle

`VITE_*` and `EXPO_PUBLIC_*` variables are embedded in the shipped application
and are readable by anyone. Only the API base URL belongs there.

The database connection string, `APP_SECRET`, the S3 credentials and the SMTP
password live in `backend/.env` and nowhere else. The web and mobile apps never
connect to PostgreSQL; they talk to the backend over HTTP.

`backend/.env` and `frontend/.env` are gitignored; `.env.example` in both is
explicitly not. Nothing in either example file is a real credential.
