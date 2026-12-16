/**
 * The masterlist: the barangay's official record of its residents.
 *
 * Reads are administrator-only except a resident's view of their own record.
 * Every write carries the revision the administrator reviewed, so a stale
 * screen cannot overwrite somebody else's correction.
 */
import type { Context } from "hono";
import { assertCanAccessUser, type AppEnv } from "../../middleware/auth.ts";
import {
  paginationSchema,
  parseBody,
  parseIdParam,
  parseQuery,
  toLimitOffset,
  z,
} from "../../middleware/validate.ts";
import * as residentRepo from "../../repositories/residentRepository.ts";
import * as residents from "../../services/residentService.ts";
import { created, ok } from "../respond.ts";

const listQuerySchema = paginationSchema.extend({
  search: z.string().trim().max(120).optional(),
  masterlist_status: z.enum(residents.MASTERLIST_STATUSES).optional(),
  verification_status: z.enum(["pending", "verified", "rejected"]).optional(),
  linked: z.enum(["true", "false"]).optional(),
  include_demo: z.enum(["true", "false"]).optional(),
});

export async function getAllResidents(c: Context<AppEnv>) {
  const query = parseQuery(c, listQuerySchema);
  const { limit, offset } = toLimitOffset(query);
  const result = await residents.listMasterlist({
    search: query.search,
    masterlistStatus: query.masterlist_status,
    verificationStatus: query.verification_status,
    linked: query.linked === undefined ? undefined : query.linked === "true",
    includeDemo: query.include_demo === "true",
    limit,
    offset,
  });
  return ok(c, result, "Residents loaded.");
}

export async function getResident(c: Context<AppEnv>) {
  const result = await residents.getResident(parseIdParam(c));
  return ok(c, result, "Resident loaded.");
}

/**
 * A resident's own masterlist record.
 *
 * The legacy clients call this with the account id in the path; an
 * administrator may read any, a resident only their own.
 */
export async function getResidentProfile(c: Context<AppEnv>) {
  const user = c.get("user");
  const pathId = c.req.param("id");

  if (pathId !== undefined && Number(pathId) !== user.id) {
    assertCanAccessUser(user, Number(pathId));
    const linked = await residentRepo.findByUserId(Number(pathId));
    if (linked) {
      const result = await residents.getResident(linked.id);
      return ok(c, result, "Resident profile loaded.");
    }
    return ok(c, { resident: null, display_name: null }, "No masterlist record is linked.");
  }

  const result = await residents.getOwnProfile(user);
  return ok(c, result, "Resident profile loaded.");
}

const createSchema = z
  .object({
    allow_duplicate: z.boolean().optional(),
    duplicate_reason: z.enum(residents.DUPLICATE_REASONS).nullable().optional(),
  })
  // Field-level validation lives in the service, which owns the official
  // record's rules; anything unexpected is rejected there by name.
  .passthrough();

export async function createResident(c: Context<AppEnv>) {
  const body = await parseBody(c, createSchema);
  const { allow_duplicate, duplicate_reason, ...payload } = body as Record<string, unknown> & {
    allow_duplicate?: boolean;
    duplicate_reason?: string | null;
  };

  const result = await residents.createResidentRecord({
    actor: c.get("user"),
    payload,
    allowDuplicate: allow_duplicate,
    duplicateReason: duplicate_reason ?? null,
  });

  if (!result.created) {
    // Not an error the administrator did anything wrong: it is a warning that
    // an identical four-field name already exists, with the record to review.
    return c.json(
      {
        success: false,
        message:
          "An identical four-field name already exists. Review the record before adding a namesake.",
        data: {
          duplicate_warning: true,
          candidate: result.candidate,
          candidate_count: result.candidate_count,
        },
      },
      409,
    );
  }

  return created(
    c,
    { resident: residents.presentResident(result.resident) },
    "Resident added to the masterlist.",
  );
}

const updateSchema = z
  .object({
    id: z.coerce.number().int().positive(),
    update_token: z.string().trim().regex(/^[a-f0-9]{64}$/, "Reload the resident before saving."),
  })
  .passthrough();

export async function updateResident(c: Context<AppEnv>) {
  const body = await parseBody(c, updateSchema);
  const { id, update_token, ...payload } = body as Record<string, unknown> & {
    id: number;
    update_token: string;
  };

  const row = await residents.updateResidentProfile({
    actor: c.get("user"),
    residentId: id,
    updateToken: update_token,
    payload,
  });
  return ok(c, { resident: residents.presentResident(row) }, "Resident updated.");
}

const statusSchema = z.object({
  id: z.coerce.number().int().positive(),
  update_token: z.string().trim().regex(/^[a-f0-9]{64}$/, "Reload the resident before saving."),
  masterlist_status: z.enum(residents.MASTERLIST_STATUSES),
  reason: z.string().trim().min(1).max(1000),
});

export async function changeStatus(c: Context<AppEnv>) {
  const body = await parseBody(c, statusSchema);
  const row = await residents.changeMasterlistStatus({
    actor: c.get("user"),
    residentId: body.id,
    updateToken: body.update_token,
    status: body.masterlist_status,
    reason: body.reason,
  });
  return ok(c, { resident: residents.presentResident(row) }, "Resident status updated.");
}

// -- Enrichment proposals ------------------------------------------------------

export async function getEnrichmentProposals(c: Context<AppEnv>) {
  return ok(c, await residents.listEnrichmentProposals(), "Enrichment proposals loaded.");
}

const decisionSchema = z.object({
  proposal_id: z.string().trim().regex(/^[0-9]+$/, "Enter a valid proposal id."),
  reason: z.string().trim().max(1000).nullable().optional(),
});

export async function approveEnrichment(c: Context<AppEnv>) {
  const body = await parseBody(c, decisionSchema);
  const result = await residents.decideEnrichmentProposal({
    actor: c.get("user"),
    proposalId: body.proposal_id,
    decision: "approve",
    reason: body.reason ?? null,
  });
  return ok(c, result, "Correction applied to the official record.");
}

export async function rejectEnrichment(c: Context<AppEnv>) {
  const body = await parseBody(c, decisionSchema);
  const result = await residents.decideEnrichmentProposal({
    actor: c.get("user"),
    proposalId: body.proposal_id,
    decision: "reject",
    reason: body.reason ?? null,
  });
  return ok(c, result, "Correction rejected.");
}

// -- Export ----------------------------------------------------------------------

const exportQuerySchema = z.object({
  include_inactive: z.enum(["true", "false"]).optional(),
});

/**
 * Downloads the masterlist as CSV.
 *
 * This takes personal data out of the system, so the export excludes
 * demonstration identities, carries no credentials or biometric evidence, and
 * is recorded in the audit trail with the row count.
 */
export async function exportMasterlist(c: Context<AppEnv>) {
  const query = parseQuery(c, exportQuerySchema);
  const result = await residents.exportMasterlist(c.get("user"), {
    includeInactive: query.include_inactive === "true",
  });

  return c.body(result.csv, 200, {
    "Content-Type": "text/csv; charset=utf-8",
    "Content-Disposition": `attachment; filename="${result.filename}"`,
    "Cache-Control": "private, no-store, max-age=0",
    "X-Content-Type-Options": "nosniff",
    "X-Oroconnect-Row-Count": String(result.rowCount),
  });
}
