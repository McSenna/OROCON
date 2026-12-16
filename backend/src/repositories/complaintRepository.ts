/** Complaint data access. */
import { pool, type Queryable } from "../database/pool.ts";
import { queryable } from "../database/transaction.ts";
import type { ComplaintRow } from "../types/models.ts";

export async function findById(id: number, client?: Queryable): Promise<ComplaintRow | null> {
  const { rows } = await queryable(client).query<ComplaintRow>("SELECT * FROM complaints WHERE id = $1", [id]);
  return rows[0] ?? null;
}

export async function findByIdForUpdate(client: Queryable, id: number): Promise<ComplaintRow | null> {
  const { rows } = await client.query<ComplaintRow>("SELECT * FROM complaints WHERE id = $1 FOR UPDATE", [id]);
  return rows[0] ?? null;
}

export async function insertComplaint(
  client: Queryable,
  input: {
    userId: number;
    residentId: number | null;
    requestSource: "online" | "walk_in";
    createdBy: number;
    category: string;
    subject: string | null;
    complaintText: string;
    image: string | null;
  },
): Promise<ComplaintRow> {
  const { rows } = await client.query<ComplaintRow>(
    `INSERT INTO complaints
       (user_id, resident_id, request_source, created_by, category, subject, complaint_text, image, status)
     VALUES ($1, $2, $3, $4, $5, $6, $7, $8, 'received')
     RETURNING *`,
    [
      input.userId,
      input.residentId,
      input.requestSource,
      input.createdBy,
      input.category,
      input.subject,
      input.complaintText,
      input.image,
    ],
  );
  return rows[0];
}

/** Compare-and-set status change, so a concurrent decision cannot be lost. */
export async function updateComplaint(
  client: Queryable,
  id: number,
  expectedStatus: string,
  input: { status?: string; response?: string | null; resolution?: string | null; closureReason?: string | null },
): Promise<ComplaintRow | null> {
  const { rows } = await client.query<ComplaintRow>(
    `UPDATE complaints
        SET status = coalesce($3, status),
            response = coalesce($4, response),
            resolution = coalesce($5, resolution),
            closure_reason = coalesce($6, closure_reason)
      WHERE id = $1 AND status = $2
      RETURNING *`,
    [id, expectedStatus, input.status ?? null, input.response ?? null, input.resolution ?? null, input.closureReason ?? null],
  );
  return rows[0] ?? null;
}

export async function setImage(client: Queryable, id: number, objectKey: string): Promise<void> {
  await client.query("UPDATE complaints SET image = $2 WHERE id = $1", [id, objectKey]);
}

export async function listByUser(userId: number, limit = 200): Promise<ComplaintRow[]> {
  const { rows } = await pool.query<ComplaintRow>(
    "SELECT * FROM complaints WHERE user_id = $1 ORDER BY created_at DESC, id DESC LIMIT $2",
    [userId, limit],
  );
  return rows;
}

export async function listByResident(residentId: number, limit = 200): Promise<ComplaintRow[]> {
  const { rows } = await pool.query<ComplaintRow>(
    "SELECT * FROM complaints WHERE resident_id = $1 ORDER BY created_at DESC, id DESC LIMIT $2",
    [residentId, limit],
  );
  return rows;
}

export async function listComplaints(filters: {
  status?: string;
  category?: string;
  search?: string;
  limit: number;
  offset: number;
}): Promise<{ items: (ComplaintRow & { user_name: string | null; user_email: string | null })[]; total: number }> {
  const params = [
    filters.status ?? null,
    filters.category ?? null,
    filters.search ? `%${filters.search}%` : null,
  ];
  const where = `WHERE ($1::text IS NULL OR c.status = $1)
                   AND ($2::text IS NULL OR c.category = $2)
                   AND ($3::text IS NULL OR u.name ILIKE $3 OR u.email ILIKE $3
                        OR c.subject ILIKE $3 OR c.complaint_text ILIKE $3)`;

  const totalResult = await pool.query<{ total: string }>(
    `SELECT count(*)::text AS total FROM complaints c JOIN users u ON u.id = c.user_id ${where}`,
    params,
  );
  const { rows } = await pool.query<ComplaintRow & { user_name: string | null; user_email: string | null }>(
    `SELECT c.*, u.name AS user_name, u.email AS user_email
       FROM complaints c JOIN users u ON u.id = c.user_id
       ${where}
      ORDER BY c.created_at DESC, c.id DESC
      LIMIT $4 OFFSET $5`,
    [...params, filters.limit, filters.offset],
  );
  return { items: rows, total: Number(totalResult.rows[0].total) };
}

export async function complaintStatistics(): Promise<{
  by_status: { status: string; total: number }[];
  by_category: { category: string; total: number }[];
}> {
  const byStatus = await pool.query<{ status: string; total: string }>(
    "SELECT status, count(*)::text AS total FROM complaints GROUP BY status ORDER BY count(*) DESC",
  );
  const byCategory = await pool.query<{ category: string; total: string }>(
    "SELECT category, count(*)::text AS total FROM complaints GROUP BY category ORDER BY count(*) DESC LIMIT 20",
  );
  return {
    by_status: byStatus.rows.map((r) => ({ status: r.status, total: Number(r.total) })),
    by_category: byCategory.rows.map((r) => ({ category: r.category, total: Number(r.total) })),
  };
}
