/** Module01B synthetic-only contract. No camera, upload, face engine or API call.
 * Never map legacy liveness_passed/match_confidence into this state.
 */
export type Purpose = 'facial_capture' | 'facial_processing'
export type Guidance = 'face_front' | 'look_left' | 'look_right' | 'blink'
export type KycStateName = 'capture_pending' | 'manual_review_required' | 'manual_review_pending' | 'expired'
export type Notice = Readonly<{ version: string; sha256: string; synthetic_only: true }>
export type KycView = Readonly<{
  attempt_id: string
  intake_id: string
  revision: number
  attempt_version: number
  state: KycStateName
  expires_at: number
  capture_steps: readonly Guidance[]
  manual_outcome: 'in_person_review_pending' | 'additional_evidence_required' | 'unable_to_assess' | null
}>
export type ReviewState = Readonly<{
  notices: Readonly<Partial<Record<Purpose, Notice>>>
  consents: Readonly<Record<Purpose, boolean>>
  challenge: KycView | null
  /** Memory only; no AsyncStorage, logging or evidence serialization. */
  nonce: string | null
  acknowledged: readonly Guidance[]
  message: string
}>

const HEX32 = /^[a-f0-9]{32}$/
const HEX64 = /^[a-f0-9]{64}$/
const STEPS: readonly Guidance[] = ['face_front', 'look_left', 'look_right', 'blink']
const STATES: readonly KycStateName[] = ['capture_pending', 'manual_review_required', 'manual_review_pending', 'expired']
const OUTCOMES = ['in_person_review_pending', 'additional_evidence_required', 'unable_to_assess']
const record = (value: unknown): Record<string, unknown> => {
  if (!value || typeof value !== 'object' || Array.isArray(value)) throw Error('KYC_CONTRACT_INVALID')
  return value as Record<string, unknown>
}
const positive = (value: unknown): value is number => Number.isSafeInteger(value) && (value as number) > 0

export function parseKycView(value: unknown): KycView {
  const v = record(value)
  if (v.schema_version !== 'registration-kyc-foundation.v1' || v.synthetic_only !== true
    || v.capture_guidance_only !== true || v.capture_enabled !== false || v.provider_status !== 'not_configured'
    || v.biometric_assessment !== 'not_performed' || v.biometric_verified !== false
    || v.liveness_assessed !== false || v.face_match_assessed !== false
    || v.liveness_score !== null || v.face_match_score !== null
    || v.registration_status !== 'pending' || v.automatic_activation !== false) throw Error('KYC_ASSURANCE_NOT_SUPPORTED')
  if (typeof v.attempt_id !== 'string' || !HEX32.test(v.attempt_id)
    || typeof v.intake_id !== 'string' || !HEX32.test(v.intake_id)
    || !positive(v.revision) || !positive(v.attempt_version) || !positive(v.expires_at)
    || !STATES.includes(v.state as KycStateName)) throw Error('KYC_CONTRACT_INVALID')
  if (!Array.isArray(v.capture_steps) || v.capture_steps.length !== 4 || v.capture_steps[0] !== 'face_front'
    || new Set(v.capture_steps).size !== 4 || v.capture_steps.some(s => !STEPS.includes(s as Guidance))) throw Error('KYC_GUIDANCE_INVALID')
  if (v.manual_outcome !== null && !OUTCOMES.includes(v.manual_outcome as string)) throw Error('KYC_CONTRACT_INVALID')
  return Object.freeze({ attempt_id: v.attempt_id, intake_id: v.intake_id, revision: v.revision,
    attempt_version: v.attempt_version, state: v.state as KycStateName, expires_at: v.expires_at,
    capture_steps: Object.freeze([...v.capture_steps]) as readonly Guidance[], manual_outcome: v.manual_outcome as KycView['manual_outcome'] })
}

