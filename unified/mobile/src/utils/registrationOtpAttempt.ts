export type RegistrationOtpBinding = {
  registration_challenge_id: string;
  registration_attempt_id: string;
};

export type RegistrationOtpIssue = RegistrationOtpBinding & {
  expires_in: number;
  retry_after?: number;
};

/** Memory only: restored login cookies and app restarts never restore proof. */
export class RegistrationOtpAttempt {
  binding: RegistrationOtpBinding | null = null;
  generation = 0;
  private email = '';
  private verified = false;
  private expiresAt = 0;
  /** Server accepts a verified proof for 30 minutes; keep a one-minute margin. */
  static readonly VERIFIED_WINDOW_MS = 29 * 60 * 1000;
  private verifiedUntil = 0;

  reset() {
    this.generation++;
    this.binding = null;
    this.email = '';
    this.verified = false;
    this.expiresAt = 0;
    this.verifiedUntil = 0;
  }

  begin(email: string): number {
    const normalized = email.trim().toLowerCase();
    const binding = normalized === this.email ? this.binding : null;
    const expiresAt = binding ? this.expiresAt : 0;
    this.reset();
    this.email = normalized;
    // Resend may fail before issuance (e.g. 429 or network loss). Keep the
    // previous credential until replaced, but require verification again.
    this.binding = binding;
    this.expiresAt = expiresAt;
    return this.generation;
  }

  accept(generation: number, data: RegistrationOtpIssue, startedAt: number): boolean {
    if (generation !== this.generation || !data
      || typeof data.registration_challenge_id !== 'string'
      || typeof data.registration_attempt_id !== 'string'
      || !/^[1-9][0-9]{0,19}$/.test(data.registration_challenge_id)
      || !/^[a-f0-9]{64}$/.test(data.registration_attempt_id)
      || !Number.isFinite(data.expires_in) || data.expires_in <= 0) return false;
    this.binding = {
      registration_challenge_id: data.registration_challenge_id,
      registration_attempt_id: data.registration_attempt_id,
    };
    // Starting at request time is conservative if delivery is slow.
    this.expiresAt = startedAt + data.expires_in * 1000;
    return true;
  }

  verify(generation: number, now = Date.now()) {
    if (generation === this.generation && this.binding && now < this.expiresAt) {
      this.verified = true;
      this.verifiedUntil = now + RegistrationOtpAttempt.VERIFIED_WINDOW_MS;
    }
  }

  /** Code entry is allowed only for the email the current code was sent to. */
  canVerify(email: string, now = Date.now()): boolean {
    return this.binding !== null && !this.verified && now < this.expiresAt
      && email.trim().toLowerCase() === this.email;
  }

  /** A verified proof covers only the exact (normalized) email it was issued for. */
  canSubmit(email: string, now = Date.now()): boolean {
    return this.binding !== null && this.verified && now < this.verifiedUntil
      && email.trim().toLowerCase() === this.email;
  }
}
