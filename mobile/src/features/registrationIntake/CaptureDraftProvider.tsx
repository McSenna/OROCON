import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import { AppState } from 'react-native';
import { CaptureFiles, nativeStorage } from './captureFiles';
import { captureReducer, initialCaptureState, type CaptureAction, type CaptureState } from './captureState';
import type { CaptureSource } from './captureProfiles';
type Flow = {
  state: CaptureState; ready: boolean; active: boolean;
  select(type: unknown): void; reset(): void; retake(): void; confirm(value: boolean): void;
  capture(acquire: () => Promise<string | null>, source: CaptureSource): Promise<void>;
};
const Context = createContext<Flow | null>(null);
export function CaptureDraftProvider({ children, files: injected }: { children: ReactNode; files?: CaptureFiles }) {
  const [state, setState] = useState(initialCaptureState);
  const current = useRef(state);
  const [ready, setReady] = useState(false);
  const [active, setActive] = useState(AppState.currentState === 'active');
  const activeRef = useRef(active); const mounted = useRef(true);
  const files = useRef<CaptureFiles | null>(null);
  const apply = useCallback((a: CaptureAction) => {
    current.current = captureReducer(current.current, a);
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
    if (!__DEV__) return;
    try {
      files.current = injected ?? new CaptureFiles(nativeStorage());
      files.current.initialize(); setReady(true);
    } catch {
      apply({ type: 'error', generation: current.current.generation, message: 'Temporary image cleanup failed. Exit this test flow.' });
    }
    const listener = AppState.addEventListener('change', status => {
      activeRef.current = status === 'active'; setActive(activeRef.current);
      if (!activeRef.current) { apply({ type: 'invalidate' }); clear(); }
    });
    return () => {
      mounted.current = false; activeRef.current = false;
      current.current = captureReducer(current.current, { type: 'invalidate' });
      listener.remove();
      try { files.current?.clear(); } catch { /* Private owned cache is reconciled on next B1 start. */ }
    };
  }, [apply, clear, injected]);
  const value: Flow = {
    state, ready: __DEV__ && ready, active,
    select(type) { apply({ type: 'select', idType: type }); clear(); },
    reset() { apply({ type: 'reset' }); clear(); },
    retake() { apply({ type: 'invalidate' }); clear(); },
    confirm(clear) { apply({ type: 'confirm', clear }); },
    async capture(acquire, source) {
      if (!__DEV__ || !ready || !activeRef.current || !files.current || current.current.busy || !current.current.idType) return;
      const before = current.current.generation;
      apply({ type: 'start' });
      const generation = current.current.generation;
      if (generation === before) return;
      clear();
      if (files.current.failed) return;
      try {
        const uri = await acquire();
        if (generation !== current.current.generation || !activeRef.current || !mounted.current) return;
        if (uri === null) { apply({ type: 'invalidate' }); return; }
        const image = await files.current.prepare(uri, source);
        if (generation !== current.current.generation || !activeRef.current || !mounted.current) {
          files.current.discard(image.uri); return;
        }
        apply({ type: 'image', generation, image });
      } catch {
        if (files.current.failed && mounted.current) setReady(false);
        apply({ type: 'error', generation, message: files.current.failed
          ? 'Temporary image cleanup failed. Exit this test flow.'
          : 'No image was kept. Check permission or choose a clear synthetic image and try again.' });
      }
    },
  };
  return <Context.Provider value={value}>{children}</Context.Provider>;
}
export function useCaptureDraft() {
  const value = useContext(Context);
  if (!value) throw new Error('B1 development flow is unavailable.');
  return value;
}
