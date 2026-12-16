/**
 * Complaint management.
 *
 * Lifecycle: received -> under_review -> in_progress -> resolved -> closed.
 * `pending` and `rejected` are legacy statuses: rows written by the previous
 * system still carry them, so they are accepted as a starting point and can
 * move forward, but nothing new is created in those states.
 */
import { COMPLAINT_TRANSITIONS, type ComplaintStatus } from "../config/constants.ts";
import { withTransaction } from "../database/transaction.ts";
import { conflict, forbidden, notFound, validationFailed } from "../errors/AppError.ts";
import * as audit from "../repositories/auditRepository.ts";
import * as complaints from "../repositories/complaintRepository.ts";
import * as residents from "../repositories/residentRepository.ts";
import type { AuthenticatedUser, ComplaintRow } from "../types/models.ts";
import { notifyUser } from "./notificationService.ts";

export function canTransition(from: ComplaintStatus, to: ComplaintStatus): boolean {
  if (from === to) return true;
  return COMPLAINT_TRANSITIONS[from]?.includes(to) ?? false;
}

export async function createComplaint(input: {
  actor: AuthenticatedUser;
  category: string;
  subject: string | null;
  complaintText: string;
}): Promise<ComplaintRow> {
  return withTransaction(async (client) => {
    const residentId = await residents.findResidentIdForUser(input.actor.id, client);

    const complaint = await complaints.insertComplaint(client, {
      userId: input.actor.id,
      residentId,
      requestSource: "online",
      createdBy: input.actor.id,
      category: input.category,
      subject: input.subject,
      complaintText: input.complaintText,
      image: null,
    });

    await audit.recordAudit(client, "complaint_created", input.actor.id, input.actor.id, {
      complaint_id: complaint.id,
      category: input.category,
    });
    await notifyUser(client, input.actor.id, "Complaint received",
      `Your complaint "${input.subject ?? input.category}" has been received and will be reviewed.`);

    return complaint;
  });
}

/** Walk-in complaint recorded at the counter for a resident. */
export async function createWalkInComplaint(input: {
  actor: AuthenticatedUser;
  userId: number;
  category: string;
  subject: string | null;
  complaintText: string;
}): Promise<ComplaintRow> {
  return withTransaction(async (client) => {
    const residentId = await residents.findResidentIdForUser(input.userId, client);
    const complaint = await complaints.insertComplaint(client, {
      userId: input.userId,
      residentId,
      requestSource: "walk_in",
      createdBy: input.actor.id,
      category: input.category,
      subject: input.subject,
      complaintText: input.complaintText,
      image: null,
    });
    await audit.recordAudit(client, "complaint_created", input.actor.id, input.userId, {
      complaint_id: complaint.id,
      request_source: "walk_in",
    });
    return complaint;
  });
}

export async function getResidentComplaints(userId: number) {
  return complaints.listByUser(userId);
}

export async function getComplaintDetails(id: number, caller: AuthenticatedUser): Promise<ComplaintRow> {
  const complaint = await complaints.findById(id);
  if (!complaint) throw notFound("Complaint not found.");
  // Ownership check: a resident sees only their own complaint.
  if (caller.role !== "admin" && complaint.user_id !== caller.id) {
    throw forbidden("You can only view your own complaints.");
  }
  return complaint;
}

/** Records the barangay's reply and moves the complaint under review. */
export async function respondToComplaint(input: {
  actor: AuthenticatedUser;
  complaintId: number;
  response: string;
  expectedStatus: ComplaintStatus;
}): Promise<ComplaintRow> {
  return withTransaction(async (client) => {
    const row = await complaints.findByIdForUpdate(client, input.complaintId);
    if (!row) throw notFound("Complaint not found.");
    if (row.status === "closed") throw conflict("That complaint is closed.");
    if (row.status !== input.expectedStatus) {
      throw conflict("This complaint changed since you reviewed it. Reload before responding.");
    }

    // Responding to a brand-new complaint also advances it out of the inbox.
    const nextStatus =
      row.status === "received" || row.status === "pending" ? "under_review" : row.status;

    const updated = await complaints.updateComplaint(client, input.complaintId, row.status, {
      status: nextStatus,
      response: input.response,
    });
    if (!updated) throw conflict("This complaint changed while the response was being saved.");

    await audit.recordAudit(client, "complaint_responded", input.actor.id, row.user_id, {
      complaint_id: input.complaintId,
      previous_status: row.status,
      new_status: nextStatus,
    });
    await notifyUser(client, row.user_id, "Response to your complaint",
      `The barangay has responded to "${row.subject ?? row.category}": ${input.response}`);

    return updated;
  });
}

