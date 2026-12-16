import React, { useEffect, useState } from 'react';
import { AppState, Platform, Text, View } from 'react-native';
import { requireOptionalNativeModule } from 'expo-modules-core';
import { useIsFocused } from '@react-navigation/native';
import { ScreenProtectionLease, type ScreenProtectionNative } from './screenProtection';
import { localExpoGoEnabled } from '../../config/localExpoGo';
import { expoGoProtection } from './expoGoProtection';

let localProtection: ScreenProtectionNative | null = null;
function localNativeProtection(): ScreenProtectionNative | null {
  if (!localExpoGoEnabled()) return null;
  if (localProtection) return localProtection;
  const capture = requireOptionalNativeModule<{preventScreenCapture():Promise<void>;allowScreenCapture():Promise<void>}>('ExpoScreenCapture');
  if (!capture || typeof capture.preventScreenCapture!=='function' || typeof capture.allowScreenCapture!=='function') return null;
  let next=0;
  localProtection=expoGoProtection(capture,()=>`00000000-0000-4000-8000-${(++next).toString(16).padStart(12,'0')}`);
  return localProtection;
}

/** Fail closed on native Android; browser synthetic demos make no protection claim. */
export function SensitiveScreen({ children }: { children: React.ReactNode }) {
  const [ready, setReady] = useState(false);
  const [foreground, setForeground] = useState(AppState.currentState === 'active');
  const focused = useIsFocused();
  useEffect(() => {
    const listener = AppState.addEventListener('change', state => { setForeground(state === 'active'); });
    return () => listener.remove();
  }, []);
  useEffect(() => {
    if (Platform.OS !== 'android') return;
    setReady(false);
    if (!focused) return;
    let active = true;
    let native: ScreenProtectionNative | null;
    try { native = requireOptionalNativeModule<ScreenProtectionNative>('OroConnectKyc') ?? localNativeProtection(); }
    catch { return; } // Missing/incompatible native installation stays hidden.
    if (!native) return;
    const lease = new ScreenProtectionLease(native);
    void lease.acquire().then(ok => { if (active) setReady(ok); }).catch(() => { if (active) setReady(false); });
    return () => { active = false; void lease.release().catch(() => { /* Retain native protection on uncertain release. */ }); };
  }, [focused]);
  // Gate the current render too; an old lease must not expose a blurred screen
  // for one render while useEffect cleanup is still pending.
  if (Platform.OS !== 'android') return <>{children}</>;
  const visible = focused && foreground && ready;
  // Keep an admitted form/navigation tree mounted across background transitions
  // (e.g. the system image picker), while hiding it and retaining FLAG_SECURE.
  return <View style={{ flex: 1 }}>
    {!visible && <Text>Protected content hidden. Resume this screen in a compatible native build.</Text>}
    {ready && <View style={{ flex: 1, display: visible ? 'flex' : 'none' }} importantForAccessibility={visible ? 'auto' : 'no-hide-descendants'}>{children}</View>}
  </View>;
}
