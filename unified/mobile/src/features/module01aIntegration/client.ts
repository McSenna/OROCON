import { registrationRuntimeAllowed, officialRegistrationEnabled, OFFICIAL_REGISTRATION_API } from '../../config/registrationRelease';
import { consent, initialReview, mergeAutofill, setNotices, validateReview, editField, DETAIL_FIELDS, REASONS, type ReviewState, type Notices, type Autofill } from '../registrationIntake/review/reviewModel';
import { validateImage, type CaptureImage } from '../registrationIntake/captureImagePolicy';
import { imageQualityFeedback, imageQualityAdvice } from '../registrationIntake/imageQualityFeedback';
import { RegistrationOtpAttempt, type RegistrationOtpIssue } from '../../utils/registrationOtpAttempt';
import { registrationSubmissionOutcome } from './submissionOutcome';
import { unifiedApiBase } from '../../config/unifiedApi';
import { localExpoGoApiBase } from '../../config/localExpoGo';

export const INTEGRATION_ORIGIN = 'http://127.0.0.1:33939';
export const INTEGRATION_BASE = `${INTEGRATION_ORIGIN}/api/index.php/`;
type Fetcher = (url: string, init?: RequestInit) => Promise<Response>;
type IdType = 'national_id' | 'postal_id' | 'drivers_license';
export type IntakeProfile = { id_type: IdType; profile_id: string; required_sides: ('front' | 'back')[] };
export type RegistrationEndpoint = { apiBase: string; genuineDevelopmentApproved: boolean; trialGrant: string; officialRelease?: boolean };
type Envelope = { success: boolean; message: string; data: Record<string, unknown> };
/** Explicit synthetic development or admitted official transport, memory only. No production fallback. */
export class IntegrationClient {
  private token = ''; private sequence = 0; private readonly prefix: string;
  private draft: { intake_id: string; revision: number } | null = null;
  private ownedCase: { intake_id: string; revision: number; parent_revision: number | null; profile_id: string; id_type: IdType; workflow_state: string; review_available: boolean; correction_request_id: string | null; correction: { correction_request_id: string } | null } | null = null;
  private retakeRequested = false;
  private correction: { correction_request_id: string; expected_parent_revision: number } | null = null;
  private uploadAttempted = false;
  private manualPhotoAttempted = false;
  private qualityMessages: string[] = [];
  get imageQualityMessages(): readonly string[] { return [...this.qualityMessages]; }
  private evidence = ''; private kind: IdType = 'national_id'; private notices: Notices | null = null;
  private confirmed: { extraction_result_sha256: string; request_id: string; fingerprint: string } | null = null;
  private readonly otp = new RegistrationOtpAttempt();
  private generation = 0;
  private epoch = 0; private busy = false; private controllers = new Set<AbortController>();
  private previousReview: string | null = null;
  private readonly base: string; private readonly origin: string; private trialGrant: string;
  private profiles: IntakeProfile[] = []; private synthetic = true;
  private expectedParser: 'synthetic-labeled-v1' | 'approved-profile-labels-v1' = 'synthetic-labeled-v1'; private selected: IntakeProfile | null = null;
  private attemptedSides = new Set<string>();
  private uploaded: { evidence_id: string; side: 'front' | 'back'; extraction_id: string }[] = [];
  constructor(enabled: boolean, private readonly request: Fetcher = (url, init) => fetch(url, init), endpoint?: RegistrationEndpoint) {
    if (!registrationRuntimeAllowed() || !enabled) throw Error('Synthetic integration is disabled.');
    // Request IDs are NOT credentials. Server ownership/challenge secrets remain unpredictable.
    this.prefix = Date.now().toString(16).padStart(16, '0').slice(-16);
    this.base = INTEGRATION_BASE; this.origin = INTEGRATION_ORIGIN; this.trialGrant = '';
    const local = localExpoGoApiBase();
    if (local) {
      if (endpoint) throw Error('REGISTRATION_LOCAL_FICTIONAL_ENDPOINT_CONFLICT');
      this.base = local + '/'; this.origin = new URL(local).origin;
      // This changes transport only. loadPolicy still requires synthetic_only,
      // and server policy/ownership/consent/OTP/evidence admission remain intact.
    }
    if (endpoint) {
      if (endpoint.officialRelease === true) {
        if (!officialRegistrationEnabled() || endpoint.apiBase !== OFFICIAL_REGISTRATION_API || endpoint.trialGrant !== '') throw Error('REGISTRATION_OFFICIAL_RELEASE_REQUIRED');
        this.base = endpoint.apiBase + '/'; this.origin = new URL(endpoint.apiBase).origin; this.synthetic = false; return;
      }
      const base = unifiedApiBase('1', endpoint.apiBase, '1');
      if (!base || endpoint.genuineDevelopmentApproved !== true || !/^[A-Za-z0-9_-]+\.[a-f0-9]{64}$/.test(endpoint.trialGrant) || endpoint.trialGrant.length > 4096)
        throw Error('REGISTRATION_APPROVED_TRIAL_REQUIRED');
      this.base = base + '/'; this.origin = new URL(base).origin; this.trialGrant = endpoint.trialGrant; this.synthetic = false;
    }
  }
  get syntheticOnly() { return this.synthetic; }
  private readManualPhoto(view: Record<string, unknown>) {
    const photo = view.manual_photo;
    if (photo === null || photo === undefined) return false;
    if (!photo || typeof photo !== 'object') throw Error('MANUAL_PHOTO_RECEIPT_UNCONFIRMED');
    const p = photo as Record<string, unknown>;
    if (typeof p.photo_id !== 'string' || !/^[a-f0-9]{32}$/.test(p.photo_id) || p.manual_review_only !== true || p.retention_state !== 'retained')
      throw Error('MANUAL_PHOTO_RECEIPT_UNCONFIRMED');
    this.manualPhotoAttempted = true; return true;
  }
  manualPhotoStatus() { return this.run(async () => {
    if (!this.draft || !this.evidence) throw Error('MANUAL_PHOTO_REVIEW_REQUIRED');
    return this.readManualPhoto(await this.call('register/intake/review', undefined, this.draft.intake_id));
  }); }
  manualPhotoPolicy() { return this.run(async () => {
    const result = await this.call('register/manual-photo-policy');
    const p = result.manual_photo;
    if (p === null) return null;
    if (!p || typeof p !== 'object') throw Error('MANUAL_PHOTO_POLICY_INVALID');
    const v = p as Record<string, unknown>;
    if (v.schema !== 'oroconnect.manual-registration-photo.v1' || v.required !== true || v.manual_review_only !== true
      || v.automated_processing !== false || v.synthetic_only !== this.synthetic || typeof v.notice_version !== 'string'
      || typeof v.notice_body !== 'string' || !v.notice_body.trim() || typeof v.notice_sha256 !== 'string' || !/^[a-f0-9]{64}$/.test(v.notice_sha256))
      throw Error('MANUAL_PHOTO_POLICY_INVALID');
    return v as { notice_version: string; notice_body: string; notice_sha256: string };
  }); }
  uploadManualPhoto(image: CaptureImage, owns: (image: CaptureImage) => boolean,
    policy: { notice_version: string; notice_sha256: string }) {
    return this.run(async () => {
      if (!this.draft || !this.evidence || this.manualPhotoAttempted || !owns(image) || !validateImage(image) || image.source !== 'camera') throw Error('MANUAL_PHOTO_CAPTURE_OR_RECONCILIATION_REQUIRED');
      const form = new FormData();
      for (const [k, v] of Object.entries({ intake_id: this.draft.intake_id, revision: String(this.draft.revision), request_id: this.id(),
        capture_source: 'camera', notice_version: policy.notice_version, notice_sha256: policy.notice_sha256, accepted: 'true' })) form.append(k, v);
      form.append('image', { uri: image.uri, name: 'manual-face.jpg', type: 'image/jpeg' } as unknown as Blob);
      this.manualPhotoAttempted = true; // Uncertain sends require reconciliation, never a second POST.
      const receipt = await this.call('register/intake/manual-photo', form);
      if (receipt.intake_id !== this.draft.intake_id || receipt.revision !== this.draft.revision || receipt.manual_review_only !== true
        || receipt.automated_processing !== false || typeof receipt.photo_id !== 'string' || !/^[a-f0-9]{32}$/.test(receipt.photo_id))
        throw Error('MANUAL_PHOTO_RECEIPT_UNCONFIRMED');
      return receipt;
    });
  }
  get isCorrection() { return this.correction !== null; }
  get ownedRegistration() { return this.ownedCase ? { ...this.ownedCase } : null; }
  chooseFreshRetake() { if (!this.ownedCase || !['draft', 'needs_input'].includes(this.ownedCase.workflow_state) || this.draft) throw Error('Read the existing registration first.'); this.retakeRequested = true; }
  resumeReview() { return this.run(async () => {
    const p = this.ownedCase;
    if (!p || !p.review_available || !this.notices || this.draft) throw Error('Existing evidence requires reconciliation before review.');
    const selected = this.profiles.find(v => v.profile_id === p.profile_id && v.id_type === p.id_type); if (!selected) throw Error('Original profile is no longer approved.');
    const view = await this.call('register/intake/review', undefined, p.intake_id); const a = view.autofill as Autofill;
    this.readManualPhoto(view);
    const sources = a.evidence_sources; this.kind = p.id_type; this.selected = selected;
    let state = mergeAutofill(setNotices(initialReview(), this.notices), a, { intake_id: p.intake_id, revision: p.revision,
      evidence_id: a.evidence_id, extraction_id: a.extraction_id, result_sha256: a.result_sha256, idType: p.id_type,
      parserVersion: this.expectedParser, evidenceSources: sources, syntheticPostalProfile: this.synthetic && p.id_type === 'postal_id' && p.profile_id === 'synthetic-postal-provisional' });
    if (view.reviewed_details && typeof view.reviewed_details === 'object') {
      const prior = view.reviewed_details as Record<string, unknown>;
      for (const field of DETAIL_FIELDS) { const value = prior[field]; if (value !== null && typeof value !== 'string') throw Error('Saved review is invalid.'); state = editField(state, field, value ?? ''); }
      const reasons = view.reviewed_corrections as Record<string, { reason?: unknown }> | null;
      for (const field of DETAIL_FIELDS) { const reason = reasons?.[field]?.reason; if (typeof reason === 'string' && (REASONS as readonly string[]).includes(reason)) state = { ...state, reasons: { ...state.reasons, [field]: reason as typeof REASONS[number] } }; }
    }
    this.draft = { intake_id: p.intake_id, revision: p.revision }; this.evidence = a.evidence_id;
    if (view.previous_review_id !== null && (typeof view.previous_review_id !== 'string' || !/^[a-f0-9]{32}$/.test(view.previous_review_id))) throw Error('Saved receipt unavailable.');
    this.previousReview = view.previous_review_id as string | null;
    if (p.correction_request_id && Number.isSafeInteger(p.parent_revision)) this.correction = { correction_request_id: p.correction_request_id, expected_parent_revision: p.parent_revision! };
    return { ...state, uploadAccepted: false, finalAccepted: false, informationConfirmed: false };
  }); }
  get availableProfiles(): readonly IntakeProfile[] { return this.profiles.map(p => ({ ...p, required_sides: [...p.required_sides] })); }
  private id() { return this.prefix + (++this.sequence).toString(16).padStart(16, '0'); }
  private async run<T>(work: () => Promise<T>): Promise<T> {
    if (this.busy) throw Error('A step is already running. Do not retry.');
    const epoch = this.epoch; this.busy = true;
    try { return await work(); } finally { if (this.epoch === epoch) this.busy = false; }
  }
  policy() { return this.run(() => this.loadPolicy()); }
  start(type: IdType, uploadAccepted: boolean, profileId?: string) { return this.run(() => this.startDraft(type, uploadAccepted, profileId)); }
  /** Actual native multipart transport; synthetic documents only until the genuine server composition is admitted. */
  uploadCaptured(image: CaptureImage, confirmed: boolean, owns: (image: CaptureImage) => boolean) {
    return this.uploadCaptures([image], confirmed, owns);
  }
  uploadCaptures(images: readonly CaptureImage[], confirmed: boolean, owns: (image: CaptureImage) => boolean) {
    return this.run(async () => {
      if (!this.draft || !this.notices || !this.selected || this.evidence || this.uploadAttempted || !confirmed
        || images.length !== this.selected.required_sides.length || new Set(images.map(i => i.side)).size !== images.length
        || this.selected.required_sides.some(s => !images.some(i => i.side === s))
        || images.some(image => !validateImage(image) || !owns(image))) throw Error('CAPTURE_UPLOAD_NOT_AUTHORIZED');
      this.uploadAttempted = true;
      let result: ReviewState | null = null;
      for (const side of this.selected.required_sides) {
        const image = images.find(i => i.side === side)!;
        if (this.attemptedSides.has(side) || !owns(image)) throw Error('CAPTURE_UPLOAD_NOT_AUTHORIZED');
        this.attemptedSides.add(side); // Reserve BEFORE dispatch; uncertain uploads are never replayed.
        const form = new FormData();
        form.append('intake_id', this.draft.intake_id); form.append('revision', String(this.draft.revision));
        form.append('request_id', this.id()); form.append('side', image.side); form.append('capture_source', image.source);
        form.append('image', { uri: image.uri, name: 'evidence.jpg', type: 'image/jpeg' } as unknown as Blob);
        result = await this.storeAndExtract(form, side);
      }
      if (images.length > 1) {
        const view = await this.call('register/intake/review', undefined, this.draft.intake_id);
        const autofill = view.autofill as { evidence_id: string; extraction_id: string; result_sha256: string };
        this.evidence = autofill.evidence_id;
        result = mergeAutofill(consent(setNotices(initialReview(), this.notices), 'upload_ocr', true), autofill,
          { ...this.draft, evidence_id: autofill.evidence_id, extraction_id: autofill.extraction_id, result_sha256: autofill.result_sha256, idType: this.kind, parserVersion: this.expectedParser, evidenceSources: this.uploaded });
      }
      if (!result) throw Error('CAPTURE_UPLOAD_NOT_AUTHORIZED'); return result;
    });
  }
  uploadAndExtract() { return this.run(() => this.extract()); }
  confirm(state: ReviewState, password: string, confirmation: string) { const copy = JSON.parse(JSON.stringify(state)) as ReviewState; return this.run(() => this.confirmReview(copy, password, confirmation)); }
  requestOtp(state: ReviewState) { return this.run(() => this.issue(state)); }
  verify(state: ReviewState, code: string) { return this.run(() => this.verifyCode(state, code)); }
  submit(state: ReviewState, password: string) { return this.run(() => this.submitSnapshot(state, password)); }
  cancelDraft() { return this.run(async () => {
    if (!this.draft) throw Error('No confirmed draft to cancel. Reconcile uncertain requests first.');
    const result = await this.call('register/intake/cancel', { ...this.draft, request_id: this.id() });
    if (result.cancelled !== true || result.account_created !== false || result.state !== 'expired' || result.intake_id !== this.draft.intake_id) throw Error('Draft cancellation unconfirmed. Reconcile before retrying.');
    this.reset(); return result;
  }); }
  adminLogin(email: string, password: string) { return this.run(async () => { await this.call('login', { email, password }); const v = await this.call('csrf-token'); this.token = String(v.csrf_token); }); }
  adminVerify(code: string) { return this.run(async () => { await this.call('admin/auth/verify-otp', { otp: code }); const v = await this.call('csrf-token'); this.token = String(v.csrf_token); }); }
  adminQueue() { return this.run(() => this.call('admin/registration-intake/queue')); }
  logout() { return this.run(async () => { await this.call('logout', {}); this.reset(); }); }
  private async call(path: string, data?: object | FormData, intakeQuery?: string): Promise<Record<string, unknown>> {
    if (!/^[a-z0-9/-]+$/.test(path)) throw Error('Invalid integration path.');
    if (intakeQuery && (path !== 'register/intake/review' || !/^[a-f0-9]{32}$/.test(intakeQuery))) throw Error('Invalid review query.');
    const epoch = this.epoch; const timer = new AbortController(); this.controllers.add(timer); const timeout = setTimeout(() => timer.abort(), 35000);
    try {
      const multipart = typeof FormData !== 'undefined' && data instanceof FormData;
      const headers: Record<string, string> = { Origin: this.origin };
      if (this.trialGrant && (path.startsWith('register/') || path === 'csrf-token')) headers['X-OroConnect-Trial-Grant'] = this.trialGrant;
      if (data) { headers['X-CSRF-Token'] = this.token; if (!multipart) headers['Content-Type'] = 'application/json'; }
      const response = await this.request(this.base + path + (intakeQuery ? '?intake_id=' + intakeQuery : ''), { method: data ? 'POST' : 'GET', credentials: 'include', redirect: 'error', headers,
        body: data ? (multipart ? data as FormData : JSON.stringify(data)) : undefined, signal: timer.signal });
      const text = await response.text(); if (this.epoch !== epoch) throw Error('Interrupted step; reconcile before retrying.'); if (text.length > 131072) throw Error('Response unavailable.');
      const value = JSON.parse(text) as Envelope;
      if (!response.ok || value.success !== true) throw Error(typeof value.data?.code === 'string' ? imageQualityFeedback(value.data.code) : 'Integration step denied.');
      if (!value.data || typeof value.data !== 'object') throw Error('Invalid integration response.');
      return value.data;
    } finally { clearTimeout(timeout); this.controllers.delete(timer); }
  }
  private async loadPolicy(): Promise<Notices> {
    const csrf = await this.call('csrf-token'); if (typeof csrf.csrf_token !== 'string' || !/^[a-f0-9]{64}$/.test(csrf.csrf_token)) throw Error('Security token unavailable.'); this.token = csrf.csrf_token;
    const policy = await this.call('register/intake-policy'); if (policy.synthetic_only !== this.synthetic) throw Error('Registration policy mode mismatch.');
    const raw = policy.profiles;
    if (!Array.isArray(raw) || !raw.length || raw.length > 3) throw Error('Approved profile selection required.');
    this.profiles = raw.map(p => {
      if (!p || !['national_id', 'postal_id', 'drivers_license'].includes(p.id_type) || typeof p.profile_id !== 'string' || !/^[A-Za-z0-9._-]{1,64}$/.test(p.profile_id)
        || !Array.isArray(p.required_sides) || !p.required_sides.length || p.required_sides.length > 2 || new Set(p.required_sides).size !== p.required_sides.length
        || p.required_sides.some((side: unknown) => !['front', 'back'].includes(String(side)))) throw Error('Approved profile selection required.');
      return { id_type: p.id_type, profile_id: p.profile_id, required_sides: [...p.required_sides] };
    });
    if (new Set(this.profiles.map(p => p.id_type)).size !== this.profiles.length) throw Error('Choose one reviewed variant per ID category for this trial.');
    if (!this.synthetic) { if (policy.parser_version !== 'approved-profile-labels-v1') throw Error('Approved parser required.'); this.expectedParser = policy.parser_version; }
    if (policy.owned_case != null) {
      const p = policy.owned_case as NonNullable<typeof this.ownedCase>;
      if (!/^[a-f0-9]{32}$/.test(p.intake_id) || !Number.isSafeInteger(p.revision) || p.revision < 1 || p.revision >= 10
        || !this.profiles.some(v => v.id_type === p.id_type && v.profile_id === p.profile_id)
        || !['correction_requested', 'draft', 'needs_input'].includes(p.workflow_state)
        || (p.workflow_state === 'correction_requested' && !/^[a-f0-9]{32}$/.test(p.correction?.correction_request_id || '')))
        throw Error('Existing registration requires reconciliation or authorized review. Do not create another account.');
      this.ownedCase = p;
    }
    const checked = setNotices(initialReview(), policy.notices); this.notices = checked.notices; return this.notices!;
  }
  private async startDraft(type: IdType, uploadAccepted: boolean, profileId?: string): Promise<void> {
    const selected = this.profiles.find(p => p.id_type === type && (!profileId || p.profile_id === profileId));
    if (!this.notices || uploadAccepted !== true || !selected || this.draft) throw Error('Select an available profile and explicitly permit processing.');
    this.selected = selected;
    const notice = this.notices.upload_ocr; this.kind = type;
    if (this.ownedCase) {
      const p = this.ownedCase;
      if (p.id_type !== type || p.profile_id !== selected.profile_id) throw Error('Use the existing registration ID profile.');
      if (p.workflow_state !== 'correction_requested' && !this.retakeRequested) throw Error('Choose saved review or an explicit fresh retake. No upload was repeated.');
      const value = await this.call(p.workflow_state === 'correction_requested' ? 'register/intake/correction-begin' : 'register/intake/retake', { intake_id: p.intake_id, revision: p.revision, request_id: this.id(),
        upload_consent: { notice_version: notice.version, notice_sha256: notice.sha256, accepted: true } });
      if (value.intake_id !== p.intake_id || value.revision !== p.revision + 1 || value.automatic_activation !== false) throw Error('Correction draft requires reconciliation.');
      const correctionId = p.correction?.correction_request_id ?? value.correction_request_id;
      this.correction = typeof correctionId === 'string' ? { correction_request_id: correctionId, expected_parent_revision: p.revision } : null;
      this.draft = { intake_id: p.intake_id, revision: p.revision + 1 }; return;
    }
    const draft = await this.call('register/intake', { schema_version: 'registration-intake.v1', request_id: this.id(), id_type: type,
      profile_id: selected.profile_id, upload_consent: { notice_version: notice.version, notice_sha256: notice.sha256, accepted: true } });
    if (typeof draft.intake_id !== 'string' || !/^[a-f0-9]{32}$/.test(draft.intake_id) || draft.revision !== 1) throw Error('Invalid draft.');
    this.draft = { intake_id: draft.intake_id, revision: 1 };
  }
  private async extract(): Promise<ReviewState> {
    if (!this.synthetic) throw Error('Synthetic fixture transport is disabled for genuine trials.');
    if (!this.draft || !this.notices || this.evidence || this.uploadAttempted) throw Error('A fresh draft is required. Do not replay an upload.');
    const kind = this.kind === 'national_id' ? 'national' : this.kind === 'postal_id' ? 'postal' : 'driver';
    const epoch = this.epoch; const controller = new AbortController(); this.controllers.add(controller); const timeout = setTimeout(() => controller.abort(), 35000);
    let fixture: Blob;
    try {
      const response = await this.request(`${this.base}register/intake/synthetic-fixture?kind=${kind}`, { credentials: 'include', redirect: 'error', signal: controller.signal });
      if (!response.ok) throw Error('Synthetic fixture unavailable.');
      fixture = await response.blob(); if (this.epoch !== epoch) throw Error('Interrupted capture.');
      if (fixture.size < 1 || fixture.size > 4000000 || fixture.type !== 'image/png') throw Error('Invalid synthetic fixture.');
    } finally { clearTimeout(timeout); this.controllers.delete(controller); }
    const form = new FormData(); form.append('intake_id', this.draft.intake_id); form.append('revision', String(this.draft.revision)); form.append('request_id', this.id()); form.append('side', 'front'); form.append('capture_source', 'gallery'); form.append('image', fixture, 'synthetic.png');
    this.uploadAttempted = true;
    return this.storeAndExtract(form);
  }
  private async storeAndExtract(form: FormData, side: 'front' | 'back' = 'front'): Promise<ReviewState> {
    if (!this.draft || !this.notices) throw Error('CAPTURE_UPLOAD_NOT_AUTHORIZED');
    const stored = await this.call('register/intake/evidence', form); if (typeof stored.evidence_id !== 'string' || !/^[a-f0-9]{32}$/.test(stored.evidence_id)) throw Error('Invalid evidence reference.'); this.evidence = stored.evidence_id;
    const quality = stored.image_quality as { calibrated?: boolean; decision?: string; policy_sha256?: string } | undefined;
    if (!this.synthetic && (quality?.calibrated !== true || quality?.decision !== 'measured_checks_pass' || !/^[a-f0-9]{64}$/.test(quality?.policy_sha256 ?? ''))) throw Error('Server quality receipt unavailable. Stop and reconcile; do not upload again.');
    this.qualityMessages.push(...imageQualityAdvice(quality)); this.qualityMessages = [...new Set(this.qualityMessages)].slice(0, 4);
    const result = await this.call('register/intake/extract', { ...this.draft, request_id: this.id(), evidence_id: this.evidence });
    const a = result.autofill as { extraction_id: string; result_sha256: string };
    this.uploaded.push({ evidence_id: stored.evidence_id, side, extraction_id: a.extraction_id });
    return mergeAutofill(consent(setNotices(initialReview(), this.notices), 'upload_ocr', true), result.autofill,
      { ...this.draft, evidence_id: this.evidence, extraction_id: a.extraction_id, result_sha256: a.result_sha256, idType: this.kind, parserVersion: this.expectedParser as 'synthetic-labeled-v1' | 'approved-profile-labels-v1', primarySide: side, syntheticPostalProfile: this.synthetic && this.kind === 'postal_id' && this.selected?.profile_id === 'synthetic-postal-provisional' });
  }
  private corrections(state: ReviewState) { return Object.fromEntries(Object.entries(state.reasons).map(([field, reason]) => [field, { reason }])); }
  private fingerprint(state: ReviewState) { return JSON.stringify([state.details, this.corrections(state), state.informationConfirmed, state.finalAccepted, state.uploadAccepted]); }
  private async confirmReview(state: ReviewState, password: string, confirmation: string): Promise<void> {
    const errors = validateReview(state, password, confirmation, new Date().toISOString().slice(0, 10), !this.isCorrection); if (Object.keys(errors).length) throw Error('Complete fields, reasons and both acknowledgments first.');
    if (!this.draft || !state.binding || state.binding.intake_id !== this.draft.intake_id || !state.notices) throw Error('Stale review.');
    const n = state.notices.registration_submission; const r = await this.call('register/intake/review', { ...this.draft, request_id: this.id(), evidence_id: this.evidence,
      extraction_id: state.binding.extraction_id, result_sha256: state.binding.result_sha256, previous_review_id: this.previousReview, details: state.details, corrections: this.corrections(state), information_confirmed: true,
      submission_consent: { notice_version: n.version, notice_sha256: n.sha256, accepted: true } });
    if (typeof r.extraction_result_sha256 !== 'string' || !/^[a-f0-9]{64}$/.test(r.extraction_result_sha256)) throw Error('Submission digest unavailable.');
    if (typeof r.review_id !== 'string' || !/^[a-f0-9]{32}$/.test(r.review_id)) throw Error('Review receipt unavailable.'); this.previousReview = r.review_id;
    // Step 2 proof survives the final review; it stays bound to the exact email.
    this.confirmed = { extraction_result_sha256: r.extraction_result_sha256, request_id: this.id(), fingerprint: this.fingerprint(state) };
  }
  private async issue(state: ReviewState) {
    this.checkDraft(state); const started = Date.now(); this.generation = this.otp.begin(state.details.email);
    const r = await this.call('register/email-otp/request', { email: state.details.email, ...(this.otp.binding ?? {}) });
    if (!this.otp.accept(this.generation, r as RegistrationOtpIssue, started)) throw Error('Invalid verification challenge.');
  }
  private async verifyCode(state: ReviewState, code: string) {
    this.checkDraft(state); if (!this.otp.canVerify(state.details.email) || !/^[0-9]{6}$/.test(code)) throw Error('Request a new code for this Gmail address, then enter the six-digit code.');
    await this.call('register/email-otp/verify', { email: state.details.email, otp: code, ...this.otp.binding }); this.otp.verify(this.generation);
  }
  private async submitSnapshot(state: ReviewState, password: string): Promise<Record<string, unknown>> {
    this.checkConfirmed(state); if (!this.otp.canSubmit(state.details.email) || !this.otp.binding || !state.notices) throw Error('Verify the current draft email first.');
    const n = state.notices.registration_submission;
    const result = await this.call(this.correction ? 'register/intake/resubmit' : 'register/intake/submit', { schema_version: 'registration-intake.v1', ...this.draft, request_id: this.confirmed!.request_id,
      extraction_result_sha256: this.confirmed!.extraction_result_sha256, details: state.details, ...(this.correction || { password }), ...this.otp.binding, information_confirmed: true,
      submission_consent: { notice_version: n.version, notice_sha256: n.sha256, accepted: true }, corrections: this.corrections(state) });
    if (!registrationSubmissionOutcome(result)) throw Error('Unexpected registration state.'); this.reset(); return result;
  }
  private checkConfirmed(state: ReviewState) { if (!this.confirmed || this.confirmed.fingerprint !== this.fingerprint(state)) throw Error('Confirm the latest review before proceeding.'); }
  /** Step 2 needs the owned draft whose Step 1 extraction produced this review state. */
  private checkDraft(state: ReviewState) {
    if (!this.draft || !state.binding || state.binding.intake_id !== this.draft.intake_id) throw Error('Complete Step 1 ID capture first.');
    const email = state.details.email.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) throw Error('Enter a valid Gmail address.');
  }
  /** Presentation helper: the current email has a live verified proof. */
  isEmailVerified(email: string) { return this.otp.canSubmit(email); }
  reset() { this.epoch++; for (const c of this.controllers) c.abort(); this.controllers.clear(); this.busy = false; this.token = ''; this.trialGrant = ''; this.draft = null; this.ownedCase = null; this.retakeRequested = false; this.correction = null; this.evidence = ''; this.uploadAttempted = false; this.manualPhotoAttempted = false; this.qualityMessages = []; this.attemptedSides.clear(); this.uploaded = []; this.selected = null; this.confirmed = null; this.previousReview = null; this.notices = null; this.otp.reset(); }
}
