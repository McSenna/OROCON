export const DETAIL_FIELDS = ['first_name', 'middle_name', 'last_name', 'suffix', 'email', 'phone_number', 'birthdate', 'place_of_birth', 'gender', 'house_no', 'address', 'purok', 'id_number'] as const;
export const OCR_FIELDS = ['first_name', 'middle_name', 'last_name', 'suffix', 'birthdate', 'address', 'id_number', 'gender'] as const;
const OBSERVATIONS = ['full_name', 'first_name', 'middle_name', 'last_name', 'suffix', 'address', 'birthdate', 'id_number', 'gender'] as const;
export const REASONS = ['ocr_reading_error', 'information_changed', 'not_on_id', 'other'] as const;
export type Field = typeof DETAIL_FIELDS[number];
export type Purpose = 'upload_ocr' | 'registration_submission';
export type Notice = { version: string; sha256: string; body: string };
export type Notices = Record<Purpose, Notice>;
export type EvidenceSource = { evidence_id: string; side: 'front' | 'back'; extraction_id: string };
export type Binding = { intake_id: string; revision: number; evidence_id: string; extraction_id: string; result_sha256: string; idType: 'national_id' | 'postal_id' | 'drivers_license'; parserVersion?: 'synthetic-labeled-v1' | 'approved-profile-labels-v1'; primarySide?: 'front' | 'back'; evidenceSources?: EvidenceSource[]; syntheticPostalProfile?: boolean };
type Observation = { value: string | null; quality: 'observed' | 'ambiguous' | 'missing'; source: { evidence_id: string; side: 'front' | 'back'; label: string | null; line: number | null } };
export type Autofill = { schema_version: 'registration-intake.autofill.v1'; intake_id: string; revision: number; evidence_id: string; extraction_id: string; result_sha256: string; evidence_sources?: EvidenceSource[];
  suggested_values: Partial<Record<Field, string>>; observations: Record<typeof OBSERVATIONS[number], Observation>; review_fields: string[];
  resident_confirmation_required: true; authenticity_verified: false; automatic_activation: false; parser_version: string; contact_password_and_required_completion: string };
export type ReviewState = { binding: Binding | null; source: Autofill | null; details: Record<Field, string>; touched: Partial<Record<Field, boolean>>;
  reasons: Partial<Record<Field, typeof REASONS[number]>>; history: { field: Field; previous: string; value: string }[];
  notices: Notices | null; uploadAccepted: boolean; finalAccepted: boolean; informationConfirmed: boolean; prepared: boolean };
