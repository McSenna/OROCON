import { requireOptionalNativeModule } from 'expo-modules-core';

type TemporaryCredentials = Readonly<{ access_key_id: string; secret_access_key: string; session_token: string; expires_at: number }>;
export type NativeSession = Readonly<{ attempt_id: string; session_id: string; region: string; expires_at: number; credentials: TemporaryCredentials }>;
export interface KycBackend {
  // Implement with existing authenticated PHP session + CSRF transport. No default
  // endpoint/credentials/fallback to production. Server owns attempts and results.
  create(): Promise<NativeSession>;
  assess(attempt: string): Promise<{ attempt_id: string; registration_status: 'pending'; automatic_activation: false }>;
  cancel(attempt: string): Promise<void>;
}
interface NativeKyc { capture(input: Omit<NativeSession, 'attempt_id'>): Promise<{ status: string }>; cancel(): Promise<void> }

/** No synthetic fallback in this path. A missing native SDK or server adapter is
 * an error. Native completion merely requests authoritative server assessment. */
export class NativeKycFlow {
  private consumed = false;
  private attempt: string | null = null;
  private native: NativeKyc | null = null;
  private interrupted = false;
  private capturing = false;
  get nativeCaptureActive() { return this.capturing; }
  constructor(private backend: KycBackend, private approvedDevelopmentBuild = false) {}
  async run() {
    if (!__DEV__ || !this.approvedDevelopmentBuild || this.consumed || this.interrupted) throw Error('KYC_GENUINE_CAPTURE_DISABLED');
    this.native = requireOptionalNativeModule<NativeKyc>('OroConnectKyc');
    if (!this.native) throw Error('KYC_NATIVE_BUILD_REQUIRED');
    this.consumed = true;
    try {
      const s = await this.backend.create();
      if (!s || !/^[a-f0-9]{32}$/.test(s.attempt_id)) throw Error('KYC_SESSION_UNAVAILABLE');
      this.attempt = s.attempt_id;
      if (this.interrupted) throw Error('KYC_CAPTURE_INTERRUPTED');
      if (!/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(s.session_id)
        || !/^[a-z]{2}-[a-z]+-[1-9]$/.test(s.region) || !Number.isSafeInteger(s.expires_at)
        || s.expires_at <= Date.now() / 1000 || s.expires_at > Date.now() / 1000 + 180 || !s.credentials)
        throw Error('KYC_SESSION_UNAVAILABLE');
      this.capturing = true;
      let result: { status: string };
      try { result = await this.native.capture({ session_id: s.session_id, region: s.region, expires_at: s.expires_at, credentials: s.credentials }); }
      finally { this.capturing = false; }
      if (this.interrupted || result.status !== 'capture_complete') throw Error('KYC_CAPTURE_NOT_COMPLETE');
      const view = await this.backend.assess(s.attempt_id);
      if (view.attempt_id !== s.attempt_id || view.registration_status !== 'pending' || view.automatic_activation !== false)
        throw Error('KYC_SERVER_RESULT_UNAVAILABLE');
      return view;
    } catch {
      if (this.attempt) { try { await this.backend.cancel(this.attempt); } catch { /* Unknown server outcome stays pending; no retry. */ } }
      throw Error('KYC_PENDING_RECONCILIATION_REQUIRED');
    } finally { this.capturing = false; this.attempt = null; this.native = null; }
  }
  async cancel() {
    this.interrupted = true;
    try { await this.native?.cancel(); } catch { /* No capture success inferred. */ }
  }
}
