import { registrationRuntimeAllowed, officialRegistrationEnabled, OFFICIAL_REGISTRATION_API } from '../../config/registrationRelease';
import type { KycBackend, NativeSession } from './nativeProvider';
import type { LocalCaptureBackend, LocalCaptureSession } from './localCaptureFlow';
import { validateImage } from '../registrationIntake/captureImagePolicy';
import { localExpoGoApiBase } from '../../config/localExpoGo';
export const KYC_BASE = 'http://127.0.0.1:33939/api/index.php/registration/kyc/';
const ORIGIN = 'http://127.0.0.1:33961';
type Fetcher = (url: string, init?: RequestInit) => Promise<Response>;
export type KycPolicy = { intake_id: string; synthetic_only: boolean; automatic_activation: false; capture_mode?: 'local_advisory';
  notices: Record<'facial_capture' | 'facial_processing', { version: string; sha256: string; body?: string }> };
export type KycView = { attempt_id: string; state: string; registration_status: 'pending' | 'verified'; automatic_activation: boolean;
  synthetic_only: boolean; biometric_verified: boolean; expires_at: number; approval_mode?: 'synthetic' | 'genuine';
  approval_receipt_sha256?: string; requires_fresh_login?: boolean };
export type KycEndpoint = { apiBase: string; genuineDevelopmentApproved: boolean; officialRelease?: boolean };
const id = (v: unknown): v is string => typeof v === 'string' && /^[a-f0-9]{32}$/.test(v);

/** Cookie/CSRF development transport. No production fallback or automatic replay.
 * Fixed loopback is suitable for unit HTTP tests/approved adb reverse only; it
 * is NOT a real-device connectivity or public deployment claim. */