export async function updateComplaintStatus(input: {
  actor: AuthenticatedUser;
  complaintId: number;
  nextStatus: ComplaintStatus;
  expectedStatus: ComplaintStatus;
  resolution?: string | null;
  closureReason?: string | null;
}): Promise<{ complaint: ComplaintRow; replayed: boolean }> {
  const { actor, complaintId, nextStatus, expectedStatus } = input;

  if (nextStatus === "resolved" && !input.resolution?.trim()) {
    throw validationFailed("Describe how the complaint was resolved.", {
      resolution: ["A resolution is required."],
    });
  }
  if (nextStatus === "closed" && !input.closureReason?.trim()) {
    throw validationFailed("A closure reason is required.", {
      closure_reason: ["A closure reason is required."],
    });
  }

  return withTransaction(async (client) => {
    const row = await complaints.findByIdForUpdate(client, complaintId);
    if (!row) throw notFound("Complaint not found.");

    if (row.status === nextStatus) return { complaint: row, replayed: true };
    if (row.status !== expectedStatus) {
      throw conflict("This complaint changed since you reviewed it. Reload before deciding.");
    }
    if (!canTransition(row.status, nextStatus)) {
      throw validationFailed(`A complaint cannot move from ${row.status} to ${nextStatus}.`);
    }

    const updated = await complaints.updateComplaint(client, complaintId, expectedStatus, {
      status: nextStatus,
      resolution: input.resolution ?? null,
      closureReason: input.closureReason?.slice(0, 32) ?? null,
    });
    if (!updated) throw conflict("This complaint changed while the update was being processed.");

    await audit.recordAudit(client, "complaint_status_changed", actor.id, row.user_id, {
      complaint_id: complaintId,
      previous_status: row.status,
      new_status: nextStatus,
    });
    await notifyUser(client, row.user_id, `Complaint ${nextStatus.replace(/_/g, " ")}`,
      nextStatus === "resolved"
        ? `Your complaint "${row.subject ?? row.category}" has been resolved: ${input.resolution}`
        : `Your complaint "${row.subject ?? row.category}" is now ${nextStatus.replace(/_/g, " ")}.`);

    return { complaint: updated, replayed: false };
  });
}

/** Attaches evidence the resident uploaded to their own complaint. */
export async function attachComplaintEvidence(input: {
  actor: AuthenticatedUser;
  complaintId: number;
  objectKey: string;
}): Promise<void> {
  await withTransaction(async (client) => {
    const row = await complaints.findByIdForUpdate(client, input.complaintId);
    if (!row) throw notFound("Complaint not found.");
    if (row.user_id !== input.actor.id && input.actor.role !== "admin") {
      throw forbidden("You can only add evidence to your own complaint.");
    }
    if (row.status === "closed" || row.status === "resolved") {
      throw conflict("Evidence cannot be added to a complaint that is already resolved or closed.");
    }
    await complaints.setImage(client, input.complaintId, input.objectKey);
    await audit.recordAudit(client, "complaint_evidence_uploaded", input.actor.id, row.user_id, {
      complaint_id: input.complaintId,
    });
  });
}

export async function listComplaints(filters: Parameters<typeof complaints.listComplaints>[0]) {
  return complaints.listComplaints(filters);
}

export async function getComplaintStatistics() {
  return complaints.complaintStatistics();
}
