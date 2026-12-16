/** Public build admission selects transport/UI only. The server independently
 * enforces release approval, ownership, consent, verified providers and activation.
 * No credential, verification result or authority is conferred by this digest.
 */
export const OFFICIAL_REGISTRATION_API = 'https://oroconnect.tech/api/index.php';
import { publicDemoEnabled } from './localExpoGo';
export function officialRegistrationBase(mode: unknown, pin: unknown, api: unknown): string | null {
  return mode === 'official-release' && typeof pin === 'string' && /^[a-f0-9]{64}$/.test(pin)
    && api === OFFICIAL_REGISTRATION_API ? OFFICIAL_REGISTRATION_API : null;
}
export function officialRegistrationEnabled(): boolean {
  return officialApplicationEnabled() && process.env.EXPO_PUBLIC_RELEASE_SCOPE !== 'core-services-kyc-disabled';
}
export function officialApplicationEnabled(): boolean {
  return !__DEV__ && typeof process !== 'undefined' && !!officialRegistrationBase(process.env.EXPO_PUBLIC_REGISTRATION_MODE,
    process.env.EXPO_PUBLIC_RELEASE_APPROVAL_SHA256, process.env.EXPO_PUBLIC_UNIFIED_API_BASE);
}
export function registrationRuntimeAllowed(): boolean { return __DEV__ || officialRegistrationEnabled() || publicDemoEnabled(); }
/** A separate future reviewed JavaScript scope; never enables the sealed v14. */
export function basicRegistrationBuildEnabled(): boolean {
  return typeof process !== 'undefined' && process.env.EXPO_PUBLIC_RELEASE_SCOPE === 'basic-ocr-manual-review'
    && (__DEV__ || officialRegistrationEnabled());
}
/** Automated face comparison/liveness need their own reviewed build flag; no
 * release scope (including full-registration) enables them implicitly.
 * Ordinary face-photo capture for human review is not gated here. */
export function automatedBiometricsBuildAuthorized(): boolean {
  return typeof process !== 'undefined' && process.env.EXPO_PUBLIC_AUTOMATED_BIOMETRICS_AUTHORIZED === '1';
}
export function enhancedFacialRegistrationRestricted(): boolean {
  return publicDemoEnabled() || officialApplicationEnabled() && (!officialRegistrationEnabled() || basicRegistrationBuildEnabled() || !automatedBiometricsBuildAuthorized());
}

/** Selects the existing native local capture UI, never server processing or
 * approval authority. Official capture needs both release and capture reviews. */
export function localCaptureBuildAuthorized(extra: Record<string, unknown> | undefined): boolean {
  return extra?.localKycCaptureAuthorized === true && (__DEV__ || (officialRegistrationEnabled()
    && typeof extra.localCaptureApprovalSha256 === 'string'
    && /^[a-f0-9]{64}$/.test(extra.localCaptureApprovalSha256)));
}
