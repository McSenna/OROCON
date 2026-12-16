import { useEffect, useRef, useState } from 'react';
import { AppState, Button, Image, ScrollView, Text, View } from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { File, Paths } from 'expo-file-system';
import { CaptureFiles, nativeStorage } from '../registrationIntake/captureFiles';
import { GUIDANCE, ownedCameraOutput, SyntheticKycCaptureSession } from './captureSession';

const instructions = {
  face_front: 'Face the front camera and keep the face area inside the preview.',
  look_left: 'Guidance rehearsal: slowly turn left, then return to centre.',
  look_right: 'Guidance rehearsal: slowly turn right, then return to centre.',
  blink: 'Guidance rehearsal: blink, then look at the camera.',
};

/** Separate opt-in development entry. Does not mount AuthProvider or contact an
 * API. Use a fictional mannequin/cartoon, never a person's face. Real PAD must
 * use a validated native provider component, not these acknowledgment buttons. */
export function SyntheticKycCaptureScreen({ enabled }: { enabled: boolean }) {
  const [permission, requestPermission] = useCameraPermissions();
  const [synthetic, setSynthetic] = useState(false);
  const [cameraReady, setCameraReady] = useState(false);
  const [message, setMessage] = useState('Synthetic-only camera rehearsal. No liveness or face matching.');
  const [active, setActive] = useState(AppState.currentState === 'active');
  const camera = useRef<CameraView>(null); const session = useRef<SyntheticKycCaptureSession | null>(null);
  const mounted = useRef(true);
  const [, render] = useState(0); const refresh = () => { if (mounted.current) render(v => v + 1); };
  useEffect(() => {
    if (!enabled || !__DEV__) return;
    mounted.current = true;
    const files = new CaptureFiles(nativeStorage('oroconnect-kyc-synthetic'));
    const local = new SyntheticKycCaptureSession(files, uri => {
      if (!ownedCameraOutput(uri, Paths.cache.uri)) throw Error('UNEXPECTED_CAMERA_OUTPUT');
      const file = new File(uri); if (file.exists) file.delete();
    });
    session.current = local;
    const listener = AppState.addEventListener('change', next => {
      setActive(next === 'active'); setCameraReady(false);
      if (next !== 'active') { local.invalidate(); setSynthetic(false); refresh(); }
    });
    const timer = setInterval(() => { local.tick(); refresh(); }, 1000);
    return () => { mounted.current = false; clearInterval(timer); listener.remove(); local.dispose(); session.current = null; };
  }, [enabled]);
  if (!enabled || !__DEV__) return <Text>KYC development capture disabled. No requests or camera capture.</Text>;
  const state = session.current?.view();
  const step = GUIDANCE[state?.step ?? 0];
  const act = (work: () => void) => { try { work(); } catch { setMessage('Action unavailable. Check permission, synthetic gate and time limit.'); } refresh(); };
  return <ScrollView contentContainerStyle={{ padding: 20, gap: 14 }}>
    <Text accessibilityRole="header">Module 01B synthetic camera rehearsal</Text>
    <Text>{message}</Text>
    <Text>No uploads, biometric scores or account approval. Buttons acknowledge instructions; they do not detect head movements or blinking.</Text>
    <Button title={`${synthetic ? '[x]' : '[ ]'} Only a fictional mannequin/cartoon, no real face`} disabled={!!state?.active}
      onPress={() => setSynthetic(v => !v)} />
    {!permission?.granted ? <Button title="Request front-camera permission" disabled={!active || !synthetic || permission?.canAskAgain === false}
      onPress={() => { void requestPermission().catch(() => setMessage('Camera permission unavailable.')); }} /> : null}
    {permission?.canAskAgain === false && !permission.granted ? <Text>Permission denied. Leave this flow; no gallery substitution for live capture.</Text> : null}
    {!state?.active ? <Button title="Begin 180-second local rehearsal" disabled={!active || !synthetic || !permission?.granted}
      onPress={() => act(() => session.current?.start(synthetic, permission?.granted === true))} /> : null}
    {state?.active && active && permission?.granted && !state.image ? <View>
      <CameraView ref={camera} facing="front" mirror={false} style={{ height: 320 }}
        onCameraReady={() => setCameraReady(true)} onMountError={() => {
          session.current?.invalidate('Front camera unavailable.'); setCameraReady(false); refresh();
        }} />
      {step ? <><Text>{instructions[step]}</Text><Button title="Acknowledge guidance (not detected)" disabled={state.busy || !cameraReady}
        onPress={() => act(() => session.current?.acknowledge())} /></> : <Button title="Capture fictional subject only" disabled={state.busy || !cameraReady}
        onPress={() => { void session.current?.capture(async () => {
          const photo = await camera.current?.takePictureAsync({ quality: 1, exif: false, base64: false });
          return photo?.uri ?? null;
        }).then(refresh).catch(() => setMessage('Capture unavailable.')); refresh(); }} />}
    </View> : null}
    {active && state?.image ? <><Image accessibilityLabel="Synthetic front capture preview" source={{ uri: state.image.uri }}
      style={{ height: 320, width: '100%' }} resizeMode="contain" />
      <Button title="Confirm local preview only" disabled={state.busy || state.completed} onPress={() => act(() => session.current?.confirm())} /></> : null}
    {state?.completed ? <Text>Local preview confirmed. Liveness NOT PERFORMED. Face matching NOT PERFORMED. Registration remains pending.</Text> : null}
    {state?.error ? <Text accessibilityRole="alert">{state.error}</Text> : null}
    <Button title="Discard local capture / cancel" onPress={() => { session.current?.invalidate(); setSynthetic(false); setCameraReady(false); refresh(); }} />
    <Text>Temporary copies are cleared on cancel, background and unmount. Process death, task-switcher protection and native cache behavior require device testing. No retention policy is claimed.</Text>
  </ScrollView>;
}
