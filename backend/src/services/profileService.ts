/**
 * A resident's own account: their profile, their photo, their contact details.
 *
 * Identity fields are not editable here. A resident may correct how to reach
 * them; changing the name on an official record is a review decision, not a
 * profile edit, and goes through the enrichment workflow instead.
 */
import { withTransaction } from "../database/transaction.ts";
import { badRequest, notFound, validationFailed } from "../errors/AppError.ts";
import * as audit from "../repositories/auditRepository.ts";
import * as residents from "../repositories/residentRepository.ts";
import * as users from "../repositories/userRepository.ts";
import * as storage from "./storageService.ts";
import { displayName } from "./residentMatchingService.ts";
import type { AuthenticatedUser } from "../types/models.ts";

const MAX_NAME = 120;
const CONTROL_CHARS = /[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/;

/**
 * Everything the signed-in account needs to render its own screens: who they
 * are, what state the account is in, and whether a masterlist record is linked.
 */
export async function getProfile(user: AuthenticatedUser) {
  const row = await users.findById(user.id);
  if (!row) throw notFound("Account not found.");

  const resident = await residents.findByUserId(user.id);
  return {
    user: users.toPublicUser(row),
    resident: resident
      ? {
          id: resident.id,
          display_name: displayName(resident),
          purok: resident.purok,
          address: resident.address,
          house_no: resident.house_no,
          masterlist_status: resident.masterlist_status,
          verification_status: resident.verification_status,
        }
      : null,
    has_profile_photo: row.profile_photo !== null,
  };
}

/**
 * Updates the contact details a resident is allowed to maintain themselves.
 *
 * The display name on the account is editable; the four official names on the
 * masterlist record are not touched by this.
 */
export async function updateProfile(input: {
  actor: AuthenticatedUser;
  payload: { name?: unknown; phone_number?: unknown };
}) {
  const errors: Record<string, string> = {};
  let name: string | undefined;
  let phone: string | undefined;

  if (input.payload.name !== undefined) {
    if (typeof input.payload.name !== "string") {
      errors.name = "Enter a valid name.";
    } else {
      name = input.payload.name.trim().replace(/[\p{Z}\s]+/gu, " ");
      if (name === "" || [...name].length > MAX_NAME || CONTROL_CHARS.test(name)) {
        errors.name = `Enter a name of at most ${MAX_NAME} characters.`;
      }
    }
  }

  if (input.payload.phone_number !== undefined) {
    if (typeof input.payload.phone_number !== "string") {
      errors.phone_number = "Enter a valid mobile number.";
    } else {
      const digits = input.payload.phone_number.replace(/\D+/g, "");
      // Philippine mobile numbers, in the two forms residents actually type.
      if (!/^(09\d{9}|639\d{9})$/.test(digits)) {
        errors.phone_number = "Enter a mobile number like 09171234567.";
      } else {
        phone = digits;
      }
    }
  }

  if (name === undefined && phone === undefined && Object.keys(errors).length === 0) {
    errors._form = "Supply at least one field to update.";
  }
  if (Object.keys(errors).length > 0) {
    throw validationFailed("Please correct the highlighted fields.", errors);
  }

  const updated = await withTransaction(async (client) => {
    const row = await users.updateProfile(input.actor.id, { name, phoneNumber: phone }, client);
    if (!row) throw notFound("Account not found.");
    await audit.recordAudit(client, "profile_updated", input.actor.id, input.actor.id, {
      fields: [name !== undefined ? "name" : null, phone !== undefined ? "phone_number" : null].filter(
        Boolean,
      ),
    });
    return row;
  });

  return { user: users.toPublicUser(updated) };
}

/**
 * Stores a new profile photo.
 *
 * The previous object is deleted only after the row points at the new one, so
 * a failure never leaves the account pointing at a file that is gone.
 */
export async function setProfilePhoto(input: {
  actor: AuthenticatedUser;
  bytes: Uint8Array;
}): Promise<{ has_profile_photo: true }> {
  const stored = await storage.putImage({
    namespace: storage.NAMESPACES.profilePhoto,
    scope: input.actor.id,
    bytes: input.bytes,
  });

  const previous = await withTransaction(async (client) => {
    const row = await users.findByIdForUpdate(input.actor.id, client);
    if (!row) throw notFound("Account not found.");
    await users.setProfilePhoto(input.actor.id, stored.key, client);
    await audit.recordAudit(client, "profile_photo_updated", input.actor.id, input.actor.id, {
      sha256: stored.sha256,
    });
    return row.profile_photo;
  });

  if (previous && previous !== stored.key) {
    try {
      await storage.deleteObject(previous, storage.NAMESPACES.profilePhoto);
    } catch {
      // The new photo is live and recorded. A leftover old object is a storage
      // tidiness matter, not a reason to fail the resident's upload.
    }
  }

  return { has_profile_photo: true };
}

export async function removeProfilePhoto(actor: AuthenticatedUser): Promise<{ has_profile_photo: false }> {
  const previous = await withTransaction(async (client) => {
    const row = await users.findByIdForUpdate(actor.id, client);
    if (!row) throw notFound("Account not found.");
    if (!row.profile_photo) return null;
    await users.setProfilePhoto(actor.id, null, client);
    await audit.recordAudit(client, "profile_photo_removed", actor.id, actor.id, {});
    return row.profile_photo;
  });

  if (previous) {
    try {
      await storage.deleteObject(previous, storage.NAMESPACES.profilePhoto);
    } catch {
      // The reference is already gone from the account; the object is orphaned
      // at worst, and no request can reach it.
    }
  }

  return { has_profile_photo: false };
}

/**
 * Reads a profile photo for an authorized caller.
 *
 * `targetUserId` is checked by the route: a resident reads only their own, an
 * administrator may read any. The bytes are streamed from private storage.
 */
export async function readProfilePhoto(targetUserId: number) {
  const row = await users.findById(targetUserId);
  if (!row) throw notFound("Account not found.");
  if (!row.profile_photo) throw notFound("No profile photo has been uploaded.");
  if (!row.profile_photo.startsWith(`${storage.NAMESPACES.profilePhoto}/`)) {
    // A stored value that is not a storage key cannot be served; refuse rather
    // than attempting to read an arbitrary path.
    throw badRequest("That profile photo reference is not valid.");
  }
  return storage.readObject(row.profile_photo, storage.NAMESPACES.profilePhoto);
}
