import type { CaptureFiles } from '../registrationIntake/captureFiles';
import type { CaptureImage } from '../registrationIntake/captureImagePolicy';

export const GUIDANCE = ['face_front', 'look_left', 'look_right', 'blink'] as const;
export type CaptureSessionView = Readonly<{
  active: boolean; busy: boolean; step: number; image: CaptureImage | null;
  completed: boolean; error: string | null; livenessAssessed: false; faceMatchAssessed: false;
}>;

/** Local synthetic rehearsal ONLY. No server session, verification token, score,
 * gallery import, network or approval. Button acknowledgments are never detections.
 * An interrupted capture cannot restore stale output or extend the deadline. */
export class SyntheticKycCaptureSession {
  private generation = 0;
  private disposed = false;
  private inFlight = false;
  private started = 0;
  private expires = 0;
  private current: CaptureSessionView = this.empty();
  constructor(private files: Pick<CaptureFiles, 'initialize' | 'clear' | 'prepare' | 'discard'>,
    private releaseCameraOutput: (uri: string) => void, private clock: () => number = Date.now) {}
  private empty(): CaptureSessionView {
    return Object.freeze({ active: false, busy: false, step: 0, image: null, completed: false,
      error: null, livenessAssessed: false, faceMatchAssessed: false });
  }
  view(): CaptureSessionView { return this.current; }
  private set(value: Partial<CaptureSessionView>) { this.current = Object.freeze({ ...this.current, ...value }); }
  start(syntheticOnly: boolean, permission: boolean) {
    if (this.disposed || this.inFlight || this.current.active || this.current.busy || syntheticOnly !== true || permission !== true)
      throw new Error('SYNTHETIC_CAPTURE_NOT_AUTHORIZED');
    this.files.initialize(); this.generation++; this.started = this.clock(); this.expires = this.started + 180000;
    this.current = this.empty(); this.set({ active: true });
  }
  private valid() { const now = this.clock(); return !this.disposed && this.current.active && Number.isFinite(now)
    && now >= this.started && now < this.expires; }
  tick() { if (this.current.active && !this.valid()) this.invalidate('Capture expired. No biometric verification performed.'); }
  acknowledge() {
    this.tick();
    if (!this.valid() || this.current.busy || this.current.step >= GUIDANCE.length) throw new Error('CAPTURE_GUIDANCE_UNAVAILABLE');
    this.set({ step: this.current.step + 1 });
  }
  async capture(acquire: () => Promise<string | null>) {
    this.tick();
    if (!this.valid() || this.current.busy || this.current.step !== GUIDANCE.length || this.current.image)
      throw new Error('CAPTURE_NOT_READY');
    const generation = this.generation; this.inFlight = true; this.set({ busy: true });
    let raw: string | null = null;
    try {
      raw = await acquire();
      if (!raw || !this.valid() || generation !== this.generation) return;
      const image = await this.files.prepare(raw, 'camera');
      if (!this.valid() || generation !== this.generation) { this.files.clear(); return; }
      this.set({ image });
    } catch { this.invalidate('Capture failed. No image accepted; no verification performed.'); }
    finally {
      try { if (raw) this.releaseCameraOutput(raw); }
      catch { this.invalidate('Temporary camera cleanup failed. Leave this test flow.'); this.disposed = true; }
      this.inFlight = false;
      if (generation === this.generation) this.set({ busy: false });
    }
  }
  confirm() {
    this.tick();
    if (!this.valid() || !this.current.image || this.current.busy) throw new Error('CAPTURE_NOT_READY');
    this.set({ completed: true }); // Preview confirmation only, never liveness_passed.
  }
  invalidate(error: string | null = null) {
    this.generation++; this.expires = 0; this.current = this.empty();
    try { this.files.clear(); this.set({ error }); }
    catch { this.disposed = true; this.set({ error: 'Temporary image cleanup failed. Leave this test flow.' }); }
  }
  dispose() { this.invalidate(); this.disposed = true; }
}

/** Only the exact URI returned by this camera invocation may be passed here.
 * The native remover additionally checks existence; gallery/root/encoded paths deny.
 * Not used for arbitrary files or to sweep the shared Camera directory. */
export function ownedCameraOutput(uri: string, cache: string): boolean {
  const base = cache.replace(/\/$/, '') + '/Camera/';
  return cache.startsWith('file://') && uri.startsWith(base)
    && /^[A-Za-z0-9_-]+\.jpe?g$/.test(uri.slice(base.length));
}
