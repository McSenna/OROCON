import * as ImagePicker from 'expo-image-picker';
import type { CaptureImage } from '../registrationIntake/captureImagePolicy';
import type { CaptureFiles } from '../registrationIntake/captureFiles';

export type LocalCaptureSession = Readonly<{ attempt_id: string; challenge_nonce: string; expires_at: number; synthetic_only: boolean; expected_version?: number }>;
export type LocalCaptureResult = Readonly<{ attempt_id: string; registration_status: 'pending'; automatic_activation: false; biometric_verified: false; state: 'manual_review_required' }>;
export interface LocalCaptureBackend {
  begin(): Promise<LocalCaptureSession>;
  uploadOwned(session: LocalCaptureSession, image: CaptureImage): Promise<LocalCaptureResult>;
  cancel(attempt: string): Promise<void>;
}

/** Separate real front-camera operation, never gallery-as-liveness. This photo
 * alone establishes neither liveness nor PAD. Physical behavior is unaccepted. */
export async function captureLocalFrontPhoto(): Promise<string | null> {
  const permission = await ImagePicker.requestCameraPermissionsAsync();
  if (!permission.granted) throw Error('LOCAL_CAMERA_PERMISSION_REQUIRED');
  const r = await ImagePicker.launchCameraAsync({ cameraType: ImagePicker.CameraType.front,
    mediaTypes: ['images'], quality: 1, allowsEditing: false, exif: false, base64: false });
  return r.canceled ? null : r.assets?.[0]?.uri ?? null;
}

/** Not registered in the production navigator. Caller owns existing CaptureFiles
 * lifecycle and must forward background/blur/unmount to cancel(). No production
 * endpoint, AWS credentials, client score or activation operation exists here. */
export class LocalKycCaptureFlow {
  private consumed = false;
  private interrupted = false;
  private attempt: string | null = null;
  private capturing = false;
  get nativeCaptureActive() { return this.capturing; }
  constructor(private files: CaptureFiles, private backend: LocalCaptureBackend,
    private capture: () => Promise<string | null> = captureLocalFrontPhoto, private admitted = false,
    private releaseNative?: (uri: string) => Promise<void>, private syntheticOnly = true) {}
  async run(): Promise<LocalCaptureResult> {
    if (!this.admitted || this.consumed || this.interrupted) throw Error('LOCAL_CAPTURE_DISABLED_OR_CONSUMED');
    this.consumed = true;
    try {
      const session = await this.backend.begin();
      if (!session || !/^[a-f0-9]{32}$/.test(session.attempt_id) || !/^[a-f0-9]{64}$/.test(session.challenge_nonce)
        || session.synthetic_only !== this.syntheticOnly || !Number.isSafeInteger(session.expires_at)
        || session.expires_at <= Date.now() / 1000 || session.expires_at > Date.now() / 1000 + 180) throw Error('LOCAL_SESSION_INVALID');
      this.attempt = session.attempt_id;
      if (this.interrupted) throw Error('LOCAL_CAPTURE_CANCELLED');
      this.capturing = true;
      let uri: string | null;
      try { uri = await this.capture(); } finally { this.capturing = false; }
      if (this.interrupted || uri === null) {
        if (uri !== null && this.releaseNative) await this.releaseNative(uri);
        throw Error('LOCAL_CAPTURE_CANCELLED');
      }
      let image: CaptureImage;
      try { image = await this.files.prepare(uri, 'camera', 'front'); }
      finally { if (this.releaseNative) await this.releaseNative(uri); }
      if (this.interrupted || !this.files.ownsForUpload(image) || session.expires_at <= Date.now() / 1000) throw Error('LOCAL_CAPTURE_EXPIRED_OR_UNOWNED');
      const result = await this.backend.uploadOwned(session, image);
      if (this.interrupted || result.attempt_id !== session.attempt_id || result.state !== 'manual_review_required'
        || result.registration_status !== 'pending' || result.automatic_activation !== false || result.biometric_verified !== false) throw Error('LOCAL_RESULT_INVALID');
      return result;
    } catch {
      if (this.attempt) { try { await this.backend.cancel(this.attempt); } catch { /* Reconcile; never replay. */ } }
      throw Error('LOCAL_CAPTURE_REQUIRES_REVIEW');
    } finally { this.files.clear(); this.attempt = null; }
  }
  async cancel(): Promise<void> {
    this.interrupted = true;
    if (this.attempt) { try { await this.backend.cancel(this.attempt); } catch { /* Pending remains pending. */ } }
    this.files.clear();
  }
}
