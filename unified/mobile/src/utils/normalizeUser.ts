/**
 * OROCONNECT — PHP/JSON often returns numeric ids as strings; coerce for storage + API calls.
 */

import type { User, UserRole, VerificationStatus } from '@/src/types/user';

function isUserRole(v: unknown): v is UserRole {
  return v === 'admin' || v === 'staff' || v === 'resident';
}

/** Turn a login/register JSON user into a strict `User`, or null if invalid. */
export function normalizeUser(raw: unknown): User | null {
  if (!raw || typeof raw !== 'object') return null;
  const o = raw as Record<string, unknown>;
  const id = typeof o.id === 'number' && Number.isFinite(o.id) ? o.id : Number(o.id);
  if (!Number.isFinite(id) || id < 1) return null;

  const name = typeof o.name === 'string' ? o.name.trim() : '';
  const email = typeof o.email === 'string' ? o.email.trim() : '';
  if (!name || !email) return null;

  const role: UserRole = isUserRole(o.role) ? o.role : 'resident';

  const user: User = { id, name, email, role };
  if (typeof o.created_at === 'string') user.created_at = o.created_at;
  if (typeof o.phone_number === 'string') user.phone_number = o.phone_number;
  const vs = o.verification_status;
  if (vs === 'unverified' || vs === 'pending' || vs === 'verified' || vs === 'rejected' || vs === 'suspended') {
    user.verification_status = vs as VerificationStatus;
  }
  const caps = o.service_capabilities as Record<string, unknown> | undefined;
  if (caps && typeof caps === 'object' && typeof caps.document_requests === 'boolean'
    && typeof caps.appointments === 'boolean' && typeof caps.complaints === 'boolean'
    && ['full', 'name_only', 'restricted', 'unavailable'].includes(String(caps.identity_assurance))) {
    user.service_capabilities = {
      document_requests: caps.document_requests, appointments: caps.appointments, complaints: caps.complaints,
      identity_assurance: caps.identity_assurance as NonNullable<User['service_capabilities']>['identity_assurance'],
    };
  }
  if (typeof o.verification_updated_at === 'string' || o.verification_updated_at === null) {
    user.verification_updated_at = o.verification_updated_at as string | null;
  }
  if (typeof o.verification_notes === 'string' || o.verification_notes === null) {
    user.verification_notes = o.verification_notes as string | null;
  }
  if (typeof o.profile_photo === 'string') {
    user.profile_photo = o.profile_photo;
  } else if (o.profile_photo === null) {
    user.profile_photo = null;
  }
  return user;
}
