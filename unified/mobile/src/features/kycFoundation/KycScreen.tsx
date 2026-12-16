import { registrationRuntimeAllowed, officialRegistrationEnabled, localCaptureBuildAuthorized, OFFICIAL_REGISTRATION_API } from '../../config/registrationRelease';
import React, { useEffect, useRef, useState } from 'react';
import { AppState, Button, ScrollView, Text, TextInput } from 'react-native';
import { useCameraPermissions } from 'expo-camera';
import ExpoConstants from 'expo-constants';
import { KycClient, type KycPolicy, type KycView } from './client';
import { NativeKycFlow } from './nativeProvider';

/** Owned A2/B2 ID evidence is reused; no second upload or identity-score lane. */
export function KycScreen({ enabled, onBack, onFreshLogin }: { enabled: boolean; onBack?: () => void; onFreshLogin?: () => void }) {
  const client = useRef<KycClient | null>(null); const flow = useRef<{ readonly nativeCaptureActive: boolean; cancel(): Promise<void> } | null>(null); const epoch = useRef(0);
  const [cameraPermission, requestCameraPermission] = useCameraPermissions();
  const official = officialRegistrationEnabled();
  const genuineCaptureAuthorized = official || ExpoConstants.expoConfig?.extra?.genuineBiometricCallsAuthorized === true;
  const localCaptureAuthorized = localCaptureBuildAuthorized(ExpoConstants.expoConfig?.extra);
  const approvedBase = official ? OFFICIAL_REGISTRATION_API + '/registration/kyc/' : ExpoConstants.expoConfig?.extra?.kycDevelopmentApiBase;
  const [email, setEmail] = useState(''); const [password, setPassword] = useState(''); const [policy, setPolicy] = useState<KycPolicy | null>(null);
  const [capture, setCapture] = useState(false); const [processing, setProcessing] = useState(false); const [view, setView] = useState<KycView | null>(null);
  const [busy, setBusy] = useState(false); const [stopped, setStopped] = useState(false); const [message, setMessage] = useState('Development KYC unavailable until configured. Server verification decides approval.');
  useEffect(() => {
    if (registrationRuntimeAllowed() && enabled) {
      try { client.current = new KycClient(true, undefined, typeof approvedBase === 'string'
        ? { apiBase: approvedBase, genuineDevelopmentApproved: genuineCaptureAuthorized, officialRelease: official } : undefined); }
      catch { setStopped(true); setMessage('Approved development endpoint unavailable. No requests sent.'); }
    }
    const invalidate = () => { epoch.current++; void flow.current?.cancel(); client.current?.retire(); };
    const retire = () => { invalidate(); setPassword(''); setCapture(false); setProcessing(false); setStopped(true); setBusy(false); setMessage('Interrupted. Reconcile the existing attempt; do not restart capture.'); };
    // ReactActivity pauses when OUR private native Activity opens. During capture
    // that Activity's onStop/deadline owns interruption handling; do not cancel
    // merely because ReactActivity paused. Actual device behavior remains a gate.
    const s = AppState.addEventListener('change', v => { if (v !== 'active' && !flow.current?.nativeCaptureActive) retire(); });
    return () => { s.remove(); invalidate(); };
  }, [enabled, approvedBase, genuineCaptureAuthorized, official]);
  const act = async (work: (c: KycClient) => Promise<void>) => {
    if (!client.current || busy || stopped) return; const e = epoch.current; setBusy(true);
    try { await work(client.current); } catch { if (e === epoch.current) { setStopped(true); setMessage('Step unconfirmed. Reconcile server status before retrying; approval may have completed.'); } }
    finally { if (e === epoch.current) setBusy(false); }
  };
  if (!registrationRuntimeAllowed() || !enabled) return <Text>KYC disabled. No network or camera access.</Text>;
  return <ScrollView contentContainerStyle={{ padding: 24, gap: 12 }}>
    <Text accessibilityRole="header">Pending registration — facial KYC</Text><Text>{message}</Text>
    <TextInput accessibilityLabel="KYC email" value={email} editable={!busy && !policy && !stopped} onChangeText={setEmail} autoCapitalize="none" />
    <TextInput accessibilityLabel="KYC password" value={password} editable={!busy && !policy && !stopped} onChangeText={setPassword} secureTextEntry />
    <Button title="Authenticate pending applicant" disabled={busy || !!policy || stopped} onPress={() => { const p = password; setPassword(''); void act(async c => { await c.login(email, p); const n = await c.policy(); setPolicy(n); setView(await c.current()); setCapture(false); setProcessing(false); setMessage(n.synthetic_only ? 'SYNTHETIC TEST ONLY. No genuine PAD or identity verification.' : 'Review approved notices. Reconcile any existing attempt before capture.'); }); }} />
    {(['facial_capture', 'facial_processing'] as const).map((p, i) => <React.Fragment key={p}><Text>{policy?.notices[p].body}</Text><Button title={`${(i ? processing : capture) ? '[x]' : '[ ]'} ${p}`} disabled={!policy || busy || !!view || stopped} onPress={() => i ? setProcessing(v => !v) : setCapture(v => !v)} /></React.Fragment>)}
    <Button title="Bind current owned ID evidence and consent" disabled={!policy || !capture || !processing || busy || !!view || stopped} onPress={() => { void act(async c => { setView(await c.begin(capture, processing)); setMessage('Attempt created for current owned evidence. Not verified.'); }); }} />
    {policy && policy.capture_mode !== 'local_advisory' && !policy.synthetic_only && !genuineCaptureAuthorized && <Text>Genuine capture is disabled by this build. Separate policy and trial authorization required.</Text>}
    {policy && policy.capture_mode !== 'local_advisory' && !policy.synthetic_only && genuineCaptureAuthorized && !cameraPermission?.granted && <Button title="Allow camera for native development capture" disabled={busy || stopped || cameraPermission?.canAskAgain === false} onPress={() => { void requestCameraPermission().catch(() => setMessage('Camera permission unavailable. Keep account pending.')); }} />}
    {policy && !policy.synthetic_only && cameraPermission?.canAskAgain === false && !cameraPermission.granted && <Text>Camera permission denied. Reconcile before changing Android permissions; no capture started.</Text>}
    {policy?.capture_mode === 'local_advisory' ? <>
      <Text>Local face comparison and guided blink/head movements. Anti-spoofing and accuracy are unvalidated; staff review is required. {policy.synthetic_only ? 'Only authorized synthetic fixtures may be uploaded.' : 'Approved biometric notices and server processing authorization are required.'}</Text>
      {!cameraPermission?.granted && <Button title="Allow camera for local capture" disabled={!localCaptureAuthorized || busy || stopped || cameraPermission?.canAskAgain === false} onPress={() => { void requestCameraPermission().catch(() => setMessage('Camera permission unavailable. Account remains pending.')); }} />}
      <Button title="Start private local facial capture once" disabled={!view || busy || stopped || !localCaptureAuthorized || !cameraPermission?.granted || view.state !== 'capture_pending'} onPress={() => { void act(async c => {
        const { createLocalGuidedCapture } = await import('./localGuidedCapture');
        const local = createLocalGuidedCapture(c.localBackend(localCaptureAuthorized), localCaptureAuthorized, policy.synthetic_only); flow.current = local;
        const result = await local.run(); setView({ ...view!, ...result }); setStopped(true);
        setMessage('Local assessment recorded or referred for review. Account remains pending; no validated anti-spoofing or automatic approval.');
      }); }} />
    </> : policy?.synthetic_only ? <Button title="Process MOCKED provider result — no verification" disabled={!view || busy || stopped || view.state !== 'capture_pending'} onPress={() => { void act(async c => { const result = await c.syntheticAssessment(); setView(result); if (result.automatic_activation) setStopped(true); setMessage(result.automatic_activation ? 'Fictional test account approved. No genuine identity verification.' : 'Synthetic result only. Pending/manual review; no identity approval.'); }); }} />
      : <Button title="Start native provider capture once" disabled={!view || busy || stopped || !genuineCaptureAuthorized || !cameraPermission?.granted || view.state !== 'capture_pending'} onPress={() => { void act(async c => { const native = new NativeKycFlow(c.nativeBackend(), genuineCaptureAuthorized); flow.current = native; const result = await native.run(); setView(result); if (result.automatic_activation) setStopped(true); setMessage(result.automatic_activation ? 'Registration automatically approved. Sign in normally to continue.' : 'Verification incomplete or uncertain. Account remains pending/manual review.'); }); }} />}
    <Text>{view ? `State: ${view.state}. ${view.synthetic_only ? 'SYNTHETIC — NOT GENUINE VERIFICATION' : view.automatic_activation ? 'Server-approved account. Fresh login required.' : 'Account PENDING; verification or eligibility incomplete.'}` : 'No attempt yet.'}</Text>
    <Button title="Read existing attempt status" disabled={!view || busy || stopped} onPress={() => { void act(async c => setView(await c.status())); }} />
    <Button title="Cancel existing attempt" disabled={!view || busy || stopped} onPress={() => { void act(async c => { setView(await c.cancel()); setStopped(true); setMessage('Cancelled. No retry or automatic approval.'); }); }} />
    <Button title="Cancel live capture" disabled={!busy || !flow.current} onPress={() => { void flow.current?.cancel(); }} />
    <Button title="Logout" disabled={busy || stopped} onPress={() => { void act(async c => { await c.logout(); setStopped(true); setPolicy(null); setView(null); setMessage('Logged out. Existing records preserved.'); }); }} />
    <Button title="Back to registration" disabled={busy} onPress={() => { client.current?.retire(); onBack?.(); }} />
    {view?.automatic_activation === true && <Button title="Sign in with newly activated account" disabled={busy} onPress={() => { client.current?.retire(); setPassword(''); onFreshLogin?.(); }} />}
  </ScrollView>;
}
