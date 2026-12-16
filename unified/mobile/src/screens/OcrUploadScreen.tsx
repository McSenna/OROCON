import { typography } from '@/src/theme/typography';
/**
 * OroConnect Resident Mobile — OCR Government ID capture screen.
 *
 * SIMPLIFIED Step 2 companion screen (stabilization pass):
 * - Single navy in-screen header (the native stack header is hidden for the
 *   OcrUpload route in AppNavigator; do NOT re-enable it here).
 * - Step 2's RegistrationContext idType is the source of truth. This screen
 *   shows a compact "Selected ID" card; "Change" expands the SAME three
 *   supported types locally (national_id, postal_id, drivers_license).
 * - Capture → Retake → Extract → resident-friendly preview → Use This Data
 *   back to Register (ocrAutofill). No auto-submit, no auto-advance.
 *
 * FUNCTIONALITY PRESERVED: expo-image-picker gallery, Camera screen capture
 * (returnTo 'OcrUpload'), POST /ocr/register-extract-id (guest) or
 * /ocr/extract-id (logged in), multipart keys `id_type` + `image`, OcrResponse
 * envelope handling, Alert-based errors, single loading boolean, useData
 * navigation back to Register with ocrAutofill (or FaceVerification retry).
 * No flash control: the Camera implementation has no flash/torch support.
 */

