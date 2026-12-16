import { CameraView, useCameraPermissions } from 'expo-camera';
import { useEffect, useRef, useState } from 'react';
import { AppState, Button, Image, Text, View } from 'react-native';
import { CaptureFiles, nativeStorage } from '../captureFiles';
import type { CaptureImage } from '../captureImagePolicy';
import { File, Paths } from 'expo-file-system';

/** Ordinary photograph only. No face detector, embedding, score or liveness call. */
export function ManualFacePhoto({ busy, onUse, onNativeActivity }: {
  busy: boolean; onUse: (image: CaptureImage, owns: (image: CaptureImage) => boolean, clear: () => void) => Promise<void>;
  onNativeActivity: (active: boolean) => void;
}) {
  const [permission, requestPermission] = useCameraPermissions();
  const camera = useRef<CameraView | null>(null), files = useRef<CaptureFiles | null>(null);
  const [image, setImage] = useState<CaptureImage | null>(null), [ready, setReady] = useState(false);
  const [working, setWorking] = useState(false), [error, setError] = useState('');
  const [blocked, setBlocked] = useState(false);
  const alive = useRef(true), pending = useRef(false), generation = useRef(0);
  useEffect(() => {
    alive.current = true;
    try { files.current = new CaptureFiles(nativeStorage('oroconnect-manual-face')); files.current.initialize(); }
    catch { setBlocked(true); setError('Private photo storage is unavailable.'); }
    const subscription = AppState.addEventListener('change', value => {
      if (value !== 'active' && !pending.current) {
        generation.current++; setImage(null); setReady(false);
        try { files.current?.clear(); } catch { setBlocked(true); setError('Private photo cleanup failed. Leave registration.'); }
      }
    });
    return () => { alive.current = false; generation.current++; subscription.remove(); try { files.current?.clear(); } catch { /* Preserve cleanup failure. */ } };
  }, []);
  const clear = () => {
    try { files.current?.clear(); }
    catch { if (alive.current) { setBlocked(true); setError('Private photo cleanup failed. Leave registration.'); } }
    if (alive.current) { setImage(null); setReady(false); }
  };
  const clearStrict = () => {
    try { files.current?.clear(); }
    catch { if (alive.current) { setBlocked(true); setError('Private photo cleanup failed. Leave registration.'); } throw Error('Private photo cleanup failed. Leave registration and reconcile.'); }
    if (alive.current) { setImage(null); setReady(false); }
  };
  async function permit() {
    if (pending.current || busy || blocked) return;
    pending.current = true;
    try { onNativeActivity(true); await requestPermission(); }
    catch { if (alive.current) setError('Camera permission was not granted. No photo was submitted.'); }
    finally { pending.current = false; onNativeActivity(false); }
  }
  async function capture() {
    if (pending.current || busy || blocked || !camera.current || !ready || !files.current || AppState.currentState !== 'active') return;
    pending.current = true; setWorking(true); setError(''); const epoch = generation.current;
    let capturedUri: string | null = null;
    try {
      const photo = await camera.current.takePictureAsync({ quality: 1, skipProcessing: false });
      capturedUri = photo?.uri ?? null;
      if (!photo?.uri || !photo.uri.startsWith(Paths.cache.uri.replace(/\/$/, '') + '/Camera/')
        || !alive.current || epoch !== generation.current || AppState.currentState !== 'active') throw Error();
      const next = await files.current.prepare(photo.uri, 'camera');
      if (!alive.current || epoch !== generation.current || AppState.currentState !== 'active') { files.current.clear(); return; }
      setImage(next);
    } catch { if (alive.current) setError('Photo capture failed. No photo was submitted.'); }
    finally {
      // Only the exact URI returned by this capture, inside Expo Camera cache.
      if (capturedUri?.startsWith(Paths.cache.uri.replace(/\/$/, '') + '/Camera/')) {
        try { const source = new File(capturedUri); if (source.exists) source.delete(); }
        catch { if (alive.current) { setBlocked(true); clear(); setError('Temporary camera cleanup failed. Leave registration and reconcile before continuing.'); } }
      }
      pending.current = false; if (alive.current) setWorking(false);
    }
  }
  return <View style={{ gap: 12 }}>
    <Text>Take a clear photo for authorized staff to compare visually with your ID. No automated face analysis is performed.</Text>
    {error ? <Text accessibilityRole="alert">{error}</Text> : null}
    {!permission?.granted ? <Button title="Allow camera for face photo" disabled={busy || working || blocked} onPress={() => void permit()} />
      : image ? <>
        <Image source={{ uri: image.uri }} accessibilityLabel="Face photo preview" style={{ width: '100%', height: 280, resizeMode: 'contain' }} />
        <Button title="Retake face photo" disabled={busy || working || blocked} onPress={clear} />
        <Button title="Use photo for manual staff review" disabled={busy || working || blocked} onPress={() => {
          if (!files.current || !files.current.ownsForUpload(image)) { setError('Photo expired. Capture again.'); return; }
          void onUse(image, value => AppState.currentState === 'active' && !!files.current?.ownsForUpload(value), clearStrict);
        }} />
      </> : <>
        {permission?.granted && <CameraView ref={camera} facing="front" mode="picture" style={{ height: 280, width: '100%' }}
          onCameraReady={() => setReady(true)} onMountError={() => { setReady(false); setError('Camera unavailable.'); }} />}
        <Button title="Capture face photo" disabled={!ready || busy || working || blocked || !files.current} onPress={() => void capture()} />
      </>}
  </View>;
}
