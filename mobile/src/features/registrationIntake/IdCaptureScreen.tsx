import { useEffect, useRef, useState } from 'react';
import { Image, ScrollView, Text, View, useWindowDimensions } from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import * as ImagePicker from 'expo-image-picker';
import { useIsFocused } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import type { GuestStackParamList } from '@/src/navigation/types';
import { useCaptureDraft } from './CaptureDraftProvider';
import { DEVELOPMENT_NOTICE, profileReady, PROFILES } from './captureProfiles';
import { QUALITY_HELP } from './captureImagePolicy';
import { canReview } from './captureState';

export function IdCaptureScreen({ navigation }: NativeStackScreenProps<GuestStackParamList, 'RegistrationIdCapture'>) {
  const flow = useCaptureDraft();
  const [permission, requestPermission] = useCameraPermissions();
  const camera = useRef<CameraView>(null);
  const [cameraReady, setCameraReady] = useState(false);
  const [cameraFailed, setCameraFailed] = useState(false);
  const focused = useIsFocused(); const { width } = useWindowDimensions();
  const visible = __DEV__ && flow.active && focused;
  useEffect(() => { if (!visible) setCameraReady(false); }, [visible]);
  useEffect(() => navigation.addListener('beforeRemove', () => flow.retake()), [navigation, flow]);
  if (!__DEV__ || !profileReady(flow.state.idType)) return <Text>Choose an available synthetic candidate profile first.</Text>;
  if (!flow.active) return <Text>Capture paused. Recapture your synthetic image after returning.</Text>;
  const blocked = !flow.ready || flow.state.busy || !visible;
  const gallery = () => flow.capture(async () => {
    // Android's system photo picker avoids requesting access to the whole library.
    const result = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsEditing: false, quality: 1, exif: false, base64: false });
    return result.canceled ? null : result.assets?.[0]?.uri ?? null;
  }, 'gallery');
  return <ScrollView contentContainerStyle={{ padding: 20, gap: 14 }}>
    <Text accessibilityRole="header">{PROFILES[flow.state.idType].label}: FRONT — synthetic candidate</Text>
    <Text>{DEVELOPMENT_NOTICE}</Text>
    <Text>{PROFILES[flow.state.idType].instruction} Use a TEST DATA / NOT AN ID sample. No selfie.</Text>
    {!flow.state.image ? <View>
      {permission?.granted && visible ? <CameraView ref={camera} facing="back" style={{ height: Math.min(360, width) }}
        onCameraReady={() => { setCameraFailed(false); setCameraReady(true); }}
        onMountError={() => { setCameraFailed(true); setCameraReady(false); flow.retake(); }} /> : <Text>
        {permission === null ? 'Checking camera permission.' : permission?.canAskAgain === false
          ? 'Camera denied. Enable it in Android Settings, or use Gallery.' : 'Camera access is optional; Gallery remains available.'}
      </Text>}
      {!permission?.granted && permission?.canAskAgain !== false ? <PrimaryButton label="Allow camera" disabled={blocked}
        onPress={() => { void flow.capture(async () => { await requestPermission(); return null; }, 'camera'); }} /> : null}
      <Text>Keep all corners inside the photograph. The full photo is retained; no automatic ID crop.</Text>
      {cameraFailed ? <Text accessibilityRole="alert">Camera could not start. Use Gallery or leave this test flow.</Text> : null}
      <PrimaryButton label="Capture synthetic ID front" disabled={blocked || !permission?.granted || !cameraReady}
        onPress={() => { void flow.capture(async () => {
          const photo = await camera.current?.takePictureAsync({ quality: 1, exif: false, base64: false });
          return photo?.uri ?? null;
        }, 'camera'); }} />
    </View> : visible ? <Image accessibilityLabel="Synthetic ID front preview" source={{ uri: flow.state.image.uri }}
      style={{ width: '100%', height: Math.min(360, width) }} resizeMode="contain" /> : null}
    <PrimaryButton label="Choose synthetic image from Gallery" disabled={blocked} onPress={() => { void gallery(); }} />
    <Text>{QUALITY_HELP}</Text>
    {flow.state.image ? <Text>Local checks passed: decoded image, valid dimensions and measured JPEG size within 4,000,000 bytes.</Text> : null}
    {flow.state.error ? <Text accessibilityRole="alert">{flow.state.error}</Text> : null}
    <PrimaryButton label={flow.state.confirmed ? 'Clear text and all corners confirmed — undo' : 'I reviewed clear text, all corners and no glare'}
      disabled={blocked || !canReview(flow.state)} onPress={() => flow.confirm(!flow.state.confirmed)} />
    <PrimaryButton label="Recapture unclear or cropped image" disabled={blocked} onPress={flow.retake} />
    <PrimaryButton label="Review local capture" disabled={blocked || !flow.state.confirmed}
      onPress={() => navigation.navigate('RegistrationIdReview')} />
    <PrimaryButton label="Cancel capture" onPress={() => { flow.retake(); navigation.goBack(); }} />
  </ScrollView>;
}
