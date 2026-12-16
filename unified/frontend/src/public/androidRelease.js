export const ANDROID_RELEASE_METADATA = '/downloads/android-release.json'
export const ANDROID_APK_URL = '/downloads/OroConnect.apk'
const SIGNER = 'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b'
const FAILED_V11 = 'a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925'
export const ANDROID_STARTUP_FAILURE_NOTICE = 'Version 11 has a confirmed startup failure on a tested Android device. Public installation is paused while a corrected update is prepared.'

// Public presentation metadata, never account, KYC or server admission authority.
// The release publisher must verify the actual APK before creating this file.
export function androidReleaseStatus(value) {
  if (!value || value.schema !== 'oroconnect.android-release.v1' || value.status !== 'VERIFIED'
    || value.package !== 'com.oroconnect.mobile' || !Number.isSafeInteger(value.version_code) || value.version_code < 1
    || typeof value.version_name !== 'string' || !/^\d+\.\d+\.\d+(?:[.-][A-Za-z0-9]+)*$/.test(value.version_name)
    || !Number.isSafeInteger(value.bytes) || value.bytes < 1024 || value.bytes > 512 * 1024 * 1024
    || typeof value.sha256 !== 'string' || !/^[a-f0-9]{64}$/.test(value.sha256)
    || value.signer_sha256 !== SIGNER || value.download_url !== ANDROID_APK_URL
    || value.api_base_url !== 'https://oroconnect.tech/api/index.php'
    || typeof value.verified_at !== 'string' || !Number.isFinite(Date.parse(value.verified_at))) return { release:null, startupFailure:false }
  // Signature/integrity verification does not prove runtime stability. The owner
  // confirmed this exact artifact fails to launch; retain it privately for diagnosis.
  if ((value.version_code === 11 && value.sha256 === FAILED_V11) || value.runtime_status === 'STARTUP_FAILED')
    return { release:null, startupFailure:true }
  if ((value.version_code > 11 && value.runtime_status !== 'PASSED') || (value.runtime_status && value.runtime_status !== 'PASSED'))
    return { release:null, startupFailure:false }
  return { startupFailure:false, release:{ versionName: value.version_name, versionCode: value.version_code, bytes: value.bytes,
    size: `${(value.bytes / (1024 * 1024)).toFixed(1)} MB`, sha256: value.sha256, url: ANDROID_APK_URL } }
}
export function androidRelease(value) { return androidReleaseStatus(value).release }
