/**
 * Account data access. Every query is parameterized; no SQL is ever built by
 * concatenating caller input.
 */
import { pool, type Queryable } from "../database/pool.ts";
import { queryable } from "../database/transaction.ts";
import type { PublicUser, UserRow } from "../types/models.ts";
import { normalizeEmail } from "../utils/crypto.ts";

const PUBLIC_COLUMNS = `id, name, email, phone_number, profile_photo, role, verification_status, created_at`;

export async function findById(id: number, client?: Queryable): Promise<UserRow | null> {
  const { rows } = await queryable(client).query<UserRow>("SELECT * FROM users WHERE id = $1", [id]);
  return rows[0] ?? null;
}

/** Case-insensitive lookup, matching the users_email_unique index on lower(email). */
export async function findByEmail(email: string, client?: Queryable): Promise<UserRow | null> {
  const { rows } = await queryable(client).query<UserRow>("SELECT * FROM users WHERE lower(email) = $1", [
    normalizeEmail(email),
  ]);
  return rows[0] ?? null;
}

export async function emailExists(email: string, client?: Queryable): Promise<boolean> {
  const { rows } = await queryable(client).query<{ exists: boolean }>(
    "SELECT EXISTS (SELECT 1 FROM users WHERE lower(email) = $1) AS exists",
    [normalizeEmail(email)],
  );
  return rows[0].exists;
}

/** Locks the row for the rest of the transaction. */
export async function findByIdForUpdate(id: number, client: Queryable): Promise<UserRow | null> {
  const { rows } = await client.query<UserRow>("SELECT * FROM users WHERE id = $1 FOR UPDATE", [id]);
  return rows[0] ?? null;
}

export async function createUser(
  input: {
    name: string;
    email: string;
    phoneNumber: string;
    passwordHash: string;
    role?: "admin" | "resident";
    verificationStatus?: string;
  },
  client?: Queryable,
): Promise<UserRow> {
  const { rows } = await queryable(client).query<UserRow>(
    `INSERT INTO users (name, email, phone_number, password, role, verification_status)
     VALUES ($1, $2, $3, $4, $5, $6)
     RETURNING *`,
    [
      input.name,
      normalizeEmail(input.email),
      input.phoneNumber,
      input.passwordHash,
      input.role ?? "resident",
      input.verificationStatus ?? "unverified",
    ],
  );
  return rows[0];
}

/**
 * Replaces the password and bumps auth_version in one statement, so every
 * session issued against the old credential stops validating immediately.
 */
export async function updatePassword(userId: number, passwordHash: string, client?: Queryable): Promise<void> {
  await queryable(client).query(
    "UPDATE users SET password = $2, auth_version = auth_version + 1 WHERE id = $1",
    [userId, passwordHash],
  );
}

/** Revokes every session for an account without changing the password. */
export async function bumpAuthVersion(userId: number, client?: Queryable): Promise<void> {
  await queryable(client).query("UPDATE users SET auth_version = auth_version + 1 WHERE id = $1", [userId]);
}

export async function updateVerificationStatus(
  userId: number,
  status: string,
  notes: string | null,
  client?: Queryable,
): Promise<UserRow | null> {
  const { rows } = await queryable(client).query<UserRow>(
    `UPDATE users
        SET verification_status = $2,
            verification_notes = $3,
            verification_updated_at = now()
      WHERE id = $1
      RETURNING *`,
    [userId, status, notes],
  );
  return rows[0] ?? null;
}

export async function updateProfile(
  userId: number,
  input: { name?: string; phoneNumber?: string },
  client?: Queryable,
): Promise<UserRow | null> {
  const { rows } = await queryable(client).query<UserRow>(
    `UPDATE users
        SET name = coalesce($2, name),
            phone_number = coalesce($3, phone_number)
      WHERE id = $1
      RETURNING *`,
    [userId, input.name ?? null, input.phoneNumber ?? null],
  );
  return rows[0] ?? null;
}

export async function setProfilePhoto(userId: number, objectKey: string | null, client?: Queryable): Promise<void> {
  await queryable(client).query("UPDATE users SET profile_photo = $2 WHERE id = $1", [userId, objectKey]);
}

/** Listing for the admin accounts screen. */
export async function listUsers(options: {
  role?: string;
  status?: string;
  search?: string;
  limit: number;
  offset: number;
}): Promise<{ items: PublicUser[]; total: number }> {
  const params: unknown[] = [options.role ?? null, options.status ?? null, options.search ? `%${options.search}%` : null];
  const where = `WHERE ($1::text IS NULL OR role = $1)
                   AND ($2::text IS NULL OR verification_status = $2)
                   AND ($3::text IS NULL OR name ILIKE $3 OR email ILIKE $3)`;

  const totalResult = await pool.query<{ total: string }>(
    `SELECT count(*)::text AS total FROM users ${where}`,
    params,
  );
  const { rows } = await pool.query<PublicUser>(
    `SELECT ${PUBLIC_COLUMNS} FROM users ${where} ORDER BY created_at DESC, id DESC LIMIT $4 OFFSET $5`,
    [...params, options.limit, options.offset],
  );
  return { items: rows, total: Number(totalResult.rows[0].total) };
}

/** Strips the password hash before a user object leaves the backend. */
export function toPublicUser(row: UserRow): PublicUser {
  return {
    id: row.id,
    name: row.name,
    email: row.email,
    phone_number: row.phone_number,
    profile_photo: row.profile_photo,
    role: row.role,
    verification_status: row.verification_status,
    created_at: row.created_at,
  };
}

export async function countAdmins(client?: Queryable): Promise<number> {
  const { rows } = await queryable(client).query<{ n: string }>(
    "SELECT count(*)::text AS n FROM users WHERE role = 'admin'",
  );
  return Number(rows[0].n);
}
