// Creates an administrator account.
//
// The reference schema deliberately seeds no administrator, so the first one is
// made here, by a person at a terminal, with a password they choose. Nothing in
// the API can create an administrator: an endpoint that could would be a
// privilege-escalation path.
//
// Usage:
//   node --env-file=.env scripts/create-admin.ts --email you@example.com \
//        --name "Full Name" --phone "09171234567"
//
// The password is read from the terminal with echo switched off, so it is never
// in the shell history, the process list, or this repository. For an unattended
// run, pass it in the ADMIN_PASSWORD environment variable instead.
import { createInterface } from "node:readline/promises";
import bcrypt from "bcryptjs";
import pg from "pg";

function arg(name: string): string | undefined {
  const index = process.argv.indexOf(`--${name}`);
  return index === -1 ? undefined : process.argv[index + 1];
}

const email = arg("email")?.trim().toLowerCase();
const name = arg("name")?.trim();
const phone = arg("phone")?.trim();

if (!email || !name || !phone) {
  console.error(
    "Usage: node --env-file=.env scripts/create-admin.ts --email <email> --name <name> --phone <number>",
  );
  process.exit(2);
}
if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) throw new Error("--email is not a valid email address");
if (name.length < 1 || name.length > 120) throw new Error("--name must be 1 to 120 characters");
if (!/^[0-9+()\-\s]{7,20}$/.test(phone)) throw new Error("--phone must be a valid contact number");

/** Reads a password without echoing it, so it never appears on screen. */
async function promptPassword(label: string): Promise<string> {
  if (!process.stdin.isTTY) {
    throw new Error(
      "No terminal available to type a password. Set ADMIN_PASSWORD in the environment instead.",
    );
  }
  const rl = createInterface({ input: process.stdin, output: process.stdout, terminal: true });
  // The readline 'line' muting trick: write nothing for each keystroke.
  const output = process.stdout as NodeJS.WriteStream & { muted?: boolean };
  const originalWrite = output.write.bind(output);
  const question = rl.question(`${label}: `);
  output.write = ((chunk: string | Uint8Array, ...rest: unknown[]) =>
    output.muted ? true : originalWrite(chunk as never, ...(rest as []))) as typeof output.write;
  output.muted = true;
  try {
    const value = await question;
    return value;
  } finally {
    output.muted = false;
    output.write = originalWrite;
    rl.close();
    originalWrite("\n");
  }
}

let password = process.env.ADMIN_PASSWORD?.trim() ?? "";
if (!password) {
  password = await promptPassword("New administrator password");
  const again = await promptPassword("Repeat the password");
  if (password !== again) throw new Error("The two passwords do not match. Nothing was created.");
}
if (password.length < 10) throw new Error("Use at least 10 characters.");
if (password.length > 200) throw new Error("Use at most 200 characters.");

const url = process.env.DATABASE_URL_UNPOOLED ?? process.env.DATABASE_URL;
if (!url) throw new Error("DATABASE_URL is not set");

// Cost 12: the same factor the application uses, so this account's hash is
// indistinguishable from one set through the API.
const passwordHash = await bcrypt.hash(password, 12);

const client = new pg.Client({
  connectionString: url.replace("sslmode=require", "sslmode=verify-full"),
  statement_timeout: 30_000,
});
await client.connect();

try {
  const { rows: existing } = await client.query<{ id: number; role: string }>(
    "SELECT id, role FROM users WHERE lower(email) = lower($1)",
    [email],
  );
  if (existing.length > 0) {
    // Promoting an existing account, or resetting its password, is a different
    // and riskier operation; it is not done implicitly here.
    throw new Error(
      `An account already exists for ${email} (id ${existing[0].id}, role ${existing[0].role}). ` +
        "Nothing was changed.",
    );
  }

  const { rows } = await client.query<{ id: number; email: string; created_at: string }>(
    `INSERT INTO users (name, email, phone_number, password, role, verification_status,
                        verification_updated_at, verification_notes)
     VALUES ($1, $2, $3, $4, 'admin', 'verified', now(), $5)
     RETURNING id, email, created_at::text AS created_at`,
    [name, email, phone, passwordHash, "Administrator account created from the server console."],
  );

  const { rows: counted } = await client.query<{ n: string }>(
    "SELECT count(*)::text AS n FROM users WHERE role = 'admin'",
  );

  console.log(`created administrator id=${rows[0].id} email=${rows[0].email} at=${rows[0].created_at}`);
  console.log(`administrators now: ${counted[0].n}`);
  console.log(
    "No audit row was written: admin_action_audit_logs records an acting administrator, and this\n" +
      "account was created from the server console before one existed. The row above is the record.",
  );
} finally {
  await client.end();
}