const id = (v: unknown, size = 32): v is string => typeof v === 'string' && new RegExp(`^[a-f0-9]{${size}}$`).test(v);
const object = (v: unknown): v is Record<string, unknown> => v !== null && typeof v === 'object' && !Array.isArray(v);
const own = (v: object, key: string) => Object.prototype.hasOwnProperty.call(v, key);
function closed(v: unknown, keys: readonly string[], required = true): asserts v is Record<string, unknown> {
  if (!object(v) || Object.keys(v).some(k => !keys.includes(k)) || (required && keys.some(k => !own(v, k)))) throw Error('INVALID_REVIEW_CONTRACT');
  for (const key in v) if (!own(v, key)) throw Error('INVALID_REVIEW_CONTRACT');
}
export function safeText(v: unknown): v is string {
  return typeof v === 'string' && !/[\p{Cc}\p{Zl}\p{Zp}]/u.test(v) && Array.from(v).every(c => { const n = c.codePointAt(0)!; return n < 0xd800 || n > 0xdfff; });
}
export function passwordError(value: unknown): string | null {
  if (!safeText(value)) return 'Use valid Unicode characters without control characters.';
  const points = Array.from(value); const bytes = points.reduce((n, c) => { const p = c.codePointAt(0)!; return n + (p < 0x80 ? 1 : p < 0x800 ? 2 : p < 0x10000 ? 3 : 4); }, 0);
  return points.length < 8 || bytes > 72 ? 'Use at least 8 Unicode characters and no more than 72 UTF-8 bytes.' : null;
}
export function parseAutofill(value: unknown, expected: Binding): Autofill {
  const keys = ['schema_version', 'intake_id', 'revision', 'extraction_id', 'evidence_id', 'suggested_values', 'observations', 'review_fields', 'resident_confirmation_required', 'authenticity_verified', 'contact_password_and_required_completion', 'automatic_activation', 'parser_version', 'result_sha256'];
  if (expected.evidenceSources && expected.evidenceSources.length > 1) keys.push('evidence_sources');
  closed(value, keys);
  const approvedParser = expected.parserVersion === 'approved-profile-labels-v1';
  if (value.schema_version !== 'registration-intake.autofill.v1' || value.resident_confirmation_required !== true || value.authenticity_verified !== false || value.automatic_activation !== false
    || value.parser_version !== (approvedParser ? 'approved-profile-labels-v1' : 'synthetic-labeled-v1') || value.contact_password_and_required_completion !== 'resident_input_required'
    || !(approvedParser || expected.syntheticPostalProfile === true ? ['national_id', 'postal_id', 'drivers_license'] : ['national_id', 'drivers_license']).includes(expected.idType)) throw Error('INVALID_REVIEW_CONTRACT');
  for (const key of ['intake_id', 'evidence_id', 'extraction_id', 'result_sha256'] as const)
    if (!id(value[key], key === 'result_sha256' ? 64 : 32) || value[key] !== expected[key]) throw Error('STALE_REVIEW_BINDING');
  if (!Number.isInteger(value.revision) || value.revision !== expected.revision || expected.revision < 1 || expected.revision > 10) throw Error('STALE_REVIEW_BINDING');
  closed(value.observations, OBSERVATIONS, false); closed(value.suggested_values, OCR_FIELDS, false);
  const suggestions = value.suggested_values;
  const sources = expected.evidenceSources ?? [{ evidence_id: expected.evidence_id, extraction_id: expected.extraction_id, side: expected.primarySide ?? 'front' }];
  if (sources.length > 1) {
    if (!approvedParser || sources.length !== 2 || !Array.isArray(value.evidence_sources) || value.evidence_sources.length !== sources.length
      || new Set(sources.map(s => s.evidence_id)).size !== sources.length || new Set(sources.map(s => s.side)).size !== sources.length)
      throw Error('STALE_REVIEW_BINDING');
    for (const source of sources) if (!id(source.evidence_id) || !id(source.extraction_id) || !['front', 'back'].includes(source.side)
      || !value.evidence_sources.some(v => object(v) && Object.keys(v).length === 3 && v.evidence_id === source.evidence_id && v.side === source.side && v.extraction_id === source.extraction_id)) throw Error('STALE_REVIEW_BINDING');
  }
  for (const field of OBSERVATIONS) {
    if (!own(value.observations, field)) {
      if (field === 'gender') continue;
      throw Error('INVALID_REVIEW_CONTRACT');
    }
    const f = value.observations[field]; closed(f, ['value', 'quality', 'source']); closed(f.source, ['evidence_id', 'side', 'label', 'line']); const source = f.source;
    if (!['observed', 'ambiguous', 'missing'].includes(f.quality as string) || !sources.some(s => source.evidence_id === s.evidence_id && source.side === s.side)
      || (f.value !== null && (!safeText(f.value) || !f.value.trim() || Array.from(f.value).length > (field === 'address' ? 2000 : 120)))
      || (f.quality === 'observed' ? f.value === null : f.value !== null)
      || (f.source.label !== null && (!safeText(f.source.label) || f.source.label.length > 120))
      || (f.source.line !== null && (!Number.isInteger(f.source.line) || (f.source.line as number) < 1 || (f.source.line as number) > 512))) throw Error('INVALID_REVIEW_CONTRACT');
    if ((OCR_FIELDS as readonly string[]).includes(field)) {
      if (f.quality === 'observed' ? suggestions[field] !== f.value : own(suggestions, field)) throw Error('FORGED_OCR_SUGGESTION');
    }
  }
  if (!Array.isArray(value.review_fields) || value.review_fields.some(f => typeof f !== 'string' || !(OCR_FIELDS as readonly string[]).includes(f))
    || new Set(value.review_fields).size !== value.review_fields.length) throw Error('INVALID_REVIEW_CONTRACT');
  for (const field of OCR_FIELDS) {
    if (!own(value.observations, field)) {
      if (field === 'gender') continue;
      throw Error('INVALID_REVIEW_CONTRACT');
    }
    if ((value.observations[field] as Record<string, unknown>).quality === 'observed' ? value.review_fields.includes(field) : !value.review_fields.includes(field)) throw Error('INVALID_REVIEW_CONTRACT');
  }
  const copy = JSON.parse(JSON.stringify(value)) as Autofill;
  for (const observation of Object.values(copy.observations)) { Object.freeze(observation.source); Object.freeze(observation); }
  Object.freeze(copy.observations); Object.freeze(copy.suggested_values); Object.freeze(copy.review_fields);
  if (copy.evidence_sources) { copy.evidence_sources.forEach(Object.freeze); Object.freeze(copy.evidence_sources); }
  return Object.freeze(copy);
}
export function initialReview(): ReviewState {
  return { binding: null, source: null, details: Object.fromEntries(DETAIL_FIELDS.map(k => [k, ''])) as Record<Field, string>, touched: {}, reasons: {}, history: [], notices: null,
    uploadAccepted: false, finalAccepted: false, informationConfirmed: false, prepared: false };
}
export function invalidateReview(state: ReviewState): ReviewState { return { ...state, finalAccepted: false, informationConfirmed: false, prepared: false }; }
export function editField(state: ReviewState, field: Field, value: string): ReviewState {
  if (!DETAIL_FIELDS.includes(field) || typeof value !== 'string') throw Error('INVALID_REVIEW_FIELD');
  const existing = state.history.find(h => h.field === field);
  return { ...invalidateReview(state), details: { ...state.details, [field]: value }, touched: { ...state.touched, [field]: true },
    history: [...state.history.filter(h => h.field !== field), { field, previous: existing?.previous ?? state.details[field], value }] };
}
export function mergeAutofill(state: ReviewState, raw: unknown, binding: Binding): ReviewState {
  const parsed = parseAutofill(raw, binding);
  if (state.binding && JSON.stringify(state.binding) !== JSON.stringify(binding)) throw Error('STALE_REVIEW_BINDING');
  if (state.source) { if (JSON.stringify(parsed) !== JSON.stringify(state.source)) throw Error('CONFLICTING_OCR_RESULT'); return state; }
  const details = { ...state.details };
  for (const field of OCR_FIELDS) if (!state.touched[field] && own(parsed.suggested_values, field)) details[field] = parsed.suggested_values[field]!;
  const bound = { ...binding, ...(binding.evidenceSources ? { evidenceSources: binding.evidenceSources.map(s => Object.freeze({ ...s })) } : {}) };
  if (bound.evidenceSources) Object.freeze(bound.evidenceSources);
  return { ...invalidateReview(state), details, binding: Object.freeze(bound), source: parsed };
}
export function setNotices(state: ReviewState, value: unknown): ReviewState {
  if (value === null) return { ...invalidateReview(state), notices: null, uploadAccepted: false };
  closed(value, ['upload_ocr', 'registration_submission']);
  for (const purpose of ['upload_ocr', 'registration_submission']) {
    const notice = value[purpose]; closed(notice, ['version', 'sha256', 'body']);
    if (!safeText(notice.version) || !notice.version.trim() || notice.version.length > 64 || !id(notice.sha256, 64)
      || typeof notice.body !== 'string' || !notice.body.trim() || notice.body.length > 10000 || /\0/.test(notice.body)) throw Error('INVALID_NOTICE');
  }
  if (JSON.stringify(state.notices) === JSON.stringify(value)) return state;
  return { ...invalidateReview(state), notices: JSON.parse(JSON.stringify(value)) as Notices, uploadAccepted: false };
}
export function consent(state: ReviewState, purpose: Purpose, accepted: boolean): ReviewState {
  if (!state.notices || !['upload_ocr', 'registration_submission'].includes(purpose) || typeof accepted !== 'boolean') throw Error('NOTICE_UNAVAILABLE');
  if (purpose === 'upload_ocr') return { ...invalidateReview(state), uploadAccepted: accepted };
  return { ...state, finalAccepted: accepted, prepared: false };
}
export function changedIdentity(state: ReviewState, field: Field): boolean {
  if (!(OCR_FIELDS as readonly string[]).includes(field)) return false;
  const observed = state.source?.observations[field as typeof OCR_FIELDS[number]];
  const compare = (s: string | null) => s === null ? null : s.trim().replace(/\s+/gu, ' ').toLocaleLowerCase('en');
  const entered = state.details[field].trim() ? state.details[field] : null;
  return observed?.quality === 'observed' ? compare(entered) !== compare(observed.value) : entered !== null;
}
export function validateReview(state: ReviewState, password: string, confirmation: string, today: string, requirePassword = true): Record<string, string> {
  try { closed(state.details, DETAIL_FIELDS); } catch { return { _request: 'Unsupported registration fields.' }; }
  const errors: Record<string, string> = {}; const limits: Record<Field, number> = { first_name: 100, middle_name: 100, last_name: 100, suffix: 20, email: 150, phone_number: 20, birthdate: 10, place_of_birth: 150, gender: 20, house_no: 50, address: 2000, purok: 100, id_number: 100 };
  for (const field of DETAIL_FIELDS) if (!safeText(state.details[field]) || Array.from(state.details[field]).length > limits[field]) errors[field] = `Use valid text within ${limits[field]} characters.`;
  for (const field of ['first_name', 'last_name', 'email', 'phone_number'] as const) if (!state.details[field].trim()) errors[field] = 'This field is required.';
  const full = ['first_name', 'middle_name', 'last_name', 'suffix'].map(k => state.details[k as Field]).filter(v => v.trim()).join(' ');
  if (Array.from(full).length > 120) errors.first_name = 'Your combined name must fit within 120 characters.';
  const email = state.details.email.trim();
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) || email.toLowerCase().endsWith('@demo.invalid')) errors.email = 'Enter a valid email, within 150 characters. Email verification comes later.';
  if (!/^(?:09[0-9]{9}|639[0-9]{9})$/.test(state.details.phone_number.replace(/[^0-9]/g, ''))) errors.phone_number = 'Enter a valid Philippine mobile number.';
  const date = state.details.birthdate;
  if (date) { const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date); const d = new Date(`${date}T00:00:00Z`);
    if (!match || Number(match[1]) < 1 || !Number.isFinite(d.getTime()) || d.toISOString().slice(0, 10) !== date || date > today) errors.birthdate = 'Enter a real YYYY-MM-DD birthdate that is not in the future.'; }
  if (state.binding?.idType === 'national_id' && state.details.id_number.trim() && !/^[0-9 -]+$/.test(state.details.id_number)) errors.id_number = 'Use the 16-digit PCN, never a PSN.';
  if (state.binding?.idType === 'national_id' && state.details.id_number.trim() && state.details.id_number.replace(/[ -]/g, '').length !== 16) errors.id_number = 'Use the 16-digit PCN, never a PSN.';
  if (requirePassword) {
    const passwordMessage = passwordError(password); if (passwordMessage) errors.password = passwordMessage;
    if (password !== confirmation) errors.confirmPassword = 'Passwords do not match.';
  }
  for (const field of OCR_FIELDS) if (changedIdentity(state, field) && !REASONS.includes(state.reasons[field]!)) errors[`corrections.${field}`] = 'Choose a correction or manual-entry reason.';
  if (!state.source || !state.binding) errors.source = 'Load the current authorized OCR result first.';
  if (!state.notices || !state.uploadAccepted || !state.finalAccepted) errors.consent = 'Both current, separate development acknowledgments are required.';
  if (!state.informationConfirmed) errors.informationConfirmed = 'Review and confirm this information.';
  if (state.prepared) errors.duplicate = 'This local review is already prepared. Nothing was submitted.';
  return errors;
}
