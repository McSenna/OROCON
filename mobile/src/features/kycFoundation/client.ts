import type { KycBackend, NativeSession } from './nativeProvider';
export const KYC_BASE = 'http://127.0.0.1:33961/oroconnect/backend/kyc/';
const ORIGIN = 'http://127.0.0.1:33961';
type Fetcher = (url: string, init?: RequestInit) => Promise<Response>;
export type KycPolicy = { intake_id: string; synthetic_only: boolean; automatic_activation: false;
  notices: Record<'facial_capture' | 'facial_processing', { version: string; sha256: string; body?: string }> };
export type KycView = { attempt_id: string; state: string; registration_status: 'pending'; automatic_activation: false;
  synthetic_only: boolean; biometric_verified: boolean; expires_at: number };
const id = (v: unknown): v is string => typeof v === 'string' && /^[a-f0-9]{32}$/.test(v);

/** Cookie/CSRF development transport. No production fallback or automatic replay.
 * Fixed loopback is suitable for unit HTTP tests/approved adb reverse only; it
 * is NOT a real-device connectivity or public deployment claim. */
export class KycClient {
  private csrf = ''; private policyValue: KycPolicy | null = null; private attempt: string | null = null;
  private retired = false; private busy = false; private controllers = new Set<AbortController>(); private sequence = 0;
  constructor(enabled: boolean, private readonly request: Fetcher = (url, init) => fetch(url, init)) {
    if (!__DEV__ || !enabled) throw Error('KYC_DEVELOPMENT_DISABLED');
  }
  private async call(path: string, body?: object): Promise<Record<string, unknown>> {
    if (this.retired) throw Error('KYC_INTERRUPTED_RECONCILE');
    const c = new AbortController(); this.controllers.add(c); let timer: ReturnType<typeof setTimeout>;
    const timeout = new Promise<never>((_, reject) => { timer = setTimeout(() => { c.abort(); reject(Error('KYC_TIMEOUT_RECONCILE')); }, path === 'assess' ? 60000 : 25000); });
    try {
      return await Promise.race([timeout, (async () => {
        const response = await this.request(KYC_BASE + path, { method: body ? 'POST' : 'GET', credentials: 'include', redirect: 'error', cache: 'no-store', signal: c.signal,
          headers: { Origin: ORIGIN, ...(body ? { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrf } : {}) }, body: body ? JSON.stringify(body) : undefined });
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
    for (const p of ['facial_capture', 'facial_processing'] as const) { const n = v.notices?.[p]; if (!n || typeof n.version !== 'string' || !n.version || !/^[a-f0-9]{64}$/.test(n.sha256) || typeof n.body !== 'string' || !n.body) throw Error('KYC_NOTICE_UNAVAILABLE'); }
    this.policyValue = v; return v;
  }); }
  begin(capture: boolean, processing: boolean) { return this.exclusive(async () => {
    if (!capture || !processing || !this.policyValue || this.attempt) throw Error('KYC_EXPLICIT_CONSENTS_REQUIRED');
    const consents = Object.fromEntries((['facial_capture', 'facial_processing'] as const).map(p => { const n = this.policyValue!.notices[p]; return [p, { notice_version: n.version, notice_sha256: n.sha256, accepted: true }]; }));
    const request_id = Date.now().toString(16).padStart(16, '0') + (++this.sequence).toString(16).padStart(16, '0');
    const v = this.view(await this.call('begin', { request_id, consents })); this.attempt = v.attempt_id; return v;
  }); }
  private view(v: Record<string, unknown>): KycView {
    if (!id(v.attempt_id) || typeof v.state !== 'string' || v.automatic_activation !== false || v.registration_status !== 'pending' || typeof v.synthetic_only !== 'boolean' || typeof v.biometric_verified !== 'boolean'
      || v.synthetic_only && v.biometric_verified || this.policyValue && v.synthetic_only !== this.policyValue.synthetic_only
      || this.attempt && v.attempt_id !== this.attempt) throw Error('KYC_UNTRUSTED_STATUS');
    return v as unknown as KycView;
  }
  status() { return this.exclusive(async () => { if (!this.attempt) throw Error('KYC_ATTEMPT_REQUIRED'); return this.view(await this.call('status/' + this.attempt)); }); }
  current() { return this.exclusive(async () => { const v = await this.call('current'); if (v.attempt === null) return null;
    const view = this.view(v.attempt as Record<string, unknown>); this.attempt = view.attempt_id; return view; }); }
  syntheticAssessment() { return this.exclusive(async () => {
    if (this.policyValue?.synthetic_only !== true || !this.attempt) throw Error('KYC_SYNTHETIC_MODE_REQUIRED');
    const s = await this.call('session', { attempt_id: this.attempt }); if (s.capture_mode !== 'synthetic' || s.credentials !== null) throw Error('KYC_MODE_MISMATCH');
    return this.view(await this.call('assess', { attempt_id: this.attempt }));
  }); }
  nativeBackend(): KycBackend {
    if (!this.policyValue || this.policyValue.synthetic_only || !this.attempt) throw Error('KYC_GENUINE_MODE_REQUIRED');
    return { create: () => this.exclusive(async () => { const v = await this.call('session', { attempt_id: this.attempt }); if (v.attempt_id !== this.attempt) throw Error('KYC_SESSION_MISMATCH'); return v as unknown as NativeSession; }),
      assess: attempt => this.exclusive(async () => { if (attempt !== this.attempt) throw Error('KYC_ATTEMPT_MISMATCH'); return this.view(await this.call('assess', { attempt_id: attempt })); }),
      cancel: attempt => this.exclusive(async () => { if (attempt !== this.attempt) throw Error('KYC_ATTEMPT_MISMATCH'); await this.call('cancel', { attempt_id: attempt }); }) };
  }
  cancel() { return this.exclusive(async () => { if (!this.attempt) throw Error('KYC_ATTEMPT_REQUIRED'); return this.view(await this.call('cancel', { attempt_id: this.attempt })); }); }
  logout() { return this.exclusive(async () => { await this.call('logout', {}); this.retire(); }); }
  retire() { this.retired = true; this.csrf = ''; this.policyValue = null; for (const c of this.controllers) c.abort(); this.controllers.clear(); }
}