export function initialKycReview(): ReviewState {
  return { notices: {}, consents: { facial_capture: false, facial_processing: false }, challenge: null,
    nonce: null, acknowledged: [], message: 'Synthetic development only. Biometric verification is unavailable; manual review remains pending.' }
}

export function setKycNotice(state: ReviewState, purpose: Purpose, value: unknown): ReviewState {
  if (!['facial_capture', 'facial_processing'].includes(purpose)) throw Error('KYC_PURPOSE_INVALID')
  const n = record(value)
  if (typeof n.version !== 'string' || n.version.length < 1 || n.version.length > 64
    || typeof n.sha256 !== 'string' || !HEX64.test(n.sha256) || n.synthetic_only !== true) throw Error('KYC_NOTICE_UNAVAILABLE')
  const notice: Notice = Object.freeze({ version: n.version, sha256: n.sha256, synthetic_only: true })
  const old = state.notices[purpose]
  if (old?.version === notice.version && old.sha256 === notice.sha256) return state
  return { ...state, notices: { ...state.notices, [purpose]: notice }, consents: { ...state.consents, [purpose]: false }, challenge: null, nonce: null, acknowledged: [] }
}

export function setKycConsent(state: ReviewState, purpose: Purpose, accepted: boolean): ReviewState {
  if (!['facial_capture', 'facial_processing'].includes(purpose) || typeof accepted !== 'boolean') throw Error('KYC_CONSENT_INVALID')
  if (!state.notices[purpose]) throw Error('KYC_NOTICE_UNAVAILABLE')
  return { ...state, consents: { ...state.consents, [purpose]: accepted }, challenge: null, nonce: null, acknowledged: [] }
}

export function kycConsentAcknowledgments(state: ReviewState) {
  const one = (purpose: Purpose) => {
    const notice = state.notices[purpose]
    if (!notice || state.consents[purpose] !== true) throw Error('KYC_CONSENT_REQUIRED')
    return { notice_version: notice.version, notice_sha256: notice.sha256, accepted: true as const }
  }
  return { facial_capture: one('facial_capture'), facial_processing: one('facial_processing') }
}

export function applyKycResponse(state: ReviewState, value: unknown, expected: { intake_id: string; revision: number }, now: number): ReviewState {
  kycConsentAcknowledgments(state)
  const view = parseKycView(value)
  if (view.intake_id !== expected.intake_id || view.revision !== expected.revision) throw Error('KYC_STALE_INTAKE')
  if (state.challenge && (view.attempt_id !== state.challenge.attempt_id || view.attempt_version < state.challenge.attempt_version)) throw Error('KYC_STALE_ATTEMPT')
  if (!positive(now)) throw Error('KYC_CLOCK_INVALID')
  const raw = record(value)
  const nonce = view.state === 'capture_pending' ? raw.challenge_nonce : null
  if (view.state === 'capture_pending' && (typeof nonce !== 'string' || !HEX64.test(nonce) || now >= view.expires_at)) throw Error('KYC_CHALLENGE_UNAVAILABLE')
  return { ...state, challenge: view, nonce: nonce as string | null,
    message: view.state === 'capture_pending'
      ? 'Capture guidance only. No liveness or face comparison has been performed. Real capture is disabled.'
      : view.state === 'expired' ? 'Challenge expired. Do not reuse it.'
        : 'Manual identity review pending. This is not biometric verification or account approval.' }
}

/** UI acknowledgment does not assert a detected blink/head movement/liveness. */
export function acknowledgeKycGuidance(state: ReviewState, step: Guidance): ReviewState {
  if (!state.challenge || state.challenge.state !== 'capture_pending' || !STEPS.includes(step)) throw Error('KYC_GUIDANCE_UNAVAILABLE')
  if (state.challenge.capture_steps[state.acknowledged.length] !== step) throw Error('KYC_GUIDANCE_ORDER')
  return { ...state, acknowledged: [...state.acknowledged, step] }
}

/** On background, logout, navigation exit or account change, discard all secrets. */
export function discardKycSession(): ReviewState { return initialKycReview() }
