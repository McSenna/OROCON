import { consent, initialReview, mergeAutofill, setNotices, validateReview, type ReviewState, type Notices } from '../registrationIntake/review/reviewModel';
import { RegistrationOtpAttempt, type RegistrationOtpIssue } from '../../utils/registrationOtpAttempt';

export const INTEGRATION_ORIGIN = 'http://127.0.0.1:33939';
export const INTEGRATION_BASE = `${INTEGRATION_ORIGIN}/api/index.php/`;
type Fetcher = (url: string, init?: RequestInit) => Promise<Response>;
type IdType = 'national_id' | 'drivers_license';
type Envelope = { success: boolean; message: string; data: Record<string, unknown> };
/** Fixed loopback, explicit dev opt-in, memory only. Never uses services/api or production fallback. */
export class IntegrationClient {
  private token = ''; private sequence = 0; private readonly prefix: string;
  private draft: { intake_id: string; revision: number } | null = null;
  private evidence = ''; private kind: IdType = 'national_id'; private notices: Notices | null = null;
  private confirmed: { extraction_result_sha256: string; request_id: string; fingerprint: string } | null = null;
  private readonly otp = new RegistrationOtpAttempt();
  private generation = 0;
  private epoch = 0; private busy = false; private controllers = new Set<AbortController>();
  private previousReview: string | null = null;
  constructor(enabled: boolean, private readonly request: Fetcher = (url, init) => fetch(url, init)) {
    if (!__DEV__ || !enabled) throw Error('Synthetic integration is disabled.');
    // Request IDs are NOT credentials. Server ownership/challenge secrets remain unpredictable.
    this.prefix = Date.now().toString(16).padStart(16, '0').slice(-16);
  }
  private id() { return this.prefix + (++this.sequence).toString(16).padStart(16, '0'); }
  private async run<T>(work: () => Promise<T>): Promise<T> {
    if (this.busy) throw Error('A step is already running. Do not retry.');
    const epoch = this.epoch; this.busy = true;
    try { return await work(); } finally { if (this.epoch === epoch) this.busy = false; }
  }
  policy() { return this.run(() => this.loadPolicy()); }
  start(type: IdType, uploadAccepted: boolean) { return this.run(() => this.startDraft(type, uploadAccepted)); }
  uploadAndExtract() { return this.run(() => this.extract()); }
  confirm(state: ReviewState, password: string, confirmation: string) { const copy = JSON.parse(JSON.stringify(state)) as ReviewState; return this.run(() => this.confirmReview(copy, password, confirmation)); }
  requestOtp(state: ReviewState) { return this.run(() => this.issue(state)); }
  verify(state: ReviewState, code: string) { return this.run(() => this.verifyCode(state, code)); }
  submit(state: ReviewState, password: string) { return this.run(() => this.submitSnapshot(state, password)); }
  adminLogin(email: string, password: string) { return this.run(async () => { await this.call('login', { email, password }); const v = await this.call('csrf-token'); this.token = String(v.csrf_token); }); }
  adminVerify(code: string) { return this.run(async () => { await this.call('admin/auth/verify-otp', { otp: code }); const v = await this.call('csrf-token'); this.token = String(v.csrf_token); }); }
  adminQueue() { return this.run(() => this.call('admin/registration-intake/queue')); }
  logout() { return this.run(async () => { await this.call('logout', {}); this.reset(); }); }
  private async call(path: string, data?: object | FormData): Promise<Record<string, unknown>> {
    if (!/^[a-z0-9/-]+$/.test(path)) throw Error('Invalid integration path.');
    const epoch = this.epoch; const timer = new AbortController(); this.controllers.add(timer); const timeout = setTimeout(() => timer.abort(), 35000);
    try {
      const multipart = typeof FormData !== 'undefined' && data instanceof FormData;
      const headers: Record<string, string> = { Origin: INTEGRATION_ORIGIN };
      if (data) { headers['X-CSRF-Token'] = this.token; if (!multipart) headers['Content-Type'] = 'application/json'; }
      const response = await this.request(INTEGRATION_BASE + path, { method: data ? 'POST' : 'GET', credentials: 'include', headers,
        body: data ? (multipart ? data as FormData : JSON.stringify(data)) : undefined, signal: timer.signal });
      const text = await response.text(); if (this.epoch !== epoch) throw Error('Interrupted step; reconcile before retrying.'); if (text.length > 131072) throw Error('Response unavailable.');
      const value = JSON.parse(text) as Envelope;
      if (!response.ok || value.success !== true) throw Error(typeof value.data?.code === 'string' ? value.data.code : 'Integration step denied.');
      if (!value.data || typeof value.data !== 'object') throw Error('Invalid integration response.');
      return value.data;
    } finally { clearTimeout(timeout); this.controllers.delete(timer); }
  }
  private async loadPolicy(): Promise<Notices> {
    const csrf = await this.call('csrf-token'); if (typeof csrf.csrf_token !== 'string' || !/^[a-f0-9]{64}$/.test(csrf.csrf_token)) throw Error('Security token unavailable.'); this.token = csrf.csrf_token;
    const policy = await this.call('register/intake-policy'); if (policy.synthetic_only !== true) throw Error('Synthetic profile required.');
    const checked = setNotices(initialReview(), policy.notices); this.notices = checked.notices; return this.notices!;
  }
  private async startDraft(type: IdType, uploadAccepted: boolean): Promise<void> {
    if (!this.notices || uploadAccepted !== true || !['national_id', 'drivers_license'].includes(type) || this.draft) throw Error('Select a candidate and explicitly permit synthetic processing.');
    const notice = this.notices.upload_ocr; this.kind = type;
    const draft = await this.call('register/intake', { schema_version: 'registration-intake.v1', request_id: this.id(), id_type: type,
      profile_id: type === 'national_id' ? 'synthetic-national-front' : 'synthetic-driver-front', upload_consent: { notice_version: notice.version, notice_sha256: notice.sha256, accepted: true } });
    if (typeof draft.intake_id !== 'string' || !/^[a-f0-9]{32}$/.test(draft.intake_id) || draft.revision !== 1) throw Error('Invalid draft.');
    this.draft = { intake_id: draft.intake_id, revision: 1 };
  }
  private async extract(): Promise<ReviewState> {
    if (!this.draft || !this.notices || this.evidence) throw Error('A fresh draft is required. Do not replay an upload.');
    const kind = this.kind === 'national_id' ? 'national' : 'driver';
    const epoch = this.epoch; const controller = new AbortController(); this.controllers.add(controller); const timeout = setTimeout(() => controller.abort(), 35000);
    let fixture: Blob;
    try {
      const response = await this.request(`${INTEGRATION_BASE}register/intake/synthetic-fixture?kind=${kind}`, { credentials: 'include', signal: controller.signal });
      if (!response.ok) throw Error('Synthetic fixture unavailable.');
      fixture = await response.blob(); if (this.epoch !== epoch) throw Error('Interrupted capture.');
      if (fixture.size < 1 || fixture.size > 4000000 || fixture.type !== 'image/png') throw Error('Invalid synthetic fixture.');
    } finally { clearTimeout(timeout); this.controllers.delete(controller); }
    const form = new FormData(); form.append('intake_id', this.draft.intake_id); form.append('revision', '1'); form.append('request_id', this.id()); form.append('side', 'front'); form.append('capture_source', 'gallery'); form.append('image', fixture, 'synthetic.png');
    const stored = await this.call('register/intake/evidence', form); if (typeof stored.evidence_id !== 'string' || !/^[a-f0-9]{32}$/.test(stored.evidence_id)) throw Error('Invalid evidence reference.'); this.evidence = stored.evidence_id;
    const result = await this.call('register/intake/extract', { ...this.draft, request_id: this.id(), evidence_id: this.evidence });
    const a = result.autofill as { extraction_id: string; result_sha256: string };
    return mergeAutofill(consent(setNotices(initialReview(), this.notices), 'upload_ocr', true), result.autofill,
      { ...this.draft, evidence_id: this.evidence, extraction_id: a.extraction_id, result_sha256: a.result_sha256, idType: this.kind });
  }
  private corrections(state: ReviewState) { return Object.fromEntries(Object.entries(state.reasons).map(([field, reason]) => [field, { reason }])); }
  private fingerprint(state: ReviewState) { return JSON.stringify([state.details, this.corrections(state), state.informationConfirmed, state.finalAccepted, state.uploadAccepted]); }
  private async confirmReview(state: ReviewState, password: string, confirmation: string): Promise<void> {
    const errors = validateReview(state, password, confirmation, new Date().toISOString().slice(0, 10)); if (Object.keys(errors).length) throw Error('Complete fields, reasons and both acknowledgments first.');
    if (!this.draft || !state.binding || state.binding.intake_id !== this.draft.intake_id || !state.notices) throw Error('Stale review.');
    const n = state.notices.registration_submission; const r = await this.call('register/intake/review', { ...this.draft, request_id: this.id(), evidence_id: this.evidence,
      extraction_id: state.binding.extraction_id, result_sha256: state.binding.result_sha256, previous_review_id: this.previousReview, details: state.details, corrections: this.corrections(state), information_confirmed: true,
      submission_consent: { notice_version: n.version, notice_sha256: n.sha256, accepted: true } });
    if (typeof r.extraction_result_sha256 !== 'string' || !/^[a-f0-9]{64}$/.test(r.extraction_result_sha256)) throw Error('Submission digest unavailable.');
    if (typeof r.review_id !== 'string' || !/^[a-f0-9]{32}$/.test(r.review_id)) throw Error('Review receipt unavailable.'); this.previousReview = r.review_id;
    this.confirmed = { extraction_result_sha256: r.extraction_result_sha256, request_id: this.id(), fingerprint: this.fingerprint(state) }; this.otp.reset();
  }
  private async issue(state: ReviewState) {
    this.checkConfirmed(state); const started = Date.now(); this.generation = this.otp.begin(state.details.email);
    const r = await this.call('register/email-otp/request', { email: state.details.email, ...(this.otp.binding ?? {}) });
    if (!this.otp.accept(this.generation, r as RegistrationOtpIssue, started)) throw Error('Invalid verification challenge.');
  }
  private async verifyCode(state: ReviewState, code: string) {
    this.checkConfirmed(state); if (!this.otp.binding || !/^[0-9]{6}$/.test(code)) throw Error('Enter the test-controlled six-digit code.');
    await this.call('register/email-otp/verify', { email: state.details.email, otp: code, ...this.otp.binding }); this.otp.verify(this.generation);
  }
  private async submitSnapshot(state: ReviewState, password: string): Promise<Record<string, unknown>> {
    this.checkConfirmed(state); if (!this.otp.canSubmit(state.details.email) || !this.otp.binding || !state.notices) throw Error('Verify the current draft email first.');
    const n = state.notices.registration_submission;
    const result = await this.call('register/intake/submit', { schema_version: 'registration-intake.v1', ...this.draft, request_id: this.confirmed!.request_id,
      extraction_result_sha256: this.confirmed!.extraction_result_sha256, details: state.details, password, ...this.otp.binding, information_confirmed: true,
      submission_consent: { notice_version: n.version, notice_sha256: n.sha256, accepted: true }, corrections: this.corrections(state) });
    if (result.registration_status !== 'pending' || result.automatic_activation !== false) throw Error('Unexpected registration state.'); this.reset(); return result;
  }
  private checkConfirmed(state: ReviewState) { if (!this.confirmed || this.confirmed.fingerprint !== this.fingerprint(state)) { this.otp.reset(); throw Error('Confirm the latest review before proceeding.'); } }
  reset() { this.epoch++; for (const c of this.controllers) c.abort(); this.controllers.clear(); this.busy = false; this.token = ''; this.draft = null; this.evidence = ''; this.confirmed = null; this.previousReview = null; this.notices = null; this.otp.reset(); }
}
