(function(){'use strict'; const __DEV__=true; const modules={"src/features/module01aIntegration/client.ts":function(exports,require,module){
"use strict";
Object.defineProperty(exports, "__esModule", { value: true });
exports.IntegrationClient = exports.INTEGRATION_BASE = exports.INTEGRATION_ORIGIN = void 0;
const reviewModel_1 = require("../registrationIntake/review/reviewModel");
const registrationOtpAttempt_1 = require("../../utils/registrationOtpAttempt");
exports.INTEGRATION_ORIGIN = 'http://127.0.0.1:33939';
exports.INTEGRATION_BASE = `${exports.INTEGRATION_ORIGIN}/api/index.php/`;
/** Fixed loopback, explicit dev opt-in, memory only. Never uses services/api or production fallback. */
class IntegrationClient {
    request;
    token = '';
    sequence = 0;
    prefix;
    draft = null;
    evidence = '';
    kind = 'national_id';
    notices = null;
    confirmed = null;
    otp = new registrationOtpAttempt_1.RegistrationOtpAttempt();
    generation = 0;
    epoch = 0;
    busy = false;
    controllers = new Set();
    previousReview = null;
    constructor(enabled, request = (url, init) => fetch(url, init)) {
        this.request = request;
        if (!__DEV__ || !enabled)
            throw Error('Synthetic integration is disabled.');
        // Request IDs are NOT credentials. Server ownership/challenge secrets remain unpredictable.
        this.prefix = Date.now().toString(16).padStart(16, '0').slice(-16);
    }
    id() { return this.prefix + (++this.sequence).toString(16).padStart(16, '0'); }
    async run(work) {
        if (this.busy)
            throw Error('A step is already running. Do not retry.');
        const epoch = this.epoch;
        this.busy = true;
        try {
            return await work();
        }
        finally {
            if (this.epoch === epoch)
                this.busy = false;
        }
    }
    policy() { return this.run(() => this.loadPolicy()); }
    start(type, uploadAccepted) { return this.run(() => this.startDraft(type, uploadAccepted)); }
    uploadAndExtract() { return this.run(() => this.extract()); }
    confirm(state, password, confirmation) { const copy = JSON.parse(JSON.stringify(state)); return this.run(() => this.confirmReview(copy, password, confirmation)); }
    requestOtp(state) { return this.run(() => this.issue(state)); }
    verify(state, code) { return this.run(() => this.verifyCode(state, code)); }
    submit(state, password) { return this.run(() => this.submitSnapshot(state, password)); }
    adminLogin(email, password) { return this.run(async () => { await this.call('login', { email, password }); const v = await this.call('csrf-token'); this.token = String(v.csrf_token); }); }
    adminVerify(code) { return this.run(async () => { await this.call('admin/auth/verify-otp', { otp: code }); const v = await this.call('csrf-token'); this.token = String(v.csrf_token); }); }
    adminQueue() { return this.run(() => this.call('admin/registration-intake/queue')); }
    logout() { return this.run(async () => { await this.call('logout', {}); this.reset(); }); }
    async call(path, data) {
        if (!/^[a-z0-9/-]+$/.test(path))
            throw Error('Invalid integration path.');
        const epoch = this.epoch;
        const timer = new AbortController();
        this.controllers.add(timer);
        const timeout = setTimeout(() => timer.abort(), 35000);
        try {
            const multipart = typeof FormData !== 'undefined' && data instanceof FormData;
            const headers = { Origin: exports.INTEGRATION_ORIGIN };
            if (data) {
                headers['X-CSRF-Token'] = this.token;
                if (!multipart)
                    headers['Content-Type'] = 'application/json';
            }
            const response = await this.request(exports.INTEGRATION_BASE + path, { method: data ? 'POST' : 'GET', credentials: 'include', headers,
                body: data ? (multipart ? data : JSON.stringify(data)) : undefined, signal: timer.signal });
            const text = await response.text();
            if (this.epoch !== epoch)
                throw Error('Interrupted step; reconcile before retrying.');
            if (text.length > 131072)
                throw Error('Response unavailable.');
            const value = JSON.parse(text);
            if (!response.ok || value.success !== true)
                throw Error(typeof value.data?.code === 'string' ? value.data.code : 'Integration step denied.');
            if (!value.data || typeof value.data !== 'object')
                throw Error('Invalid integration response.');
            return value.data;
        }
        finally {
            clearTimeout(timeout);
            this.controllers.delete(timer);
        }
    }
    async loadPolicy() {
        const csrf = await this.call('csrf-token');
        if (typeof csrf.csrf_token !== 'string' || !/^[a-f0-9]{64}$/.test(csrf.csrf_token))
            throw Error('Security token unavailable.');
        this.token = csrf.csrf_token;
        const policy = await this.call('register/intake-policy');
        if (policy.synthetic_only !== true)
            throw Error('Synthetic profile required.');
        const checked = (0, reviewModel_1.setNotices)((0, reviewModel_1.initialReview)(), policy.notices);
        this.notices = checked.notices;
        return this.notices;
    }
    async startDraft(type, uploadAccepted) {
        if (!this.notices || uploadAccepted !== true || !['national_id', 'drivers_license'].includes(type) || this.draft)
            throw Error('Select a candidate and explicitly permit synthetic processing.');
        const notice = this.notices.upload_ocr;
        this.kind = type;
        const draft = await this.call('register/intake', { schema_version: 'registration-intake.v1', request_id: this.id(), id_type: type,
            profile_id: type === 'national_id' ? 'synthetic-national-front' : 'synthetic-driver-front', upload_consent: { notice_version: notice.version, notice_sha256: notice.sha256, accepted: true } });
        if (typeof draft.intake_id !== 'string' || !/^[a-f0-9]{32}$/.test(draft.intake_id) || draft.revision !== 1)
            throw Error('Invalid draft.');
        this.draft = { intake_id: draft.intake_id, revision: 1 };
    }
    async extract() {
        if (!this.draft || !this.notices || this.evidence)
            throw Error('A fresh draft is required. Do not replay an upload.');
        const kind = this.kind === 'national_id' ? 'national' : 'driver';
        const epoch = this.epoch;
        const controller = new AbortController();
        this.controllers.add(controller);
        const timeout = setTimeout(() => controller.abort(), 35000);
        let fixture;
        try {
            const response = await this.request(`${exports.INTEGRATION_BASE}register/intake/synthetic-fixture?kind=${kind}`, { credentials: 'include', signal: controller.signal });
            if (!response.ok)
                throw Error('Synthetic fixture unavailable.');
            fixture = await response.blob();
            if (this.epoch !== epoch)
                throw Error('Interrupted capture.');
            if (fixture.size < 1 || fixture.size > 4000000 || fixture.type !== 'image/png')
                throw Error('Invalid synthetic fixture.');
        }
        finally {
            clearTimeout(timeout);
            this.controllers.delete(controller);
        }
        const form = new FormData();
        form.append('intake_id', this.draft.intake_id);
        form.append('revision', '1');
        form.append('request_id', this.id());
        form.append('side', 'front');
        form.append('capture_source', 'gallery');
        form.append('image', fixture, 'synthetic.png');
        const stored = await this.call('register/intake/evidence', form);
        if (typeof stored.evidence_id !== 'string' || !/^[a-f0-9]{32}$/.test(stored.evidence_id))
            throw Error('Invalid evidence reference.');
        this.evidence = stored.evidence_id;
        const result = await this.call('register/intake/extract', { ...this.draft, request_id: this.id(), evidence_id: this.evidence });
        const a = result.autofill;
        return (0, reviewModel_1.mergeAutofill)((0, reviewModel_1.consent)((0, reviewModel_1.setNotices)((0, reviewModel_1.initialReview)(), this.notices), 'upload_ocr', true), result.autofill, { ...this.draft, evidence_id: this.evidence, extraction_id: a.extraction_id, result_sha256: a.result_sha256, idType: this.kind });
    }
    corrections(state) { return Object.fromEntries(Object.entries(state.reasons).map(([field, reason]) => [field, { reason }])); }
    fingerprint(state) { return JSON.stringify([state.details, this.corrections(state), state.informationConfirmed, state.finalAccepted, state.uploadAccepted]); }
    async confirmReview(state, password, confirmation) {
        const errors = (0, reviewModel_1.validateReview)(state, password, confirmation, new Date().toISOString().slice(0, 10));
        if (Object.keys(errors).length)
            throw Error('Complete fields, reasons and both acknowledgments first.');
        if (!this.draft || !state.binding || state.binding.intake_id !== this.draft.intake_id || !state.notices)
            throw Error('Stale review.');
        const n = state.notices.registration_submission;
        const r = await this.call('register/intake/review', { ...this.draft, request_id: this.id(), evidence_id: this.evidence,
            extraction_id: state.binding.extraction_id, result_sha256: state.binding.result_sha256, previous_review_id: this.previousReview, details: state.details, corrections: this.corrections(state), information_confirmed: true,
            submission_consent: { notice_version: n.version, notice_sha256: n.sha256, accepted: true } });
        if (typeof r.extraction_result_sha256 !== 'string' || !/^[a-f0-9]{64}$/.test(r.extraction_result_sha256))
            throw Error('Submission digest unavailable.');
        if (typeof r.review_id !== 'string' || !/^[a-f0-9]{32}$/.test(r.review_id))
            throw Error('Review receipt unavailable.');
        this.previousReview = r.review_id;
        this.confirmed = { extraction_result_sha256: r.extraction_result_sha256, request_id: this.id(), fingerprint: this.fingerprint(state) };
        this.otp.reset();
    }
    async issue(state) {
        this.checkConfirmed(state);
        const started = Date.now();
        this.generation = this.otp.begin(state.details.email);
        const r = await this.call('register/email-otp/request', { email: state.details.email, ...(this.otp.binding ?? {}) });
        if (!this.otp.accept(this.generation, r, started))
            throw Error('Invalid verification challenge.');
    }
    async verifyCode(state, code) {
        this.checkConfirmed(state);
        if (!this.otp.binding || !/^[0-9]{6}$/.test(code))
            throw Error('Enter the test-controlled six-digit code.');
        await this.call('register/email-otp/verify', { email: state.details.email, otp: code, ...this.otp.binding });
        this.otp.verify(this.generation);
    }
    async submitSnapshot(state, password) {
        this.checkConfirmed(state);
        if (!this.otp.canSubmit(state.details.email) || !this.otp.binding || !state.notices)
            throw Error('Verify the current draft email first.');
        const n = state.notices.registration_submission;
        const result = await this.call('register/intake/submit', { schema_version: 'registration-intake.v1', ...this.draft, request_id: this.confirmed.request_id,
            extraction_result_sha256: this.confirmed.extraction_result_sha256, details: state.details, password, ...this.otp.binding, information_confirmed: true,
            submission_consent: { notice_version: n.version, notice_sha256: n.sha256, accepted: true }, corrections: this.corrections(state) });
        if (result.registration_status !== 'pending' || result.automatic_activation !== false)
            throw Error('Unexpected registration state.');
        this.reset();
        return result;
    }
    checkConfirmed(state) { if (!this.confirmed || this.confirmed.fingerprint !== this.fingerprint(state)) {
        this.otp.reset();
        throw Error('Confirm the latest review before proceeding.');
    } }
    reset() { this.epoch++; for (const c of this.controllers)
        c.abort(); this.controllers.clear(); this.busy = false; this.token = ''; this.draft = null; this.evidence = ''; this.confirmed = null; this.previousReview = null; this.notices = null; this.otp.reset(); }
}
exports.IntegrationClient = IntegrationClient;

},
"src/features/registrationIntake/review/reviewModel.ts":function(exports,require,module){
"use strict";
Object.defineProperty(exports, "__esModule", { value: true });
exports.REASONS = exports.OCR_FIELDS = exports.DETAIL_FIELDS = void 0;
exports.safeText = safeText;
exports.passwordError = passwordError;
exports.parseAutofill = parseAutofill;
exports.initialReview = initialReview;
exports.invalidateReview = invalidateReview;
exports.editField = editField;
exports.mergeAutofill = mergeAutofill;
exports.setNotices = setNotices;
exports.consent = consent;
exports.changedIdentity = changedIdentity;
exports.validateReview = validateReview;
exports.DETAIL_FIELDS = ['first_name', 'middle_name', 'last_name', 'suffix', 'email', 'phone_number', 'birthdate', 'place_of_birth', 'gender', 'house_no', 'address', 'purok', 'id_number'];
exports.OCR_FIELDS = ['first_name', 'middle_name', 'last_name', 'suffix', 'birthdate', 'address', 'id_number'];
const OBSERVATIONS = ['full_name', 'first_name', 'middle_name', 'last_name', 'suffix', 'address', 'birthdate', 'id_number'];
exports.REASONS = ['ocr_reading_error', 'information_changed', 'not_on_id', 'other'];
const id = (v, size = 32) => typeof v === 'string' && new RegExp(`^[a-f0-9]{${size}}$`).test(v);
const object = (v) => v !== null && typeof v === 'object' && !Array.isArray(v);
const own = (v, key) => Object.prototype.hasOwnProperty.call(v, key);
function closed(v, keys, required = true) {
    if (!object(v) || Object.keys(v).some(k => !keys.includes(k)) || (required && keys.some(k => !own(v, k))))
        throw Error('INVALID_REVIEW_CONTRACT');
    for (const key in v)
        if (!own(v, key))
            throw Error('INVALID_REVIEW_CONTRACT');
}
function safeText(v) {
    return typeof v === 'string' && !/[\p{Cc}\p{Zl}\p{Zp}]/u.test(v) && Array.from(v).every(c => { const n = c.codePointAt(0); return n < 0xd800 || n > 0xdfff; });
}
function passwordError(value) {
    if (!safeText(value))
        return 'Use valid Unicode characters without control characters.';
    const points = Array.from(value);
    const bytes = points.reduce((n, c) => { const p = c.codePointAt(0); return n + (p < 0x80 ? 1 : p < 0x800 ? 2 : p < 0x10000 ? 3 : 4); }, 0);
    return points.length < 8 || bytes > 72 ? 'Use at least 8 Unicode characters and no more than 72 UTF-8 bytes.' : null;
}
function parseAutofill(value, expected) {
    closed(value, ['schema_version', 'intake_id', 'revision', 'extraction_id', 'evidence_id', 'suggested_values', 'observations', 'review_fields', 'resident_confirmation_required', 'authenticity_verified', 'contact_password_and_required_completion', 'automatic_activation', 'parser_version', 'result_sha256']);
    if (value.schema_version !== 'registration-intake.autofill.v1' || value.resident_confirmation_required !== true || value.authenticity_verified !== false || value.automatic_activation !== false
        || value.parser_version !== 'synthetic-labeled-v1' || value.contact_password_and_required_completion !== 'resident_input_required'
        || !['national_id', 'drivers_license'].includes(expected.idType))
        throw Error('INVALID_REVIEW_CONTRACT');
    for (const key of ['intake_id', 'evidence_id', 'extraction_id', 'result_sha256'])
        if (!id(value[key], key === 'result_sha256' ? 64 : 32) || value[key] !== expected[key])
            throw Error('STALE_REVIEW_BINDING');
    if (!Number.isInteger(value.revision) || value.revision !== expected.revision || expected.revision < 1 || expected.revision > 10)
        throw Error('STALE_REVIEW_BINDING');
    closed(value.observations, OBSERVATIONS);
    closed(value.suggested_values, exports.OCR_FIELDS, false);
    const suggestions = value.suggested_values;
    for (const field of OBSERVATIONS) {
        const f = value.observations[field];
        closed(f, ['value', 'quality', 'source']);
        closed(f.source, ['evidence_id', 'side', 'label', 'line']);
        if (!['observed', 'ambiguous', 'missing'].includes(f.quality) || f.source.evidence_id !== expected.evidence_id || f.source.side !== 'front'
            || (f.value !== null && (!safeText(f.value) || !f.value.trim() || Array.from(f.value).length > (field === 'address' ? 2000 : 120)))
            || (f.quality === 'observed' ? f.value === null : f.value !== null)
            || (f.source.label !== null && (!safeText(f.source.label) || f.source.label.length > 120))
            || (f.source.line !== null && (!Number.isInteger(f.source.line) || f.source.line < 1 || f.source.line > 512)))
            throw Error('INVALID_REVIEW_CONTRACT');
        if (exports.OCR_FIELDS.includes(field)) {
            if (f.quality === 'observed' ? suggestions[field] !== f.value : own(suggestions, field))
                throw Error('FORGED_OCR_SUGGESTION');
        }
    }
    if (!Array.isArray(value.review_fields) || value.review_fields.some(f => typeof f !== 'string' || !exports.OCR_FIELDS.includes(f))
        || new Set(value.review_fields).size !== value.review_fields.length)
        throw Error('INVALID_REVIEW_CONTRACT');
    for (const field of exports.OCR_FIELDS)
        if (value.observations[field].quality === 'observed' ? value.review_fields.includes(field) : !value.review_fields.includes(field))
            throw Error('INVALID_REVIEW_CONTRACT');
    const copy = JSON.parse(JSON.stringify(value));
    for (const observation of Object.values(copy.observations)) {
        Object.freeze(observation.source);
        Object.freeze(observation);
    }
    Object.freeze(copy.observations);
    Object.freeze(copy.suggested_values);
    Object.freeze(copy.review_fields);
    return Object.freeze(copy);
}
function initialReview() {
    return { binding: null, source: null, details: Object.fromEntries(exports.DETAIL_FIELDS.map(k => [k, ''])), touched: {}, reasons: {}, history: [], notices: null,
        uploadAccepted: false, finalAccepted: false, informationConfirmed: false, prepared: false };
}
function invalidateReview(state) { return { ...state, finalAccepted: false, informationConfirmed: false, prepared: false }; }
function editField(state, field, value) {
    if (!exports.DETAIL_FIELDS.includes(field) || typeof value !== 'string')
        throw Error('INVALID_REVIEW_FIELD');
    const existing = state.history.find(h => h.field === field);
    return { ...invalidateReview(state), details: { ...state.details, [field]: value }, touched: { ...state.touched, [field]: true },
        history: [...state.history.filter(h => h.field !== field), { field, previous: existing?.previous ?? state.details[field], value }] };
}
function mergeAutofill(state, raw, binding) {
    const parsed = parseAutofill(raw, binding);
    if (state.binding && JSON.stringify(state.binding) !== JSON.stringify(binding))
        throw Error('STALE_REVIEW_BINDING');
    if (state.source) {
        if (JSON.stringify(parsed) !== JSON.stringify(state.source))
            throw Error('CONFLICTING_OCR_RESULT');
        return state;
    }
    const details = { ...state.details };
    for (const field of exports.OCR_FIELDS)
        if (!state.touched[field] && own(parsed.suggested_values, field))
            details[field] = parsed.suggested_values[field];
    return { ...invalidateReview(state), details, binding: { ...binding }, source: parsed };
}
function setNotices(state, value) {
    if (value === null)
        return { ...invalidateReview(state), notices: null, uploadAccepted: false };
    closed(value, ['upload_ocr', 'registration_submission']);
    for (const purpose of ['upload_ocr', 'registration_submission']) {
        const notice = value[purpose];
        closed(notice, ['version', 'sha256', 'body']);
        if (!safeText(notice.version) || !notice.version.trim() || notice.version.length > 64 || !id(notice.sha256, 64)
            || typeof notice.body !== 'string' || !notice.body.trim() || notice.body.length > 10000 || /\0/.test(notice.body))
            throw Error('INVALID_NOTICE');
    }
    if (JSON.stringify(state.notices) === JSON.stringify(value))
        return state;
    return { ...invalidateReview(state), notices: JSON.parse(JSON.stringify(value)), uploadAccepted: false };
}
function consent(state, purpose, accepted) {
    if (!state.notices || !['upload_ocr', 'registration_submission'].includes(purpose) || typeof accepted !== 'boolean')
        throw Error('NOTICE_UNAVAILABLE');
    if (purpose === 'upload_ocr')
        return { ...invalidateReview(state), uploadAccepted: accepted };
    return { ...state, finalAccepted: accepted, prepared: false };
}
function changedIdentity(state, field) {
    if (!exports.OCR_FIELDS.includes(field))
        return false;
    const observed = state.source?.observations[field];
    const compare = (s) => s === null ? null : s.trim().replace(/\s+/gu, ' ').toLocaleLowerCase('en');
    const entered = state.details[field].trim() ? state.details[field] : null;
    return observed?.quality === 'observed' ? compare(entered) !== compare(observed.value) : entered !== null;
}
function validateReview(state, password, confirmation, today) {
    try {
        closed(state.details, exports.DETAIL_FIELDS);
    }
    catch {
        return { _request: 'Unsupported registration fields.' };
    }
    const errors = {};
    const limits = { first_name: 100, middle_name: 100, last_name: 100, suffix: 20, email: 150, phone_number: 20, birthdate: 10, place_of_birth: 150, gender: 20, house_no: 50, address: 2000, purok: 100, id_number: 100 };
    for (const field of exports.DETAIL_FIELDS)
        if (!safeText(state.details[field]) || Array.from(state.details[field]).length > limits[field])
            errors[field] = `Use valid text within ${limits[field]} characters.`;
    for (const field of ['first_name', 'last_name', 'email', 'phone_number'])
        if (!state.details[field].trim())
            errors[field] = 'This field is required.';
    const full = ['first_name', 'middle_name', 'last_name', 'suffix'].map(k => state.details[k]).filter(v => v.trim()).join(' ');
    if (Array.from(full).length > 120)
        errors.first_name = 'Your combined name must fit within 120 characters.';
    const email = state.details.email.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) || email.toLowerCase().endsWith('@demo.invalid'))
        errors.email = 'Enter a valid email, within 150 characters. Email verification comes later.';
    if (!/^(?:09[0-9]{9}|639[0-9]{9})$/.test(state.details.phone_number.replace(/[^0-9]/g, '')))
        errors.phone_number = 'Enter a valid Philippine mobile number.';
    const date = state.details.birthdate;
    if (date) {
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
        const d = new Date(`${date}T00:00:00Z`);
        if (!match || Number(match[1]) < 1 || !Number.isFinite(d.getTime()) || d.toISOString().slice(0, 10) !== date || date > today)
            errors.birthdate = 'Enter a real YYYY-MM-DD birthdate that is not in the future.';
    }
    if (state.binding?.idType === 'national_id' && state.details.id_number.trim() && !/^[0-9 -]+$/.test(state.details.id_number))
        errors.id_number = 'Use the 16-digit PCN, never a PSN.';
    if (state.binding?.idType === 'national_id' && state.details.id_number.trim() && state.details.id_number.replace(/[ -]/g, '').length !== 16)
        errors.id_number = 'Use the 16-digit PCN, never a PSN.';
    const passwordMessage = passwordError(password);
    if (passwordMessage)
        errors.password = passwordMessage;
    if (password !== confirmation)
        errors.confirmPassword = 'Passwords do not match.';
    for (const field of exports.OCR_FIELDS)
        if (changedIdentity(state, field) && !exports.REASONS.includes(state.reasons[field]))
            errors[`corrections.${field}`] = 'Choose a correction or manual-entry reason.';
    if (!state.source || !state.binding)
        errors.source = 'Load the current authorized OCR result first.';
    if (!state.notices || !state.uploadAccepted || !state.finalAccepted)
        errors.consent = 'Both current, separate development acknowledgments are required.';
    if (!state.informationConfirmed)
        errors.informationConfirmed = 'Review and confirm this information.';
    if (state.prepared)
        errors.duplicate = 'This local review is already prepared. Nothing was submitted.';
    return errors;
}

},
"src/utils/registrationOtpAttempt.ts":function(exports,require,module){
"use strict";
Object.defineProperty(exports, "__esModule", { value: true });
exports.RegistrationOtpAttempt = void 0;
/** Memory only: restored login cookies and app restarts never restore proof. */
class RegistrationOtpAttempt {
    binding = null;
    generation = 0;
    email = '';
    verified = false;
    expiresAt = 0;
    reset() {
        this.generation++;
        this.binding = null;
        this.email = '';
        this.verified = false;
        this.expiresAt = 0;
    }
    begin(email) {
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
    accept(generation, data, startedAt) {
        if (generation !== this.generation || !data
            || typeof data.registration_challenge_id !== 'string'
            || typeof data.registration_attempt_id !== 'string'
            || !/^[1-9][0-9]{0,19}$/.test(data.registration_challenge_id)
            || !/^[a-f0-9]{64}$/.test(data.registration_attempt_id)
            || !Number.isFinite(data.expires_in) || data.expires_in <= 0)
            return false;
        this.binding = {
            registration_challenge_id: data.registration_challenge_id,
            registration_attempt_id: data.registration_attempt_id,
        };
        // Starting at request time is conservative if delivery is slow.
        this.expiresAt = startedAt + data.expires_in * 1000;
        return true;
    }
    verify(generation) {
        if (generation === this.generation && this.binding)
            this.verified = true;
    }
    canSubmit(email, now = Date.now()) {
        return this.binding !== null && this.verified && now < this.expiresAt
            && email.trim().toLowerCase() === this.email;
    }
}
exports.RegistrationOtpAttempt = RegistrationOtpAttempt;

}},cache={}; function load(id){if(cache[id])return cache[id].exports;const m={exports:{}};cache[id]=m;modules[id](m.exports,name=>{const p=id.split('/');p.pop();for(const n of name.split('/')){if(n==='..')p.pop();else if(n!=='.')p.push(n);}return load(p.join('/')+'.ts');},m);return m.exports;} window.Module01A={client:load("src/features/module01aIntegration/client.ts"),review:load("src/features/registrationIntake/review/reviewModel.ts")};})();
/* Browser-only adapter over the same SDK54 IntegrationClient and Group D model. No independent validation/backend. */
(() => {
  'use strict';
  const { IntegrationClient } = window.Module01A.client; const m = window.Module01A.review;
  const c = new IntegrationClient(true); let s = m.initialReview(); let busy = false; let generation = 0;
  const el = id => document.getElementById(id); const value = id => el(id).value;
  function sync() {
    if (s.notices) { s = m.consent(s, 'registration_submission', el('final').checked); s = { ...s, informationConfirmed: el('confirmed').checked }; }
  }
  function render() {
    el('fields').replaceChildren();
    for (const field of m.DETAIL_FIELDS) {
      const label = document.createElement('label'); label.textContent = field;
      const source = document.createElement('small'); source.textContent = s.source?.suggested_values[field] ? 'Original OCR: ' + s.source.suggested_values[field] : 'Resident-entered / missing OCR';
      const input = document.createElement('input'); input.value = s.details[field]; input.autocomplete = 'off'; input.dataset.field = field;
      input.addEventListener('change', () => { s = m.editField(s, field, input.value); el('confirmed').checked = el('final').checked = false; render(); });
      label.append(source, input);
      if (m.changedIdentity(s, field)) {
        const select = document.createElement('select'); const empty = new Option('Choose correction/manual-entry reason', ''); select.append(empty);
        for (const reason of m.REASONS) select.append(new Option(reason, reason)); select.value = s.reasons[field] || '';
        select.addEventListener('change', () => { s = { ...s, reasons: { ...s.reasons, [field]: select.value }, finalAccepted: false, informationConfirmed: false }; el('confirmed').checked = el('final').checked = false; }); label.append(select);
      } el('fields').append(label);
    }
  }
  function bind(id, work) { el(id).addEventListener('click', async () => {
    if (busy) return; busy = true; const current = generation; document.querySelectorAll('button,input,select').forEach(n => { n.disabled = true; });
    try { await work(); if (current === generation) el('message').textContent = 'Step completed. Still synthetic and pending-only.'; }
    catch (e) { if (current === generation) el('message').textContent = e.message || 'Step denied. Reconcile uncertain writes before retrying.'; }
    finally { busy = false; document.querySelectorAll('button,input,select').forEach(n => { n.disabled = false; }); }
  }); }
  bind('policy', async () => { const notices = await c.policy(); s = m.setNotices(s, notices); el('notices').textContent = Object.values(notices).map(n => n.version + '\n' + n.body).join('\n\n'); el('upload').checked = el('final').checked = el('confirmed').checked = false; });
  bind('extract', async () => { if (!el('upload').checked) throw Error('Explicit synthetic upload permission required.'); await c.start(value('kind'), true); s = await c.uploadAndExtract(); render(); });
  bind('review', async () => { sync(); const errors = m.validateReview(s, value('password'), value('confirmation'), new Date().toISOString().slice(0, 10)); if (Object.keys(errors).length) { el('result').textContent = JSON.stringify(errors, null, 2); throw Error('Review field errors.'); } await c.confirm(s, value('password'), value('confirmation')); });
  bind('issue', async () => { sync(); await c.requestOtp(s); el('result').textContent = 'Fake OTP saved only in private lab inbox. No email sent.'; });
  bind('verify', async () => { sync(); const code = value('otp'); el('otp').value = ''; await c.verify(s, code); });
  bind('submit', async () => { sync(); const r = await c.submit(s, value('password')); el('password').value = el('confirmation').value = ''; el('result').textContent = JSON.stringify(r, null, 2); });
  bind('admin-login', async () => { await c.policy(); const password = value('admin-password'); el('admin-password').value = ''; await c.adminLogin(value('admin-email'), password); });
  bind('admin-verify', async () => { const code = value('admin-otp'); el('admin-otp').value = ''; await c.adminVerify(code); });
  bind('queue', async () => { el('result').textContent = JSON.stringify(await c.adminQueue(), null, 2); });
  bind('logout', async () => { await c.logout(); });
  window.addEventListener('pagehide', () => { generation++; c.reset(); for (const id of ['password','confirmation','otp','admin-password','admin-otp']) el(id).value = ''; });
  render();
})();
