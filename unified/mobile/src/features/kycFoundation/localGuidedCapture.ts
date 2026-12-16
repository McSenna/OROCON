import { requireOptionalNativeModule } from 'expo-modules-core';
import { CaptureFiles, nativeStorage } from '../registrationIntake/captureFiles';
import { LocalKycCaptureFlow, type LocalCaptureBackend, type LocalCaptureSession } from './localCaptureFlow';

type LocalNative = {
  captureLocal(input: { attempt_id: string; challenge_nonce: string; expires_at: number }): Promise<{ status: string; uri?: string; gesture_detection?: string }>;
  discardLocalCapture(uri: string): Promise<boolean>;
  cancel(): Promise<void>;
};

/** Existing private CameraX/MLKit Activity and genuine front-camera JPEG.
 * No gallery, AWS credentials, similarity claim or PAD/activation fallback. */
export function createLocalGuidedCapture(backend: LocalCaptureBackend, admitted: boolean, syntheticOnly = true) {
  if (!admitted) throw Error('LOCAL_CAPTURE_NOT_AUTHORIZED');
  const native = requireOptionalNativeModule<LocalNative>('OroConnectKyc');
  if (!native?.captureLocal || !native.discardLocalCapture) throw Error('LOCAL_NATIVE_BUILD_REQUIRED');
  const files = new CaptureFiles(nativeStorage('oroconnect-kyc-synthetic')); files.initialize();
  let session: LocalCaptureSession | null = null;
  const bound: LocalCaptureBackend = { ...backend, begin: async () => { session = await backend.begin(); return session; } };
  const flow = new LocalKycCaptureFlow(files, bound, async () => {
    if (!session) throw Error('LOCAL_SESSION_REQUIRED');
    const v = await native.captureLocal({ attempt_id: session.attempt_id, challenge_nonce: session.challenge_nonce, expires_at: session.expires_at });
    if (v.status !== 'local_capture_complete' || v.gesture_detection !== 'completed_guidance_only' || typeof v.uri !== 'string') throw Error('LOCAL_NATIVE_CAPTURE_UNCONFIRMED');
    return v.uri;
  }, true, async uri => { if (await native.discardLocalCapture(uri) !== true) throw Error('LOCAL_NATIVE_CLEANUP_UNCONFIRMED'); }, syntheticOnly);
  return { get nativeCaptureActive() { return flow.nativeCaptureActive; }, run: () => flow.run(),
    cancel: async () => { try { await native.cancel(); } finally { await flow.cancel(); } } };
}