import { Ionicons } from '@expo/vector-icons';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import * as ImagePicker from 'expo-image-picker';
import { useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  Image,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';

import { useAuth } from '@/src/context/AuthContext';
import { useRegistration } from '@/src/context/RegistrationContext';
import type { RootStackParamList } from '@/src/navigation/types';
import { prepareIdentityUpload } from '@/src/services/identityImages';
import { postIdentityMultipart } from '@/src/services/identityUpload';
import { accent, danger, muted, success, textPrimary, textSecondary, warning, navy, primary, background, surface } from '@/src/theme/colors';
import { identityUploadError } from '@/src/utils/identityImage';

type Props = NativeStackScreenProps<RootStackParamList, 'OcrUpload'>;

type IdType = 'national_id' | 'postal_id' | 'drivers_license';

type OcrData = {
  full_name: string;
  address: string;
  birthdate: string;
  id_number: string;
};

type OcrResponse = {
  success: boolean;
  message: string;
  data: OcrData;
  confidence?: 'high' | 'medium' | 'low';
  raw_text?: string;
  processing_time_ms?: number | null;
  document_validation?: { outcome?: string; recognized_type?: string; authenticity_verified?: boolean };
};

const ID_TYPE_OPTIONS: { key: IdType; label: string; icon: keyof typeof Ionicons.glyphMap }[] = [
  { key: 'national_id', label: 'National ID', icon: 'card-outline' },
  { key: 'postal_id', label: 'Postal ID', icon: 'mail-outline' },
  { key: 'drivers_license', label: 'Driver’s License', icon: 'car-outline' },
];

const NAVY = navy;
const NAVY_BUTTON = primary;
const PAGE = background;
const WHITE = surface;
const FRAME_BG = '#0B2542';

function isIdType(value: unknown): value is IdType {
  return value === 'national_id' || value === 'postal_id' || value === 'drivers_license';
}

function idTypeLabel(idType: IdType): string {
  return ID_TYPE_OPTIONS.find((o) => o.key === idType)?.label ?? 'National ID';
}

function idTypeIcon(idType: IdType): keyof typeof Ionicons.glyphMap {
  return ID_TYPE_OPTIONS.find((o) => o.key === idType)?.icon ?? 'card-outline';
}

function confidenceLabel(confidence: 'high' | 'medium' | 'low'): string {
  if (confidence === 'high') return 'High scan confidence';
  if (confidence === 'medium') return 'Medium scan confidence';
  return 'Low scan confidence';
}

export function OcrUploadScreen({ navigation, route }: Props) {
  const { user } = useAuth();
  const {
    idType: registeredIdType,
    setIdImageUri,
    setIdType: setRegistrationIdType,
    setOcrData,
  } = useRegistration();
  const isLoggedIn = Boolean(user?.id);
  // Step 2 selection is the source of truth; default only when nothing chosen yet.
  const [idType, setIdType] = useState<IdType>(
    isIdType(registeredIdType) ? registeredIdType : 'national_id',
  );
  const [changingIdType, setChangingIdType] = useState(false);
  const [imageUri, setImageUri] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [uploadProgress, setUploadProgress] = useState<number | null>(null);
  const scanInFlight = useRef(false);
  const scanController = useRef<AbortController | null>(null);
  const alive = useRef(true);
  useEffect(() => {
    alive.current = true;
    return () => { alive.current = false; scanController.current?.abort(); };
  }, []);
  const [result, setResult] = useState<{
    data: OcrData;
    rawText: string;
    confidence: 'high' | 'medium' | 'low';
    processingTimeMs: number | null;
  } | null>(null);
  const [showRaw, setShowRaw] = useState(false);
  const previousIdType = useRef(idType);
  useEffect(() => {
    if (previousIdType.current !== idType) { setResult(null); setOcrData(null); }
    previousIdType.current = idType;
  }, [idType, setOcrData]);

  useEffect(() => {
    setRegistrationIdType(idType);
    const captured = route.params?.capturedImageUri;
    if (captured) {
      setImageUri(captured);
      setIdImageUri(captured);
      setOcrData(null);
      setResult(null);
      navigation.setParams({ capturedImageUri: undefined });
    }
  }, [idType, navigation, route.params?.capturedImageUri, setIdImageUri, setOcrData, setRegistrationIdType]);

  const canScan = useMemo(() => !loading && !!imageUri, [imageUri, loading]);

  const pickFromGallery = async () => {
    if (loading) return;
    try {
      const perm = await ImagePicker.requestMediaLibraryPermissionsAsync();
      if (!perm.granted) {
        Alert.alert('Permission required', 'Please allow photo library access to select an ID image.');
        return;
      }

      const res = await ImagePicker.launchImageLibraryAsync({
        mediaTypes: ImagePicker.MediaTypeOptions.Images,
        quality: 1,
        allowsEditing: false,
      });
      if (res.canceled) return;
      const uri = res.assets?.[0]?.uri;
      if (!uri) return;

      setImageUri(uri);
      setIdImageUri(uri);
      setOcrData(null);
      setResult(null);
    } catch (e) {
      const message = e instanceof Error ? e.message : 'Failed to open gallery.';
      Alert.alert('Gallery', message);
    }
  };

  const openCamera = () => {
    if (loading) return;
    navigation.navigate('Camera', { returnTo: 'OcrUpload' });
  };

  const retake = () => {
    if (loading) return;
    setImageUri(null);
    setIdImageUri(null);
    setOcrData(null);
    setResult(null);
    setShowRaw(false);
  };

  const scan = async () => {
    if (!imageUri || scanInFlight.current) return;
    scanInFlight.current = true;
    const controller = new AbortController();
    scanController.current = controller;
    setLoading(true);
    setUploadProgress(null);
    setResult(null);
    setOcrData(null);

    try {
      const image = await prepareIdentityUpload(imageUri);
      if (!alive.current || controller.signal.aborted) return;
      setImageUri(image.uri);
      setIdImageUri(image.uri);
      const endpoint = isLoggedIn ? '/ocr/extract-id' : '/ocr/register-extract-id';
      const res = await postIdentityMultipart<OcrResponse>(endpoint, { id_type: idType }, { image }, percent => {
        if (alive.current) setUploadProgress(percent);
      }, controller.signal);
      if (!alive.current || controller.signal.aborted) return;

      const body = res.data;
      if (!body || typeof body !== 'object' || typeof body.success !== 'boolean') {
        Alert.alert('Scan failed', 'Invalid server response. Please try again.');
        return;
      }

      if (!body.success) {
        Alert.alert('Scan failed', 'Unable to read this ID. Retake a clear photo and retry.');
        return;
      }

      const values = body.data;
      const fields = ['full_name', 'address', 'birthdate', 'id_number'] as const;
      if (!values || typeof values !== 'object' || !fields.every(field => typeof values[field] === 'string')) {
        Alert.alert('Scan failed', 'Invalid server response. Your details are kept. Please retry.');
        return;
      }
      if (!fields.some(field => values[field].trim() !== '')) {
        Alert.alert('Scan failed', 'Unable to read this ID. Retake a clear photo and retry.');
        return;
      }
      if (body.document_validation?.outcome !== 'content_recognized'
        || body.document_validation.recognized_type !== idType
        || body.document_validation.authenticity_verified !== false
        || !(['full_name', 'birthdate', 'id_number'] as const).every(field => values[field].trim() !== '')) {
        Alert.alert('Scan failed', 'The server did not confirm readable content for the selected ID type. Retake the ID or ask barangay staff for assistance.');
        return;
      }

      setResult({
        data: { full_name: values.full_name, address: values.address, birthdate: values.birthdate, id_number: values.id_number },
        rawText: String(body.raw_text ?? ''),
        confidence: body.confidence === 'high' || body.confidence === 'medium' || body.confidence === 'low' ? body.confidence : 'low',
        processingTimeMs: typeof body.processing_time_ms === 'number' ? body.processing_time_ms : null,
      });
    } catch (err) {
      if (alive.current && !controller.signal.aborted) Alert.alert('Scan failed', identityUploadError(err));
    } finally {
      scanInFlight.current = false;
      if (alive.current) setLoading(false);
    }
  };

  const useData = () => {
    if (!result) return;
    if (isLoggedIn) {
      Alert.alert(
        'Review complete',
        result.confidence === 'low'
          ? 'OCR confidence is low. You can still continue, but staff may ask you to retake the ID photo.'
          : 'Continue to face verification when you are ready. AI suggestions are not guaranteed to be correct.',
        [
          { text: 'Stay here', style: 'cancel' },
          {
            text: 'Continue to face verification',
            onPress: () => navigation.navigate('FaceVerification', { flow: 'retry' }),
          },
        ]
      );
      return;
    }
    navigation.navigate('Register', {
      ocrAutofill: {
        ...result.data,
        raw_text: result.rawText,
        id_type: idType,
      },
    });
  };

  return (
    <SafeAreaView style={styles.safe} edges={['top', 'bottom', 'left', 'right']}>
      <StatusBar style="light" />
      <View style={styles.header}>
        <Pressable accessibilityState={{ disabled: loading }}
          accessibilityRole="button"
          accessibilityLabel="Go back"
          onPress={() => navigation.goBack()}
          disabled={loading}
          hitSlop={12}
          style={styles.backButton}>
          <Ionicons name="chevron-back" size={26} color={WHITE} />
        </Pressable>
        <Text style={styles.headerTitle}>Scan Government ID</Text>
        <View style={styles.headerSpacer} />
      </View>

      <ScrollView
        style={styles.scroll}
        contentContainerStyle={styles.scrollContent}
        keyboardShouldPersistTaps="handled"
        showsVerticalScrollIndicator={false}
        bounces={false}>
        {/* SELECTED ID TYPE (source of truth lives on Register Step 2) */}
        <View style={styles.card}>
          <Text style={styles.cardTitle}>{idTypeLabel(idType)}</Text>
          <Text style={styles.cardSub}>Selected ID type</Text>

          <View style={styles.selectedRow}>
            <View style={styles.selectedIconWrap}>
              <Ionicons name={idTypeIcon(idType)} size={22} color={accent} />
            </View>
            <Text style={styles.selectedLabel}>{idTypeLabel(idType)}</Text>
            <Pressable accessibilityState={{ disabled: loading }}
              accessibilityRole="button"
              accessibilityLabel={changingIdType ? 'Close ID type options' : 'Change ID type'}
              onPress={() => setChangingIdType((prev) => !prev)}
              disabled={loading}
              hitSlop={8}
              style={styles.changeBtn}>
              <Text style={styles.changeBtnText}>{changingIdType ? 'Done' : 'Change'}</Text>
            </Pressable>
          </View>

          {changingIdType && (
            <View style={styles.typeList}>
              {ID_TYPE_OPTIONS.map((opt) => {
                const active = idType === opt.key;
                return (
                  <Pressable
                    key={opt.key}
                    accessibilityRole="radio"
                    accessibilityState={{ checked: active }}
                    accessibilityLabel={opt.label}
                    onPress={() => {
                      setIdType(opt.key);
                      setRegistrationIdType(opt.key);
                      setChangingIdType(false);
                    }}
                    disabled={loading}
                    style={({ pressed }) => [
                      styles.typeOption,
                      active && styles.typeOptionActive,
                      pressed && !loading && { opacity: 0.92 },
                    ]}>
                    <Ionicons name={opt.icon} size={20} color={active ? accent : muted} />
                    <Text style={[styles.typeLabel, active && styles.typeLabelActive]}>{opt.label}</Text>
                    {active && <Ionicons name="checkmark" size={18} color={accent} />}
                  </Pressable>
                );
              })}
            </View>
          )}
        </View>

        {/* CAPTURE */}
        <View style={styles.card}>
          <Text style={styles.cardTitle}>Capture your ID</Text>
          <Text style={styles.cardSub}>Position the entire ID inside the frame.</Text>

          <View style={styles.frame}>
            {imageUri ? (
              <Image accessibilityLabel="Selected government ID photo" source={{ uri: imageUri }} style={styles.frameImage} resizeMode="contain" />
            ) : (
              <View style={styles.frameEmpty}>
                <Ionicons name="card-outline" size={40} color="rgba(255,255,255,0.55)" />
                <Text style={styles.frameEmptyText}>ID preview</Text>
                <Text style={styles.frameEmptySub}>Use Camera or Gallery below.</Text>
              </View>
            )}
          </View>

          <View style={styles.actionRow}>
            <Pressable accessibilityState={{ disabled: loading }}
              accessibilityRole="button"
              accessibilityLabel="Choose from gallery"
              onPress={() => void pickFromGallery()}
              disabled={loading}
              style={({ pressed }) => [
                styles.outlineBtn,
                styles.actionBtn,
                loading && { opacity: 0.6 },
                pressed && !loading && { opacity: 0.9 },
              ]}>
              <Ionicons name="image-outline" size={18} color={accent} />
              <Text style={styles.outlineBtnText}>Gallery</Text>
            </Pressable>

            <Pressable accessibilityState={{ disabled: loading }}
              accessibilityRole="button"
              accessibilityLabel="Open camera"
              onPress={openCamera}
              disabled={loading}
              style={({ pressed }) => [
                styles.navyBtn,
                styles.actionBtn,
                loading && { opacity: 0.6 },
                pressed && !loading && { opacity: 0.9 },
              ]}>
              <Ionicons name="camera-outline" size={18} color={WHITE} />
              <Text style={styles.navyBtnText}>Camera</Text>
            </Pressable>
          </View>

          {imageUri ? (
            <Pressable accessibilityState={{ disabled: loading }}
              accessibilityRole="button"
              accessibilityLabel="Retake ID photo"
              onPress={retake}
              disabled={loading}
              style={({ pressed }) => [
                styles.outlineBtn,
                styles.fullBtn,
                loading && { opacity: 0.6 },
                pressed && !loading && { opacity: 0.9 },
              ]}>
              <Ionicons name="refresh-outline" size={18} color={accent} />
              <Text style={styles.outlineBtnText}>Retake</Text>
            </Pressable>
          ) : null}

          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Extract ID details"
            accessibilityState={{ disabled: !canScan, busy: loading }}
            onPress={() => void scan()}
            disabled={!canScan}
            style={({ pressed }) => [
              styles.primaryBtn,
              !canScan && styles.primaryBtnDisabled,
              pressed && canScan && { opacity: 0.92 },
            ]}>
            {loading ? (
              <View style={styles.btnRow}>
                <ActivityIndicator color={WHITE} />
                <Text style={styles.primaryBtnText}>Processing ID…</Text>
              </View>
            ) : (
              <View style={styles.btnRow}>
                <Text style={styles.primaryBtnText}>Extract ID Details</Text>
                <Ionicons name="arrow-forward" size={18} color={WHITE} />
              </View>
            )}
          </Pressable>
          {loading && (
            <Text style={styles.processingNote}>{uploadProgress === null ? 'Preparing photo and secure upload…' : uploadProgress < 100 ? `Uploading photo: ${uploadProgress}%` : 'Reading information from your ID. Please wait…'}</Text>
          )}
        </View>

        {/* TIPS */}
        <View style={styles.card}>
          <Text style={styles.cardTitle}>Tips for a clear scan</Text>
          <TipRow text="Keep all four corners visible" />
          <TipRow text="Use good lighting" />
          <TipRow text="Avoid glare" />
          <TipRow text="Keep the image steady" />
          <TipRow text="Make sure text is readable" />
        </View>

        {/* RESULT */}
        {result ? (
          <View style={styles.card}>
            <Text style={styles.cardTitle}>Preview</Text>
            <Text style={styles.cardSub}>
              Please review the extracted information carefully.
            </Text>

            <View
              style={[
                styles.confBanner,
                result.confidence === 'high'
                  ? styles.confHigh
                  : result.confidence === 'medium'
                    ? styles.confMed
                    : styles.confLow,
              ]}>
              <Ionicons
                name={result.confidence === 'high' ? 'checkmark-circle-outline' : result.confidence === 'medium' ? 'alert-circle-outline' : 'warning-outline'}
                size={18}
                color={result.confidence === 'high' ? success : result.confidence === 'medium' ? warning : danger}
              />
              <View style={styles.confTextWrap}>
                <Text style={styles.confTitle}>{confidenceLabel(result.confidence)}</Text>
                <Text style={styles.confText}>
                  {result.confidence === 'high'
                    ? 'Excellent scan quality.'
                    : result.confidence === 'medium'
                      ? 'Please verify extracted information carefully.'
                      : 'Low OCR confidence. Consider retaking the image.'}
                </Text>
              </View>
            </View>

            <View style={styles.kv}>
              <Text style={styles.k}>Full name</Text>
              <Text style={styles.v}>{result.data.full_name || '—'}</Text>
            </View>
            <View style={styles.kv}>
              <Text style={styles.k}>Address</Text>
              <Text style={styles.v}>{result.data.address || '—'}</Text>
            </View>
            <View style={styles.kv}>
              <Text style={styles.k}>Birthdate</Text>
              <Text style={styles.v}>{result.data.birthdate || '—'}</Text>
            </View>
            <View style={styles.kv}>
              <Text style={styles.k}>ID number</Text>
              <Text style={styles.v}>{result.data.id_number || '—'}</Text>
            </View>

            <Pressable
              onPress={useData}
              accessibilityRole="button"
              accessibilityLabel={isLoggedIn ? 'Confirm and continue' : 'Use this data'}
              style={({ pressed }) => [styles.primaryBtn, pressed && { opacity: 0.92 }]}>
              <Text style={styles.primaryBtnText}>
                {isLoggedIn ? 'Confirm & continue' : 'Use This Data'}
              </Text>
            </Pressable>

            <Text style={styles.nextStepLabel}>
              {isLoggedIn
                ? 'Next: capture one face photo for administrator review.'
                : 'After using this data, review the details on the registration form (Step 2).'}
            </Text>

            {__DEV__ ? (
              <View style={styles.devRawWrap}>
                <Pressable
                  onPress={() => setShowRaw((p) => !p)}
                  accessibilityRole="button"
                  accessibilityLabel={showRaw ? 'Hide raw OCR text' : 'Show raw OCR text'}
                  style={({ pressed }) => [styles.outlineBtn, pressed && { opacity: 0.9 }]}>
                  <Text style={styles.outlineBtnText}>{showRaw ? 'Hide raw text' : 'Show raw text'}</Text>
                </Pressable>
                {showRaw ? (
                  <View style={styles.rawBox}>
                    <Text style={styles.rawText}>{result.rawText || 'No raw text returned.'}</Text>
                  </View>
                ) : null}
              </View>
            ) : null}
          </View>
        ) : null}
      </ScrollView>
    </SafeAreaView>
  );
}

function TipRow({ text }: { text: string }) {
  return (
    <View style={styles.tipRow}>
      <Text style={styles.tipCheck}>✓</Text>
      <Text style={styles.tipText}>{text}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  safe: {
    flex: 1,
    backgroundColor: NAVY,
  },
  header: {
    backgroundColor: NAVY,
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: 8,
    paddingVertical: 6,
  },
  backButton: { alignItems: 'center', justifyContent: 'center', width: 48, height: undefined, minHeight: 48, minWidth: 48 },
  headerTitle: { ...typography.button, color: WHITE, textAlign: 'center', flex: 1 },
  headerSpacer: { width: 0 },
  scroll: {
    flex: 1,
    backgroundColor: PAGE,
  },
  scrollContent: { flexGrow: 1, backgroundColor: PAGE, paddingHorizontal: 16, paddingTop: 14, paddingBottom: 24, gap: 12, width: '100%', maxWidth: 640, alignSelf: 'center' },
  card: {
    backgroundColor: WHITE,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: '#E4EAF2',
    paddingHorizontal: 16,
    paddingVertical: 16,
    shadowColor: '#163A63',
    shadowOpacity: 0.08,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 3 },
    elevation: 3,
  },
  cardTitle: { ...typography.button, color: textPrimary },
  cardSub: { ...typography.bodySmall, marginTop: 4, color: textSecondary },
  selectedRow: { marginTop: 12, flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1.5, borderColor: accent, borderRadius: 12, backgroundColor: '#F1F6FF', paddingHorizontal: 12, paddingVertical: 10, minHeight: 58, flexWrap: 'wrap' },
  selectedIconWrap: {
    width: 40,
    height: 40,
    borderRadius: 20,
    backgroundColor: '#E3EEFD',
    alignItems: 'center',
    justifyContent: 'center',
  },
  selectedLabel: { ...typography.label, flex: 1, color: accent, flexShrink: 1 },
  changeBtn: { paddingHorizontal: 12, paddingVertical: 8, minHeight: 48, minWidth: 48 },
  changeBtnText: { ...typography.label, color: accent, flexShrink: 1, textAlign: 'center' },
  typeList: {
    marginTop: 10,
    gap: 8,
  },
  typeOption: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1, borderColor: '#DCE5EF', borderRadius: 12, backgroundColor: WHITE, paddingHorizontal: 12, paddingVertical: 10, minHeight: 48, minWidth: 48 },
  typeOptionActive: {
    borderColor: accent,
    borderWidth: 1.5,
    backgroundColor: '#F1F6FF',
  },
  typeLabel: { ...typography.label, flex: 1, color: textSecondary, flexShrink: 1, textAlign: 'center' },
  typeLabelActive: {
    color: accent,
    fontWeight: '800',
  },
  frame: {
    marginTop: 12,
    borderRadius: 14,
    backgroundColor: FRAME_BG,
    borderWidth: 1.5,
    borderColor: '#3E6DA8',
    borderStyle: 'dashed',
    aspectRatio: 1.586,
    maxHeight: 240,
    width: '100%',
    overflow: 'hidden',
    alignItems: 'center',
    justifyContent: 'center',
  },
  frameImage: {
    width: '100%',
    height: '100%',
  },
  frameEmpty: {
    alignItems: 'center',
    paddingHorizontal: 24,
    gap: 4,
  },
  frameEmptyText: { ...typography.label, marginTop: 8, color: WHITE },
  frameEmptySub: { ...typography.bodySmall, color: 'rgba(255,255,255,0.7)' },
  actionRow: { marginTop: 12, flexDirection: 'row', gap: 10, flexWrap: 'wrap' },
  actionBtn: { flex: undefined, flexBasis: 120, flexGrow: 1, flexShrink: 1, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  outlineBtn: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, borderRadius: 12, borderWidth: 1, borderColor: `${accent}66`, backgroundColor: WHITE, paddingHorizontal: 12, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  outlineBtnText: { ...typography.label, color: accent, flexShrink: 1, textAlign: 'center' },
  navyBtn: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, borderRadius: 12, backgroundColor: NAVY_BUTTON, paddingHorizontal: 12, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  navyBtnText: { ...typography.label, color: WHITE, flexShrink: 1, textAlign: 'center' },
  fullBtn: { marginTop: 10, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  primaryBtn: { marginTop: 12, borderRadius: 14, backgroundColor: NAVY_BUTTON, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 20, shadowColor: NAVY_BUTTON, shadowOpacity: 0.22, shadowRadius: 10, shadowOffset: { width: 0, height: 4 }, elevation: 4, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  primaryBtnDisabled: {
    opacity: 0.55,
  },
  primaryBtnText: { ...typography.button, color: WHITE, flexShrink: 1, textAlign: 'center' },
  btnRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  processingNote: { ...typography.bodySmall, marginTop: 10, color: textSecondary, textAlign: 'center' },
  tipRow: {
    marginTop: 10,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  tipCheck: { ...typography.button, color: success },
  tipText: { ...typography.bodySmall, flex: 1, color: textPrimary },
  confBanner: {
    marginTop: 12,
    flexDirection: 'row',
    gap: 10,
    alignItems: 'flex-start',
    borderWidth: 1,
    borderRadius: 12,
    padding: 12,
  },
  confHigh: { borderColor: 'rgba(31,157,104,0.45)', backgroundColor: 'rgba(31,157,104,0.08)' },
  confMed: { borderColor: 'rgba(217,130,25,0.45)', backgroundColor: 'rgba(217,130,25,0.08)' },
  confLow: { borderColor: 'rgba(216,74,74,0.45)', backgroundColor: 'rgba(216,74,74,0.08)' },
  confTextWrap: { flex: 1 },
  confTitle: { ...typography.label, color: textPrimary, letterSpacing: 0.2 },
  confText: { ...typography.bodySmall, color: textSecondary, marginTop: 2 },
  kv: {
    marginTop: 10,
    borderTopWidth: 1,
    borderTopColor: '#E4EAF2',
    paddingTop: 10,
  },
  k: { ...typography.label, color: muted },
  v: { ...typography.bodySmall, color: textPrimary, marginTop: 4 },
  nextStepLabel: { ...typography.label, color: muted, marginTop: 10 },
  devRawWrap: {
    marginTop: 12,
    gap: 10,
  },
  rawBox: {
    borderWidth: 1,
    borderColor: '#DCE5EF',
    borderRadius: 12,
    padding: 12,
    backgroundColor: '#F6F9FD',
  },
  rawText: { ...typography.bodySmall, color: textSecondary },
});
