
import { pool } from "../database/pool.ts";
import type { DocumentRequestRow } from "../types/models.ts";

export type QueueRow = DocumentRequestRow & {
  user_name: string | null;
  user_email: string | null;
  user_phone: string | null;
  resident_code: string | null;
  resident_purok: string | null;
  resident_address: string | null;
  resident_name: string | null;
  created_by_name: string | null;
  business_application_type: string | null;
  business_name: string | null;
  business_location: string | null;
  owner_manager: string | null;
  postal_address: string | null;
};

/** Real statuses, in the order the dashboard shows its tabs. */
const QUEUE_STATUSES = [
  "pending",
  "approved",
  "rejected",
  "in_progress",
  "ready_for_pickup",
  "released",
] as const;

/** Every filter the dashboard may send, including the two pseudo-statuses. */
export const QUEUE_FILTERS = ["all", "queue", ...QUEUE_STATUSES] as const;
export type QueueFilter = (typeof QUEUE_FILTERS)[number];

/**
 * Escapes LIKE metacharacters so the search reads as plain text.
 *
 * The escape character is '=', chosen by the legacy implementation because it
 * never appears in a wildcard position; it is escaped first so that an '=' the
 * resident typed cannot escape the character after it.
 */
function literalPattern(search: string): string {
  const escaped = search
    .trim()
    .split("=")
    .join("==")
    .split("%")
    .join("=%")
    .split("_")
    .join("=_");
  return `%${escaped}%`;
}

export type QueueView = {
  requests: QueueRow[];
  counts: Record<string, number>;
  filter: string;
  pagination: { page: number; per_page: number | null; total: number; total_pages: number };
};

export async function readQueue(filters: {
  status: QueueFilter;
  search: string;
  /** null for both means an unpaginated read, as the legacy service allowed. */
  page: number | null;
  perPage: number | null;
}): Promise<QueueView> {
  const joins = `FROM document_requests d
                   LEFT JOIN users u ON u.id = d.user_id
                   LEFT JOIN residents r ON r.id = d.resident_id`;

  const pattern = filters.search.trim() === "" ? null : literalPattern(filters.search);
  const searchWhere = `($1::text IS NULL
        OR d.purpose ILIKE $1 ESCAPE '='
        OR d.document_type ILIKE $1 ESCAPE '='
        OR u.name ILIKE $1 ESCAPE '='
        OR u.email ILIKE $1 ESCAPE '='
        OR r.resident_code ILIKE $1 ESCAPE '='
        OR concat_ws(' ', r.first_name, r.middle_name, r.last_name, r.suffix) ILIKE $1 ESCAPE '=')`;

  // Counts first: the status filter is deliberately absent here, so each tab's
  // badge reflects the current search rather than the current tab.
  const grouped = await pool.query<{ status: string; n: string }>(
    `SELECT d.status, count(*)::text AS n ${joins} WHERE ${searchWhere} GROUP BY d.status`,
    [pattern],
  );

  const counts: Record<string, number> = { all: 0, queue: 0 };
  for (const status of QUEUE_STATUSES) counts[status] = 0;
  for (const row of grouped.rows) {
    const n = Number(row.n);
    if (row.status in counts) counts[row.status] = n;
    // Rows with a status outside the list still count towards "all", so the
    // total never under-reports what is in the table.
    counts.all += n;
  }
  counts.queue = counts.pending + counts.in_progress;

  const total = counts[filters.status] ?? 0;
  const perPage = filters.perPage;
  const totalPages = perPage ? Math.max(1, Math.ceil(total / perPage)) : 1;
  const page = filters.page === null ? 1 : Math.min(filters.page, totalPages);

  const params: unknown[] = [pattern];
  let statusWhere = "";
  if (filters.status === "queue") {
    statusWhere = " AND d.status IN ('pending','in_progress')";
  } else if (filters.status !== "all") {
    params.push(filters.status);
    statusWhere = ` AND d.status = $${params.length}`;
  }

  let limitClause = "";
  if (perPage) {
    params.push(perPage, (page - 1) * perPage);
    limitClause = ` LIMIT $${params.length - 1} OFFSET $${params.length}`;
  }

  const { rows } = await pool.query<QueueRow>(
    `SELECT d.*,
            u.name AS user_name, u.email AS user_email, u.phone_number AS user_phone,
            r.resident_code, r.purok AS resident_purok, r.address AS resident_address,
            nullif(btrim(concat_ws(' ', r.first_name, r.middle_name, r.last_name, r.suffix)), '')
              AS resident_name,
            cu.name AS created_by_name,
            bcd.application_type AS business_application_type, bcd.business_name,
            bcd.business_location, bcd.owner_manager, bcd.postal_address
       ${joins}
       LEFT JOIN users cu ON cu.id = d.created_by
       LEFT JOIN business_clearance_details bcd ON bcd.document_request_id = d.id
      WHERE ${searchWhere}${statusWhere}
      ORDER BY d.created_at DESC, d.id DESC${limitClause}`,
    params,
  );

  return {
    requests: rows,
    counts,
    filter: filters.status,
    pagination: { page, per_page: perPage, total, total_pages: totalPages },
  };
}
