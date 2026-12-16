import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { CameraView, useCameraPermissions } from 'expo-camera';
import * as ImageManipulator from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { Ionicons } from '@expo/vector-icons';
import { useRef, useState } from 'react';
import { ActivityIndicator, Alert, Image, LayoutChangeEvent, Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { useRegistration } from '@/src/context/RegistrationContext';
import type {
  AuthenticatedStackParamList,
  GuestStackParamList,
  SharedFlowParamList,
} from '@/src/navigation/types';
import {
    accent,
    backgroundPrimary,
    onAccent,
    textPrimary,
    textSecondary,
} from '@/src/theme/colors';
import { globalStyles } from '@/src/theme/styles';

type FlowParamList = GuestStackParamList & AuthenticatedStackParamList & SharedFlowParamList;

type Props = NativeStackScreenProps<FlowParamList, 'Camera'>;
const ID_ASPECT_RATIO = 1.586;
const DEFAULT_GUIDE_WIDTH = 320;

type CameraLayout = { width: number; height: number };

function idTypeLabel(idType: string | null | undefined): string {
  if (idType === 'postal_id') return 'Postal ID';
  if (idType === 'drivers_license') return 'Driver’s License';
  return 'National ID';
}

export function CameraScreen({ navigation, route }: Props) {
  const [permission, requestPermission] = useCameraPermissions();
  const { idType } = useRegistration();
  const cameraRef = useRef<CameraView>(null);
  const [capturing, setCapturing] = useState(false);
  const [cameraReady, setCameraReady] = useState(false);
  const [cameraError, setCameraError] = useState('');
  const [reviewUri, setReviewUri] = useState<string | null>(null);
  const [cameraLayout, setCameraLayout] = useState<CameraLayout>({ width: 0, height: 0 });
  const showIdOverlay = route.params?.returnTo === 'OcrUpload';
  const guideWidth = cameraLayout.width > 0
    ? Math.min(DEFAULT_GUIDE_WIDTH, Math.max(240, cameraLayout.width - 32))
    : DEFAULT_GUIDE_WIDTH;
  const guideHeight = guideWidth / ID_ASPECT_RATIO;

  const onCameraLayout = (event: LayoutChangeEvent) => {
    const { width, height } = event.nativeEvent.layout;
    setCameraLayout({ width, height });
  };

  /**
   * Crop the captured photo to what the resident saw inside the on-screen ID
   * guide. The CameraView preview fills the stage with a center-crop
   * ("cover") fit and the guide is centered in the same stage, so guide
   * screen coordinates map back to image pixels by inverting that same
   * centered cover transform. The camera's upright pixels are cropped at full
   * quality here; the shared upload preparation applies the byte/size budget.
   */
  const cropToGuide = async (uri: string, photoWidth?: number, photoHeight?: number) => {
    if (!showIdOverlay || cameraLayout.width <= 0 || cameraLayout.height <= 0) return uri;

    const dimensions = photoWidth && photoHeight
      ? { width: photoWidth, height: photoHeight }
      : await new Promise<{ width: number; height: number }>((resolve, reject) => {
          Image.getSize(uri, (width, height) => resolve({ width, height }), reject);
        });
    const scale = Math.max(cameraLayout.width / dimensions.width, cameraLayout.height / dimensions.height);
    const renderedWidth = dimensions.width * scale;
    const renderedHeight = dimensions.height * scale;
    const offsetX = (cameraLayout.width - renderedWidth) / 2;
    const offsetY = (cameraLayout.height - renderedHeight) / 2;
    const originX = Math.max(0, Math.round(((cameraLayout.width - guideWidth) / 2 - offsetX) / scale));
    const originY = Math.max(0, Math.round(((cameraLayout.height - guideHeight) / 2 - offsetY) / scale));
    const width = Math.min(dimensions.width - originX, Math.round(guideWidth / scale));
    const height = Math.min(dimensions.height - originY, Math.round(guideHeight / scale));

    if (width < 2 || height < 2) return uri;
    // Camera capture already applies sensor orientation. The frame's aspect
    // ratio alone cannot determine whether text needs rotating.
    const result = await ImageManipulator.manipulateAsync(
      uri,
      [{ crop: { originX, originY, width, height } }],
      { compress: 1, format: ImageManipulator.SaveFormat.JPEG },
    );
    return result.uri;
  };

  const takePhoto = async () => {
    if (!cameraRef.current || capturing || !cameraReady) return;
    setCapturing(true);
    try {
      // Full quality capture: downscaling here would only throw away OCR detail.
      const photo = await cameraRef.current.takePictureAsync({ quality: 1 });
      if (!photo?.uri) {
        Alert.alert('Camera', 'No photo captured.');
        return;
      }
      if (showIdOverlay) {
        const croppedUri = await cropToGuide(photo.uri, photo.width, photo.height);
        setReviewUri(croppedUri);
        return;
      }
      if (route.params.returnTo === 'Complaint') {
        (navigation as NativeStackScreenProps<AuthenticatedStackParamList>['navigation']).popTo(
          'MainTabs',
          {
            screen: 'ComplaintsTab',
            params: {
              screen: 'Complaint',
              params: { capturedImageUri: photo.uri, capturedImageOwnerId: route.params.complaintUserId },
            },
          }
        );
      } else if (route.params.returnTo === 'OcrUpload') {
        navigation.navigate('OcrUpload', { capturedImageUri: photo.uri });
      } else {
        navigation.goBack();
      }
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to capture photo.';
      Alert.alert('Camera', message);
    } finally {
      setCapturing(false);
    }
  };

  const pickFromGallery = async () => {
    if (capturing) return;
    try {
      if (showIdOverlay) {
        const perm = await ImagePicker.requestMediaLibraryPermissionsAsync();
        if (!perm.granted) {
          Alert.alert('Permission required', 'Please allow photo library access to select an ID image.');
          return;
        }
      }
      const res = await ImagePicker.launchImageLibraryAsync({
        mediaTypes: ImagePicker.MediaTypeOptions.Images,
        quality: 1,
        allowsEditing: false,
      });
      if (res.canceled) return;
      const uri = res.assets?.[0]?.uri;
      if (!uri) return;
      if (showIdOverlay) {
        navigation.navigate('OcrUpload', { capturedImageUri: uri });
      } else if (route.params.returnTo === 'Complaint') {
        (navigation as NativeStackScreenProps<AuthenticatedStackParamList>['navigation']).popTo(
          'MainTabs',
          {
            screen: 'ComplaintsTab',
            params: {
              screen: 'Complaint',
              params: { capturedImageUri: uri, capturedImageOwnerId: route.params.complaintUserId },
            },
          }
        );
      } else {
        navigation.goBack();
      }
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to open gallery.';
      Alert.alert('Gallery', message);
    }
  };

  const useReviewedPhoto = () => {
    if (!reviewUri) return;
    navigation.navigate('OcrUpload', { capturedImageUri: reviewUri });
    setReviewUri(null);
  };

  if (!permission) {
    return (
      <View style={styles.center}>
        <ActivityIndicator size="large" color={accent} />
        <Text style={styles.hint}>Checking camera permission…</Text>
      </View>
    );
  }

  if (!permission.granted) {
    return (
      <View style={styles.center}>
        <Text style={styles.permissionTitle}>Camera access</Text>
        <Text style={styles.hint}>Camera permission is required to take photos.</Text>
        <Pressable
          onPress={() => void requestPermission()}
          style={({ pressed }) => [globalStyles.buttonPrimary, { marginTop: 20 }, pressed && { opacity: 0.92 }]}>
          <Text style={globalStyles.buttonPrimaryText}>Allow camera</Text>
        </Pressable>
        <Pressable accessibilityRole="button" accessibilityLabel="Cancel camera permission" onPress={() => navigation.goBack()} style={globalStyles.buttonOutline}><Text style={globalStyles.buttonOutlineText}>Back</Text></Pressable>
      </View>
    );
  }

  return (
    <SafeAreaView style={styles.container} edges={['top', 'bottom']}>
      {showIdOverlay && !reviewUri ? (
        <View style={styles.scannerHeader}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Go back"
            onPress={() => navigation.goBack()}
            hitSlop={12}
            style={styles.scannerBack}>
            <Ionicons name="chevron-back" size={26} color="#FFFFFF" />
          </Pressable>
          <Text style={styles.scannerTitle}>Scan {idTypeLabel(idType)}</Text>
          <View style={styles.scannerSpacer} />
        </View>
      ) : null}
      <View style={styles.cameraStage} onLayout={onCameraLayout}>
        <CameraView style={styles.camera} facing="back" ref={cameraRef} onCameraReady={() => {setCameraReady(true);setCameraError('')}} onMountError={() => {setCameraReady(false);setCameraError('Could not start the camera. Return to your form and try again, or choose a gallery photo.')}} />
      {reviewUri ? (
        <View style={styles.reviewPanel}>
          <Text style={styles.reviewTitle}>Review your ID photo</Text>
          <Text style={styles.reviewHint}>
            Make sure the entire ID is visible and the text is clear before continuing.
          </Text>
          <Image source={{ uri: reviewUri }} style={[styles.reviewImage, { aspectRatio: ID_ASPECT_RATIO }]} resizeMode="contain" />
          <Text style={styles.reviewNote}>This exact image will be used for OCR.</Text>
          <View style={styles.actions}>
            <Pressable onPress={() => setReviewUri(null)} style={[globalStyles.buttonOutline, styles.actionBtn]}>
              <Text style={globalStyles.buttonOutlineText}>Retake</Text>
            </Pressable>
            <Pressable onPress={useReviewedPhoto} style={[globalStyles.buttonPrimary, styles.actionBtn]}>
              <Text style={globalStyles.buttonPrimaryText}>Use This Photo</Text>
            </Pressable>
          </View>
        </View>
      ) : null}
      {showIdOverlay && !reviewUri ? (
        <View pointerEvents="none" style={styles.overlay}>
          <View style={styles.overlayTop}>
            <Text style={styles.guideTitle}>Position the entire ID inside the frame</Text>
          </View>
          <View style={styles.overlayMiddle}>
            <View style={styles.overlaySide} />
            <View style={[styles.frame, { width: guideWidth, height: guideHeight }]}>
              <View style={[styles.corner, styles.cornerTL]} />
              <View style={[styles.corner, styles.cornerTR]} />
              <View style={[styles.corner, styles.cornerBL]} />
              <View style={[styles.corner, styles.cornerBR]} />
            </View>
            <View style={styles.overlaySide} />
          </View>
          <View style={styles.overlayBottom}>
            <Text style={styles.guideHint}>Keep all four corners visible</Text>
            <Text style={styles.guideSub}>Hold your phone steady</Text>
          </View>
        </View>
      ) : null}
      </View>
      {!reviewUri ? <View style={styles.captureBar}>
        {cameraError ? <Text accessibilityRole="alert" style={{color:'#FFFFFF'}}>{cameraError}</Text> : !cameraReady ? <Text accessibilityLiveRegion="polite" style={{color:'#FFFFFF'}}>Starting camera...</Text> : null}
        <Pressable
          onPress={() => void takePhoto()}
          disabled={capturing || !cameraReady}
          accessibilityRole="button"
          accessibilityLabel={showIdOverlay ? 'Capture ID photo' : 'Capture complaint photo'}
          style={({ pressed }) => [
            styles.captureBtn,
            (capturing || !cameraReady) && { opacity: 0.6 },
            pressed && !capturing && { opacity: 0.9 },
          ]}>
          {capturing ? (
            <ActivityIndicator color={onAccent} />
          ) : (
            <Text style={styles.captureBtnText}>CAPTURE</Text>
          )}
        </Pressable>
        <View style={styles.secondaryRow}>
          <Pressable
            onPress={() => navigation.goBack()}
            style={({ pressed }) => [
              globalStyles.buttonOutline,
              styles.actionBtn,
              pressed && { opacity: 0.92 },
            ]}>
            <Text style={globalStyles.buttonOutlineText}>Cancel</Text>
          </Pressable>
          <Pressable
            onPress={() => void pickFromGallery()}
            style={({ pressed }) => [
              globalStyles.buttonOutline,
              styles.actionBtn,
              pressed && { opacity: 0.92 },
            ]}>
            <Text style={globalStyles.buttonOutlineText}>Gallery</Text>
          </Pressable>
        </View>
      </View> : null}
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#000' },
  scannerHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: '#071E3E',
    paddingHorizontal: 8,
    paddingVertical: 6,
  },
  scannerBack: {
    width: 40,
    height: 40,
    alignItems: 'center',
    justifyContent: 'center',
  },
  scannerTitle: {
    flex: 1,
    color: '#FFFFFF',
    fontSize: 19,
    fontWeight: '700',
    textAlign: 'center',
  },
  scannerSpacer: { width: 40 },
  cameraStage: { flex: 1, backgroundColor: '#000' },
  camera: { flex: 1, backgroundColor: '#000' },
  reviewPanel: {
    ...StyleSheet.absoluteFillObject,
    zIndex: 3,
    backgroundColor: backgroundPrimary,
    justifyContent: 'center',
    paddingHorizontal: 20,
    paddingVertical: 24,
  },
  reviewTitle: {
    color: textPrimary,
    fontSize: 20,
    fontWeight: '800',
    textAlign: 'center',
  },
  reviewImage: {
    width: '100%',
    maxHeight: 280,
    marginTop: 14,
    backgroundColor: '#000',
    borderRadius: 12,
    overflow: 'hidden',
  },
  reviewHint: {
    color: textSecondary,
    fontSize: 13,
    lineHeight: 19,
    textAlign: 'center',
    paddingHorizontal: 12,
    marginTop: 8,
  },
  reviewNote: {
    color: textSecondary,
    fontSize: 12,
    textAlign: 'center',
    marginTop: 8,
  },
  overlay: {
    ...StyleSheet.absoluteFillObject,
    justifyContent: 'center',
    alignItems: 'stretch',
  },
  overlayTop: {
    flex: 1,
    backgroundColor: 'rgba(10,22,40,0.72)', // #0A1628
    justifyContent: 'flex-end',
    alignItems: 'center',
    paddingBottom: 12,
    paddingHorizontal: 24,
  },
  guideTitle: {
    color: '#FFFFFF',
    fontSize: 15,
    fontWeight: '700',
    textAlign: 'center',
  },
  overlayMiddle: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  overlaySide: {
    flex: 1,
    alignSelf: 'stretch',
    backgroundColor: 'rgba(10,22,40,0.72)',
  },
  overlayBottom: {
    flex: 1,
    backgroundColor: 'rgba(10,22,40,0.72)',
    alignItems: 'center',
    paddingTop: 12,
    gap: 2,
  },
  guideHint: {
    color: '#FFFFFF',
    fontSize: 14,
    fontWeight: '600',
    textAlign: 'center',
  },
  guideSub: {
    color: 'rgba(255,255,255,0.75)',
    fontSize: 13,
    textAlign: 'center',
  },
  frame: {
    width: 320,
    height: 200,
    borderRadius: 12,
    backgroundColor: 'transparent',
    justifyContent: 'flex-end',
    overflow: 'visible',
  },
  corner: {
    position: 'absolute',
    width: 30,
    height: 30,
    borderColor: '#E5A614',
  },
  cornerTL: {
    top: 0,
    left: 0,
    borderTopWidth: 4,
    borderLeftWidth: 4,
    borderTopLeftRadius: 12,
  },
  cornerTR: {
    top: 0,
    right: 0,
    borderTopWidth: 4,
    borderRightWidth: 4,
    borderTopRightRadius: 12,
  },
  cornerBL: {
    bottom: 0,
    left: 0,
    borderBottomWidth: 4,
    borderLeftWidth: 4,
    borderBottomLeftRadius: 12,
  },
  cornerBR: {
    bottom: 0,
    right: 0,
    borderBottomWidth: 4,
    borderRightWidth: 4,
    borderBottomRightRadius: 12,
  },
  captureBar: {
    paddingHorizontal: 14,
    paddingVertical: 14,
    paddingBottom: 18,
    backgroundColor: '#071E3E',
    gap: 10,
  },
  captureBtn: {
    minHeight: 56,
    borderRadius: 28,
    backgroundColor: '#E5A614',
    alignItems: 'center',
    justifyContent: 'center',
  },
  captureBtnText: {
    color: '#071E3E',
    fontSize: 17,
    fontWeight: '800',
    letterSpacing: 1.5,
  },
  secondaryRow: {
    flexDirection: 'row',
    gap: 12,
  },
  actions: {
    marginTop: 16,
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    gap: 12,
  },
  actionBtn: {
    flex: 1,
    minWidth: 120,
  },
  center: {
    flex: 1,
    justifyContent: 'center',
    alignItems: 'center',
    padding: 24,
    gap: 14,
    backgroundColor: backgroundPrimary,
  },
  permissionTitle: {
    fontSize: 18,
    fontWeight: '700',
    color: textPrimary,
    marginBottom: 4,
    textAlign: 'center',
  },
  hint: {
    color: textSecondary,
    textAlign: 'center',
    fontSize: 15,
    lineHeight: 22,
    maxWidth: 320,
  },
});
