import { registrationRuntimeAllowed } from '../../config/registrationRelease';
import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import { AppState } from 'react-native';
import { CaptureFiles, nativeStorage } from './captureFiles';
import { captureReducer, canReview, initialCaptureState, type CaptureAction, type CaptureState } from './captureState';
import { PROFILES, type CaptureSource, type CaptureProfileMap, type CaptureSide } from './captureProfiles';
type Flow = {
  state: CaptureState; ready: boolean; active: boolean;
  profiles: CaptureProfileMap; side: CaptureSide; canReview(): boolean; advance(side: CaptureSide): void;
  ownsForUpload(image: import("./captureImagePolicy").CaptureImage): boolean;
  select(type: unknown): void; reset(): void; retake(): void; confirm(value: boolean): void;
  capture(acquire: () => Promise<string | null>, source: CaptureSource): Promise<void>;
  permissionActivity(active: boolean): void;
  allowsPermissionHandoff(): boolean;
};
const Context = createContext<Flow | null>(null);
export function CaptureDraftProvider({ children, files: injected, profiles = PROFILES, onPrivacyRetire }: { children: ReactNode; files?: CaptureFiles; profiles?: CaptureProfileMap; onPrivacyRetire?: () => void }) {
  const [state, setState] = useState(initialCaptureState);
  const current = useRef(state);
  const profileRef = useRef(profiles); profileRef.current = profiles;
  const retireRef = useRef(onPrivacyRetire); retireRef.current = onPrivacyRetire;
  const [side, setSide] = useState<CaptureSide>('front'); const sideRef = useRef<CaptureSide>('front');
  const [ready, setReady] = useState(false);
  const [active, setActive] = useState(AppState.currentState === 'active');
  const activeRef = useRef(active); const mounted = useRef(true);
  // Only the already-started native picker/permission activity may temporarily
  // hide this screen without retiring its own result. No network work is allowed.
  const nativeCapture = useRef<{ generation: number; deadline: number; permission?: boolean } | null>(null);
  const handoffTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const files = useRef<CaptureFiles | null>(null);
  const apply = useCallback((a: CaptureAction) => {
    current.current = captureReducer(current.current, a, profileRef.current, sideRef.current);
    if (mounted.current) setState(current.current);
  }, []);
  const clear = useCallback(() => {
    try { files.current?.clear(); }
    catch {
      setReady(false);
      apply({ type: 'error', generation: current.current.generation, message: 'Temporary image cleanup failed. Exit this test flow.' });
    }
  }, [apply]);
  useEffect(() => {
    mounted.current = true;
    if (!registrationRuntimeAllowed()) return;
    try {
      files.current = injected ?? new CaptureFiles(nativeStorage());
      files.current.initialize(); setReady(true);
    } catch {
      apply({ type: 'error', generation: current.current.generation, message: 'Temporary image cleanup failed. Exit this test flow.' });
    }
    const listener = AppState.addEventListener('change', status => {
      activeRef.current = status === 'active'; setActive(activeRef.current);
      if (!activeRef.current && !(nativeCapture.current && Date.now() < nativeCapture.current.deadline)) { retireRef.current?.(); apply({ type: 'invalidate' }); clear(); }
    });
    return () => {
      if (handoffTimer.current) clearTimeout(handoffTimer.current);
      nativeCapture.current = null;
      mounted.current = false; activeRef.current = false;
      current.current = captureReducer(current.current, { type: 'invalidate' });
      listener.remove();
      try { files.current?.clear(); } catch { /* Private owned cache is reconciled on next B1 start. */ }
    };
  }, [apply, clear, injected]);
  const value: Flow = {
    state, ready: registrationRuntimeAllowed() && ready, active, profiles, side,
    canReview() { return canReview(current.current, profileRef.current, sideRef.current); },
    allowsPermissionHandoff() { return mounted.current && nativeCapture.current?.permission === true && Date.now() < nativeCapture.current.deadline; },
    permissionActivity(showing) {
      if (!mounted.current) return;
      if (showing) {
        if (!ready || !activeRef.current || nativeCapture.current) throw Error('Native permission handoff unavailable');
        const token = { generation: current.current.generation, deadline: Date.now() + 60000, permission: true };
        nativeCapture.current = token;
        handoffTimer.current = setTimeout(() => {
          if (nativeCapture.current === token) { nativeCapture.current = null; if (!activeRef.current) { retireRef.current?.(); apply({ type: 'invalidate' }); clear(); } }
        }, 60000);
      } else {
        // Android can resolve the permission promise before the active event.
        // Keep only a one-second bounded resume allowance, never network access.
        if (handoffTimer.current) clearTimeout(handoffTimer.current);
        const token = nativeCapture.current;
        if (token) token.deadline = Math.min(token.deadline, Date.now() + 1000);
        handoffTimer.current = setTimeout(() => {
          if (nativeCapture.current === token) { nativeCapture.current = null; if (!activeRef.current) { retireRef.current?.(); apply({ type: 'invalidate' }); clear(); } }
        }, 1000);
      }
    },
    advance(next) { if (current.current.idType && profiles[current.current.idType].sides.includes(next)) {
      apply({ type: 'invalidate' }); sideRef.current = next; setSide(next);
    } },
    ownsForUpload(image) { return activeRef.current && ready && !!files.current?.ownsForUpload(image); },
    select(type) { sideRef.current = 'front'; setSide('front'); apply({ type: 'select', idType: type }); clear(); },
    reset() { apply({ type: 'reset' }); clear(); },
    retake() {
      const previous = current.current.image; apply({ type: 'invalidate' });
      if (previous) { try { files.current?.discard(previous.uri); } catch { clear(); } }
    },
    confirm(clear) { apply({ type: 'confirm', clear }); },
    async capture(acquire, source) {
      if (!registrationRuntimeAllowed() || !ready || !activeRef.current || !files.current || current.current.busy || !current.current.idType) return;
      const before = current.current.generation;
      const previous = current.current.image;
      apply({ type: 'start' });
      const generation = current.current.generation;
      if (generation === before) return;
      // Retain already confirmed OTHER sides; only this capture may be replaced.
      if (previous) { try { files.current.discard(previous.uri); } catch { clear(); return; } }
      if (files.current.failed) return;
      const handoff = { generation, deadline: Date.now() + 60000 }; nativeCapture.current = handoff;
      const expiry = setTimeout(() => {
        if (nativeCapture.current === handoff) { nativeCapture.current = null; if (mounted.current) { retireRef.current?.(); apply({ type: 'invalidate' }); clear(); } }
      }, 60000);
      handoffTimer.current = expiry;
      try {
        const uri = await acquire();
        // Android can dispatch the picker promise just before AppState active.
        // Wait at most one second; never prepare an image while backgrounded.
        const resumeDeadline = Math.min(handoff.deadline, Date.now() + 1000);
        while (!activeRef.current && mounted.current && generation === current.current.generation && Date.now() < resumeDeadline) await new Promise(resolve => setTimeout(resolve, 25));
        if (Date.now() >= handoff.deadline) { apply({ type: 'invalidate' }); clear(); return; }
        nativeCapture.current = null; clearTimeout(expiry);
        if (generation !== current.current.generation || !activeRef.current || !mounted.current) {
          if (mounted.current && generation === current.current.generation) { apply({ type: 'invalidate' }); clear(); } return;
        }
        if (uri === null) { apply({ type: 'invalidate' }); return; }
        const image = await files.current.prepare(uri, source, sideRef.current);
        if (generation !== current.current.generation || !activeRef.current || !mounted.current) {
          files.current.discard(image.uri); return;
        }
        apply({ type: 'image', generation, image });
      } catch {
        if (files.current.failed && mounted.current) setReady(false);
        apply({ type: 'error', generation, message: files.current.failed
          ? 'Temporary image cleanup failed. Exit this test flow.'
          : 'No image was kept. Check permission or choose a clear synthetic image and try again.' });
      } finally { clearTimeout(expiry); if (nativeCapture.current === handoff) nativeCapture.current = null; }
    },
  };
  return <Context.Provider value={value}>{children}</Context.Provider>;
}
export function useCaptureDraft() {
  const value = useContext(Context);
  if (!value) throw new Error('B1 development flow is unavailable.');
  return value;
}
