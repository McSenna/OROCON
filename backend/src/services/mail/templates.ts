/**
 * Resident-facing email copy.
 *
 * Pure string building: no environment, no transport, no I/O. That is what
 * keeps this module unit-testable and what keeps the copy reviewable in a diff
 * rather than hidden in a provider's template editor.
 */
import type { MailBody } from "./types.ts";

export function otpEmail(code: string, purpose: string, minutes: number): MailBody {
  return {
    subject: `Your OroConnect verification code`,
    text:
      `Your OroConnect ${purpose} code is ${code}.\n\n` +
      `It expires in ${minutes} minutes. If you did not request it, you can ignore this message — ` +
      `no change has been made to your account.\n\n` +
      `Barangay 34 Oro Site, Legazpi City`,
  };
}

export function plainEmail(subject: string, body: string): MailBody {
  return {
    subject,
    text: `${body}\n\nBarangay 34 Oro Site, Legazpi City`,
  };
}