export class KycClient {
  private csrf = ''; private policyValue: KycPolicy | null = null; private attempt: string | null = null; private localNonce = '';
  private retired = false; private busy = false; private controllers = new Set<AbortController>(); private sequence = 0;
  private readonly base: string; private readonly origin: string;
  private readonly fictionalLanOnly: boolean;
  constructor(enabled: boolean, private readonly request: Fetcher = (url, init) => fetch(url, init), endpoint?: KycEndpoint) {
    if (!registrationRuntimeAllowed() || !enabled) throw Error('KYC_DEVELOPMENT_DISABLED');
    this.base = KYC_BASE; this.origin = ORIGIN;
    const local = localExpoGoApiBase(); this.fictionalLanOnly = local !== null;
    if (local) {
      if (endpoint) throw Error('KYC_LOCAL_FICTIONAL_ENDPOINT_CONFLICT');
      this.base = local + '/registration/kyc/'; this.origin = new URL(local).origin;
    }
    if (endpoint) {
      if (endpoint.officialRelease === true) {
        if (!officialRegistrationEnabled() || endpoint.apiBase !== OFFICIAL_REGISTRATION_API + '/registration/kyc/') throw Error('KYC_OFFICIAL_RELEASE_REQUIRED');
        this.base = endpoint.apiBase; this.origin = new URL(endpoint.apiBase).origin; return;
      }
      const url = new URL(endpoint.apiBase);
      if (endpoint.genuineDevelopmentApproved !== true || url.protocol !== 'https:' || url.username || url.password || url.search || url.hash
        || !url.pathname.endsWith('/kyc/') || !url.hostname.includes('.') || /^[\d.]+$/.test(url.hostname)
        || url.hostname === 'oroconnect.tech' || /(?:^|\.)(?:localhost|local|test|invalid|example)$/.test(url.hostname)
        || /(?:^|\.)example\.(?:com|org|net)$/.test(url.hostname)) throw Error('KYC_APPROVED_HTTPS_ENDPOINT_REQUIRED');
      this.base = url.href; this.origin = url.origin;
    }
  }
  private async call(path: string, body?: object, multipart = false): Promise<Record<string, unknown>> {
    if (this.retired) throw Error('KYC_INTERRUPTED_RECONCILE');
    const c = new AbortController(); this.controllers.add(c); let timer: ReturnType<typeof setTimeout>;
    const timeout = new Promise<never>((_, reject) => { timer = setTimeout(() => { c.abort(); reject(Error('KYC_TIMEOUT_RECONCILE')); }, path === 'assess' || path === 'local-capture' ? 60000 : 25000); });
    try {
      return await Promise.race([timeout, (async () => {
        const response = await this.request(this.base + path, { method: body ? 'POST' : 'GET', credentials: 'include', redirect: 'error', cache: 'no-store', signal: c.signal,
          headers: { Origin: this.origin, ...(body ? { ...(!multipart ? { 'Content-Type': 'application/json' } : {}), 'X-CSRF-Token': this.csrf } : {}) }, body: body ? multipart ? body as BodyInit : JSON.stringify(body) : undefined });
        const text = await response.text(); if (this.retired || text.length > 65536) throw Error('KYC_RESPONSE_UNAVAILABLE');
        const v = JSON.parse(text); if (!response.ok || v.success !== true || !v.data || typeof v.data !== 'object') throw Error('KYC_STEP_DENIED_RECONCILE');
        return v.data as Record<string, unknown>;
      })()]);
    } catch { throw Error('KYC_STEP_UNCONFIRMED_RECONCILE'); }
    finally { clearTimeout(timer!); this.controllers.delete(c); }
  }
  private async exclusive<T>(work: () => Promise<T>) { if (this.busy || this.retired) throw Error('KYC_BUSY_OR_INTERRUPTED'); this.busy = true; try { return await work(); } finally { this.busy = false; } }
  private async token() { const v = await this.call('csrf-token'); if (typeof v.csrf_token !== 'string' || !/^[a-f0-9]{64}$/.test(v.csrf_token)) throw Error('KYC_SECURITY_UNAVAILABLE'); this.csrf = v.csrf_token; }
  login(email: string, password: string) { return this.exclusive(async () => { await this.token(); const v = await this.call('login', { email, password }); if (v.scope !== 'registration_kyc_only' || v.registration_status !== 'pending' || !id(v.intake_id)) throw Error('KYC_SCOPE_UNAVAILABLE'); await this.token(); return v; }); }
  policy() { return this.exclusive(async () => {
    const v = await this.call('policy') as unknown as KycPolicy;
    if (!id(v.intake_id) || typeof v.synthetic_only !== 'boolean' || v.automatic_activation !== false) throw Error('KYC_POLICY_UNAVAILABLE');
    if (this.fictionalLanOnly && v.synthetic_only !== true) throw Error('KYC_LOCAL_SYNTHETIC_POLICY_REQUIRED');
    for (const p of ['facial_capture', 'facial_processing'] as const) { const n = v.notices?.[p]; if (!n || typeof n.version !== 'string' || !n.version || !/^[a-f0-9]{64}$/.test(n.sha256) || typeof n.body !== 'string' || !n.body) throw Error('KYC_NOTICE_UNAVAILABLE'); }
    this.policyValue = v; return v;
  }); }
  begin(capture: boolean, processing: boolean) { return this.exclusive(async () => {
    if (!capture || !processing || !this.policyValue || this.attempt) throw Error('KYC_EXPLICIT_CONSENTS_REQUIRED');
    const consents = Object.fromEntries((['facial_capture', 'facial_processing'] as const).map(p => { const n = this.policyValue!.notices[p]; return [p, { notice_version: n.version, notice_sha256: n.sha256, accepted: true }]; }));
    const request_id = Date.now().toString(16).padStart(16, '0') + (++this.sequence).toString(16).padStart(16, '0');
    const raw = await this.call('begin', { request_id, consents });
    const v = this.view(raw); this.attempt = v.attempt_id;
    if (this.policyValue.capture_mode === 'local_advisory') {
      if (typeof raw.challenge_nonce !== 'string' || !/^[a-f0-9]{64}$/.test(raw.challenge_nonce)) throw Error('LOCAL_NONCE_REQUIRED');
      this.localNonce = raw.challenge_nonce;
    }
    return v;
  }); }
  private view(v: Record<string, unknown>): KycView {
    const pending = v.registration_status === 'pending' && v.automatic_activation === false;
    const verified = v.registration_status === 'verified' && v.automatic_activation === true && v.requires_fresh_login === true
      && typeof v.approval_receipt_sha256 === 'string' && /^[a-f0-9]{64}$/.test(v.approval_receipt_sha256)
      && (v.synthetic_only === true ? v.approval_mode === 'synthetic' && v.biometric_verified === false
        : v.synthetic_only === false && v.approval_mode === 'genuine' && v.biometric_verified === true && v.state === 'assessment_complete');
    if (!id(v.attempt_id) || typeof v.state !== 'string' || (!pending && !verified) || typeof v.synthetic_only !== 'boolean' || typeof v.biometric_verified !== 'boolean'
      || v.synthetic_only && v.biometric_verified || this.policyValue && v.synthetic_only !== this.policyValue.synthetic_only
      || this.attempt && v.attempt_id !== this.attempt) throw Error('KYC_UNTRUSTED_STATUS');
    return v as unknown as KycView;
  }
  status() { return this.exclusive(async () => { if (!this.attempt) throw Error('KYC_ATTEMPT_REQUIRED'); return this.view(await this.call('status/' + this.attempt)); }); }
  current() { return this.exclusive(async () => { const v = await this.call('current'); if (v.attempt === null) return null;
    const view = this.view(v.attempt as Record<string, unknown>); this.attempt = view.attempt_id; return view; }); }
  syntheticAssessment() { return this.exclusive(async () => {
    if (this.policyValue?.synthetic_only !== true || this.policyValue.capture_mode === 'local_advisory' || !this.attempt) throw Error('KYC_SYNTHETIC_MODE_REQUIRED');
    const s = await this.call('session', { attempt_id: this.attempt }); if (s.capture_mode !== 'synthetic' || s.credentials !== null) throw Error('KYC_MODE_MISMATCH');
    const view = this.view(await this.call('assess', { attempt_id: this.attempt })); if (view.automatic_activation) this.retire(); return view;
  }); }
  localBackend(authorized: boolean): LocalCaptureBackend {
    if (!authorized || this.policyValue?.capture_mode !== 'local_advisory' || !this.attempt || !this.localNonce
      || this.policyValue.synthetic_only !== true && !officialRegistrationEnabled()) throw Error('LOCAL_CAPTURE_NOT_ADMITTED');
    const attempt = this.attempt, nonce = this.localNonce, syntheticOnly = this.policyValue.synthetic_only;
    return {
      begin: () => this.exclusive(async () => {
        const v = await this.call('local-session', { attempt_id: attempt });
        if (v.attempt_id !== attempt || v.capture_mode !== 'local_advisory' || v.synthetic_only !== syntheticOnly
          || v.automatic_activation !== false || !Number.isSafeInteger(v.expected_version) || (v.expected_version as number) < 1) throw Error('LOCAL_SESSION_INVALID');
        return { ...v, challenge_nonce: nonce } as unknown as LocalCaptureSession;
      }),
      uploadOwned: (session, image) => this.exclusive(async () => {
        if (session.attempt_id !== attempt || session.challenge_nonce !== nonce || session.synthetic_only !== syntheticOnly
          || !Number.isSafeInteger(session.expected_version) || !validateImage(image) || image.source !== 'camera') throw Error('LOCAL_UPLOAD_INVALID');
        const form = new FormData();
        form.append('attempt_id', attempt); form.append('challenge_nonce', nonce);
        form.append('expected_version', String(session.expected_version));
        form.append('request_id', Date.now().toString(16).padStart(16, '0') + (++this.sequence).toString(16).padStart(16, '0'));
        form.append('selfie', { uri: image.uri, name: 'selfie.jpg', type: 'image/jpeg' } as unknown as Blob);
        const v = this.view(await this.call('local-capture', form, true)); this.localNonce = '';
        if (v.registration_status !== 'pending' || v.state !== 'manual_review_required' || v.biometric_verified || v.automatic_activation) throw Error('LOCAL_RESULT_INVALID');
        return v as unknown as Awaited<ReturnType<LocalCaptureBackend['uploadOwned']>>;
      }),
      cancel: async id => { if (id !== attempt) throw Error('LOCAL_ATTEMPT_MISMATCH'); await this.cancel(); },
    };
  }
  nativeBackend(): KycBackend {
    if (!this.policyValue || this.policyValue.synthetic_only || this.policyValue.capture_mode === 'local_advisory' || !this.attempt) throw Error('KYC_GENUINE_MODE_REQUIRED');
    return { create: () => this.exclusive(async () => { const v = await this.call('session', { attempt_id: this.attempt }); if (v.attempt_id !== this.attempt) throw Error('KYC_SESSION_MISMATCH'); return v as unknown as NativeSession; }),
      assess: attempt => this.exclusive(async () => { if (attempt !== this.attempt) throw Error('KYC_ATTEMPT_MISMATCH'); const view = this.view(await this.call('assess', { attempt_id: attempt })); if (view.automatic_activation) this.retire(); return view; }),
      cancel: attempt => this.exclusive(async () => { if (attempt !== this.attempt) throw Error('KYC_ATTEMPT_MISMATCH'); await this.call('cancel', { attempt_id: attempt }); }) };
  }
  cancel() { return this.exclusive(async () => { if (!this.attempt) throw Error('KYC_ATTEMPT_REQUIRED'); return this.view(await this.call('cancel', { attempt_id: this.attempt })); }); }
  logout() { return this.exclusive(async () => { await this.call('logout', {}); this.retire(); }); }
  retire() { this.retired = true; this.csrf = ''; this.localNonce = ''; this.policyValue = null; for (const c of this.controllers) c.abort(); this.controllers.clear(); }
}
