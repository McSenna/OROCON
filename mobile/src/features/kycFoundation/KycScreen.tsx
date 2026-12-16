import React, { useEffect, useRef, useState } from 'react';
import { AppState, Button, ScrollView, Text, TextInput } from 'react-native';
import { useCameraPermissions } from 'expo-camera';
import Constants from 'expo-constants';
import { KycClient, type KycPolicy, type KycView } from './client';
import { NativeKycFlow } from './nativeProvider';

/** Owned A2/B2 ID evidence is reused; no second upload or identity-score lane. */
export function KycScreen({ enabled, onBack }: { enabled: boolean; onBack?: () => void }) {
  const client = useRef<KycClient | null>(null); const flow = useRef<NativeKycFlow | null>(null); const epoch = useRef(0);
  const [cameraPermission, requestCameraPermission] = useCameraPermissions();
  const genuineCaptureAuthorized = Constants.expoConfig?.extra?.genuineBiometricCallsAuthorized === true;
  const [email, setEmail] = useState(''); const [password, setPassword] = useState(''); const [policy, setPolicy] = useState<KycPolicy | null>(null);
  const [capture, setCapture] = useState(false); const [processing, setProcessing] = useState(false); const [view, setView] = useState<KycView | null>(null);
  const [busy, setBusy] = useState(false); const [stopped, setStopped] = useState(false); const [message, setMessage] = useState('Development KYC unavailable until configured. No automatic approval.');
  useEffect(() => {
    if (__DEV__ && enabled) client.current = new KycClient(true);
    const invalidate = () => { epoch.current++; void flow.current?.cancel(); client.current?.retire(); };
    const retire = () => { invalidate(); setPassword(''); setCapture(false); setProcessing(false); setStopped(true); setBusy(false); setMessage('Interrupted. Reconcile the existing attempt; do not restart capture.'); };
    // ReactActivity pauses when OUR private native Activity opens. During capture
    // that Activity's onStop/deadline owns interruption handling; do not cancel
    // merely because ReactActivity paused. Actual device behavior remains a gate.
    const s = AppState.addEventListener('change', v => { if (v !== 'active' && !flow.current?.nativeCaptureActive) retire(); });
    return () => { s.remove(); invalidate(); };
  }, [enabled]);
  const act = async (work: (c: KycClient) => Promise<void>) => {
    if (!client.current || busy || stopped) return; const e = epoch.current; setBusy(true);
    try { await work(client.current); } catch { if (e === epoch.current) { setStopped(true); setMessage('Step unconfirmed. Keep account pending and reconcile; no automatic retry.'); } }
    finally { if (e === epoch.current) setBusy(false); }
  };
  if (!__DEV__ || !enabled) return <Text>KYC disabled. No network or camera access.</Text>;
  return <ScrollView contentContainerStyle={{ padding: 24, gap: 12 }}>
    <Text accessibilityRole="header">Pending registration — facial KYC development</Text><Text>{message}</Text>
    <TextInput accessibilityLabel="KYC email" value={email} editable={!busy && !policy && !stopped} onChangeText={setEmail} autoCapitalize="none" />
    <TextInput accessibilityLabel="KYC password" value={password} editable={!busy && !policy && !stopped} onChangeText={setPassword} secureTextEntry />
    <Button title="Authenticate pending applicant" disabled={busy || !!policy || stopped} onPress={() => { const p = password; setPassword(''); void act(async c => { await c.login(email, p); const n = await c.policy(); setPolicy(n); setView(await c.current()); setCapture(false); setProcessing(false); setMessage(n.synthetic_only ? 'SYNTHETIC TEST ONLY. No genuine PAD or identity verification.' : 'Review approved notices. Reconcile any existing attempt before capture.'); }); }} />
    {(['facial_capture', 'facial_processing'] as const).map((p, i) => <React.Fragment key={p}><Text>{policy?.notices[p].body}</Text><Button title={`${(i ? processing : capture) ? '[x]' : '[ ]'} ${p}`} disabled={!policy || busy || !!view || stopped} onPress={() => i ? setProcessing(v => !v) : setCapture(v => !v)} /></React.Fragment>)}
    <Button title="Bind current owned ID evidence and consent" disabled={!policy || !capture || !processing || busy || !!view || stopped} onPress={() => { void act(async c => { setView(await c.begin(capture, processing)); setMessage('Attempt created for current owned evidence. Not verified.'); }); }} />
    {policy && !policy.synthetic_only && !genuineCaptureAuthorized && <Text>Genuine capture is disabled by this build. Separate policy and trial authorization required.</Text>}
    {policy && !policy.synthetic_only && genuineCaptureAuthorized && !cameraPermission?.granted && <Button title="Allow camera for native development capture" disabled={busy || stopped || cameraPermission?.canAskAgain === false} onPress={() => { void requestCameraPermission().catch(() => setMessage('Camera permission unavailable. Keep account pending.')); }} />}
    {policy && !policy.synthetic_only && cameraPermission?.canAskAgain === false && !cameraPermission.granted && <Text>Camera permission denied. Reconcile before changing Android permissions; no capture started.</Text>}
    {policy?.synthetic_only ? <Button title="Process MOCKED provider result — no verification" disabled={!view || busy || stopped || view.state !== 'capture_pending'} onPress={() => { void act(async c => { setView(await c.syntheticAssessment()); setMessage('Synthetic result only. Pending/manual review; no identity approval.'); }); }} />
      : <Button title="Start native provider capture once" disabled={!view || busy || stopped || !genuineCaptureAuthorized || !cameraPermission?.granted || view.state !== 'capture_pending'} onPress={() => { void act(async c => { flow.current = new NativeKycFlow(c.nativeBackend(), genuineCaptureAuthorized); await flow.current.run(); setView(await c.status()); setMessage('Server assessment recorded. Account remains pending; other eligibility gates still apply.'); }); }} />}
    <Text>{view ? `State: ${view.state}. ${view.synthetic_only ? 'SYNTHETIC — NOT VERIFIED' : view.biometric_verified ? 'Server biometric assessment passed; account PENDING' : 'Not biometrically verified; account PENDING'}` : 'No attempt yet.'}</Text>
    <Button title="Read existing attempt status" disabled={!view || busy || stopped} onPress={() => { void act(async c => setView(await c.status())); }} />
    <Button title="Cancel existing attempt" disabled={!view || busy || stopped} onPress={() => { void act(async c => { setView(await c.cancel()); setStopped(true); setMessage('Cancelled. No retry or automatic approval.'); }); }} />
    <Button title="Cancel live capture" disabled={!busy || !flow.current} onPress={() => { void flow.current?.cancel(); }} />
    <Button title="Logout" disabled={busy || stopped} onPress={() => { void act(async c => { await c.logout(); setStopped(true); setPolicy(null); setView(null); setMessage('Logged out. Existing records preserved.'); }); }} />
    <Button title="Back to registration" disabled={busy} onPress={() => { client.current?.retire(); onBack?.(); }} />
  </ScrollView>;
}
