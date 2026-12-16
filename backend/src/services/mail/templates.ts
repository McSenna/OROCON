/**
 * Resident-facing email copy.
 *
 * Pure string building: no environment, no transport, no I/O. That is what
 * keeps this module unit-testable and what keeps the copy reviewable in a diff
 * rather than hidden in a provider's template editor.
 */
import type { MailBody } from "./types.ts";

const SIGN_OFF = "Barangay 34 Oro Site, Legazpi City";

/**
 * Escapes text destined for an HTML body.
 *
 * `purpose` reaches here from the calling flow rather than from a resident, but
 * escaping it costs nothing and means no future caller can turn this template
 * into an injection point.
 */
function escapeHtml(value: string): string {
  return value
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;");
}

/**
 * A one-time code.
 *
 * Sent as text and HTML together: Brevo's deliverability is better with both,
 * and a code set large and monospaced is far easier to read off a phone than
 * one buried in a sentence. Inline styles only — no stylesheet and no remote
 * image, so nothing has to load for the code to be readable, and opening the
 * message tells no one that it was opened.
 */
export function otpEmail(code: string, purpose: string, minutes: number): MailBody {
  const safeCode = escapeHtml(code);
  const safePurpose = escapeHtml(purpose);

  return {
    subject: `Your OroConnect verification code`,
    text:
      `Your OroConnect ${purpose} code is ${code}.\n\n` +
      `It expires in ${minutes} minutes. If you did not request it, you can ignore this message — ` +
      `no change has been made to your account.\n\n` +
      SIGN_OFF,
    html:
      `<div style="margin:0;padding:24px;background:#f4f5f7;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#1f2933;">` +
      `<div style="max-width:480px;margin:0 auto;padding:32px;background:#ffffff;border-radius:12px;">` +
      `<p style="margin:0 0 8px;font-size:16px;">Your OroConnect ${safePurpose} code is</p>` +
      `<p style="margin:0 0 24px;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;` +
      `font-size:40px;font-weight:700;letter-spacing:8px;line-height:1.2;color:#0b4f6c;">${safeCode}</p>` +
      `<p style="margin:0 0 16px;font-size:15px;">It expires in ${minutes} minutes.</p>` +
      `<p style="margin:0 0 24px;font-size:14px;color:#52606d;">If you did not request it, you can ` +
      `ignore this message — no change has been made to your account.</p>` +
      `<p style="margin:0;font-size:13px;color:#7b8794;">${SIGN_OFF}</p>` +
      `</div></div>`,
  };
}

export function plainEmail(subject: string, body: string): MailBody {
  return {
    subject,
    text: `${body}\n\n${SIGN_OFF}`,
  };
}
