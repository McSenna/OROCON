import { formStyles } from '@/src/theme/forms';
import { typography } from '@/src/theme/typography';
/**
 * OROCONNECT — File a complaint with optional photo.
 *
 * Contract preserved: POST /complaint/create multipart
 * { user_id, category, complaint_text, image? }.
 * Gallery uses the already-installed expo-image-picker; the picked URI flows
 * into the exact same multipart upload as camera captures.
 */

import { Ionicons } from '@expo/vector-icons';
import type { CompositeScreenProps } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { isAxiosError } from 'axios';
import * as ImagePicker from 'expo-image-picker';
import * as ImageManipulator from 'expo-image-manipulator';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    Alert,
    Image,
    Pressable,
    StyleSheet,
    Text,
    View,
} from 'react-native';

import { AppHeader } from '@/src/components/AppHeader';
import { Card } from '@/src/components/Card';
import { FormField } from '@/src/components/FormField';
import { FormNotice } from '@/src/components/forms/FormNotice';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import { StepIndicator } from '@/src/components/StepIndicator';
import { ServiceScreenShell } from '@/src/components/services/ServiceScreenShell';
import { useAuth } from '@/src/context/AuthContext';
import { useVerificationAccess } from '@/src/hooks/useVerificationAccess';
import type { AuthenticatedStackParamList, ComplaintsStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { border, primary, success, textPrimary, textSecondary } from '@/src/theme/colors';
import type { CreateComplaintApiResponse } from '@/src/types/complaint';
import type { ApiResponse } from '@/src/types/user';
import { showAxiosFailure } from '@/src/utils/axiosAlert';
import { prepareComplaintPhoto, ownedComplaints } from '@/src/utils/complaintWorkflow';
import { createAppointmentRequestScope as createRequestScope } from '@/src/utils/appointmentWorkflow';
import { documentRetry } from '@/src/utils/documentWorkflow';

type Props = CompositeScreenProps<
  NativeStackScreenProps<ComplaintsStackParamList, 'Complaint'>,
  NativeStackScreenProps<AuthenticatedStackParamList>
>;

// Exact backend-expected category values — do not rename.
const CATEGORY_OPTIONS = ['Infrastructure', 'Public Safety', 'Sanitation', 'Noise', 'Others'];

export function ComplaintScreen({ navigation, route }: Props) {
  const { user, signOut } = useAuth();
  const { canFileComplaints, gateMessage } = useVerificationAccess();
  const [category, setCategory] = useState(CATEGORY_OPTIONS[0]);
  const [complaintText, setComplaintText] = useState('');
  const [subject,setSubject]=useState('');
  const [photo, setPhoto] = useState<Awaited<ReturnType<typeof prepareComplaintPhoto>> | null>(null);
  const imageUri = photo?.uri ?? null;
  const [preparing, setPreparing] = useState(false);
  const [progress, setProgress] = useState<number | null>(null);
  const [draftAccount, setDraftAccount] = useState(user?.id);
  const [photoScope] = useState(() => createRequestScope(user?.id));
  const [submitScope] = useState(() => createRequestScope(user?.id));
  const retry = useRef<ReturnType<typeof documentRetry> | null>(null);
  const [loading, setLoading] = useState(false);
  const [reviewing, setReviewing] = useState(false);
  const [submitted, setSubmitted] = useState<CreateComplaintApiResponse['data']['complaint'] | null>(null);
  const submittingRef = useRef(false);
  const pickerOpen = useRef(false);

  useEffect(() => {
    photoScope.select(user?.id); submitScope.select(user?.id); setDraftAccount(user?.id);
    setPhoto(null); setComplaintText('');setSubject(''); setSubmitted(null); setReviewing(false); setLoading(false); setPreparing(false); setProgress(null);
    submittingRef.current = false; retry.current = null;
    return () => { photoScope.cancel(); submitScope.cancel(); };
  }, [user?.id, photoScope, submitScope]);
  const prepare = useCallback(async (uri: string, token: ReturnType<typeof photoScope.begin>) => {
    if (!photoScope.isCurrent(token, user?.id)) return;
    setPreparing(true);
    try {
      const next = await prepareComplaintPhoto(uri, async (localUri) => {
        const dimensions = await new Promise<{ width: number; height: number }>((resolve, reject) => Image.getSize(localUri, (width, height) => resolve({ width, height }), reject));
        const edge = Math.max(dimensions.width, dimensions.height);
        const actions = edge > 1600 ? [{ resize: { width: Math.max(1, Math.round(dimensions.width * 1600 / edge)), height: Math.max(1, Math.round(dimensions.height * 1600 / edge)) } }] : [];
        return ImageManipulator.manipulateAsync(localUri, actions, { compress: 0.85, format: ImageManipulator.SaveFormat.JPEG, base64: true });
      });
      if (photoScope.isCurrent(token, user?.id)) setPhoto(next);
    } catch (error) { if (photoScope.isCurrent(token, user?.id)) Alert.alert('Photo not attached', error instanceof Error ? error.message : 'Choose another photo.'); }
    finally { if (photoScope.isCurrent(token, user?.id)) setPreparing(false); }
  }, [photoScope, user?.id]);
  useEffect(() => {
    const captured = route.params?.capturedImageUri;
    if (!captured) return;
    const owner = route.params?.capturedImageOwnerId;
    navigation.setParams({ capturedImageUri: undefined, capturedImageOwnerId: undefined });
    if (owner === user?.id && !loading) void prepare(captured, photoScope.begin());
  }, [navigation, route.params?.capturedImageUri, route.params?.capturedImageOwnerId, user?.id, prepare, photoScope, loading]);
  const pickFromGallery = async () => {
    if (loading || preparing || pickerOpen.current) return;
    pickerOpen.current = true;
    const token = photoScope.begin();
    try {
      // SDK 54's system photo picker grants access to the selected image only.
      const result = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 1, allowsEditing: false });
      if (!result.canceled && result.assets?.[0]?.uri) await prepare(result.assets[0].uri, token);
    } catch (error) { if (photoScope.isCurrent(token, user?.id)) Alert.alert('Gallery', error instanceof Error ? error.message : 'Could not open gallery.'); }
    finally { pickerOpen.current = false; }
  };

  const submit = async () => {
    if (submittingRef.current || loading || preparing) return;
    if (!canFileComplaints) { Alert.alert('Access restricted', gateMessage ?? 'Refresh your account status.'); return; }
    if (!user) {
      void signOut();
      return;
    }

    const text = complaintText.trim();
    if (!category.trim() || !text) {
      return;
    }

    const form = new FormData();
    form.append('user_id', String(user.id));
    form.append('category', category.trim());
    form.append('complaint_text', text);
    if(subject.trim())form.append('subject',subject.trim());
    if (photo) form.append('image', { uri: photo.uri, name: photo.name, type: photo.type } as unknown as Blob);
    retry.current = documentRetry(retry.current, { user_id: user.id, category, subject:subject.trim(),complaint_text: text, photo: photo ? { uri: photo.uri, bytes: photo.bytes } : null });
    form.append('request_key', retry.current.key);

    submittingRef.current = true;
    const token = submitScope.begin();
    setProgress(null);
    setLoading(true);
    try {
      const res = await api.post<CreateComplaintApiResponse>('/complaint/create', form, {
        headers: { 'Content-Type': 'multipart/form-data' },
        onUploadProgress: (event) => { if (submitScope.isCurrent(token, user.id) && event.total) setProgress(Math.min(100, Math.round(event.loaded * 100 / event.total))); },
      });
      const data = res.data;
      if (!submitScope.isCurrent(token, user.id)) return;
      if (!data.success) {
        Alert.alert('Submit failed', data.message || 'Could not submit complaint.');
        return;
      }

      const complaint = data.data?.complaint;
      if (!complaint || !ownedComplaints([complaint], user.id)) throw new Error('Could not confirm this complaint. Refresh My Complaints.');
      if(complaint.status!=='received'&&data.data?.replayed!==true)throw new Error('Automatic receipt was not confirmed. Refresh My Complaints before retrying.');
      retry.current = null; setSubmitted(complaint);
      setReviewing(false);
      setComplaintText('');
      setSubject('');
      setPhoto(null);
    } catch (err) {
      if (!submitScope.isCurrent(token, user.id)) return;
      if (isAxiosError(err) && err.response?.status === 401) return;
      if (isAxiosError(err)) {
        const body = err.response?.data as CreateComplaintApiResponse | ApiResponse | undefined;
        if (body && typeof body.message === 'string' && err.response) {
          Alert.alert('Submit failed', body.message);
        } else {
          showAxiosFailure(err, 'Submit failed');
        }
      } else {
        showAxiosFailure(err, 'Submit failed');
      }
    } finally {
      if (submitScope.isCurrent(token, user.id)) { submittingRef.current = false; setLoading(false); }
    }
  };

  const canContinue = canFileComplaints && category.trim().length > 0 && complaintText.trim().length > 0;

  if (draftAccount !== user?.id) return <ServiceScreenShell hideTabBar><Text>Loading complaint form...</Text></ServiceScreenShell>;

  return (
    <ServiceScreenShell hideTabBar>
      <AppHeader title="File a Complaint" subtitle="Report a community concern." onBack={() => navigation.goBack()} />
      <Text style={styles.dropSub}>Your verified resident profile is used automatically. Valid complaints are received without routine approval; receipt does not confirm allegations. This is not emergency dispatch. For urgent danger, contact official emergency services directly using verified contacts.</Text>
      {!canFileComplaints ? <Text accessibilityRole="alert">{gateMessage}</Text> : null}
      {preparing || loading ? <Text accessibilityLiveRegion="polite" style={styles.fieldLabel}>{preparing ? 'Preparing JPEG photo...' : progress === 100 ? 'Validating and saving complaint...' : progress === null ? 'Uploading complaint...' : `Uploading: ${progress}%`}</Text> : null}
      {submitted && Number(submitted.user_id) === user?.id ? (
        <Card style={styles.successCard}>
          <View style={styles.successIcon}><Text style={styles.successIconText}>✓</Text></View>
          <Text style={styles.successTitle}>Complaint Received</Text>
          <Text style={styles.successText}>Your complaint is recorded for barangay handling. Receipt does not validate allegations or mean it is resolved.</Text>
          {submitted.id ? <Text style={styles.reference}>Reference {submitted.reference??`C-${String(submitted.id).padStart(8,'0')}`} · {submitted.status.replace(/_/g,' ')}</Text> : null}
          <PrimaryButton label="View My Complaints" onPress={() => navigation.navigate('MyComplaints')} style={styles.successButton} />
        </Card>
      ) : (
        <>
          <StepIndicator
            current={reviewing ? 2 : 1}
            total={3}
            labels={['Details', 'Review', 'Complete']}
          />
          {!reviewing ? (
            <>
              <Text style={styles.sectionTitle}>Complaint Details</Text>
              <Text style={styles.fieldLabel}>Category</Text>
              <View style={styles.chipRow}>
                {CATEGORY_OPTIONS.map((item) => {
                  const active = category === item;
                  return (
                    <Pressable
                      key={item}
                      accessibilityRole="button"
                      accessibilityLabel={item}
                      accessibilityState={{ selected: active, disabled: loading || preparing }}
                      onPress={() => setCategory(item)}
                      disabled={loading || preparing}
                      style={({ pressed }) => [
                        styles.chip,
                        active && styles.chipActive,
                        pressed && !loading && { opacity: 0.9 },
                      ]}>
                      <Text style={[styles.chipText, active && styles.chipTextActive]}>
                        {item}
                      </Text>
                    </Pressable>
                  );
                })}
              </View>

              <FormField label="Subject (optional)" value={subject} maxLength={180} onChangeText={setSubject} editable={!loading}/>
              <FormField label="Describe the issue" hint="Explain what happened and where help is needed. A photo is optional." multiline style={styles.detailsInput} placeholder="Describe what happened and include details that may help barangay staff." value={complaintText} maxLength={10000} onChangeText={setComplaintText} editable={!loading} />

              <Text style={styles.fieldLabel}>Photo (Optional)</Text>
              {imageUri ? (
                <View style={styles.previewWrap}>
                  <Image accessibilityLabel="Selected complaint photo" source={{ uri: imageUri }} style={styles.preview} resizeMode="contain" />
                  <Pressable
                    accessibilityRole="button"
                    accessibilityLabel="Remove photo"
                    onPress={() => setPhoto(null)}
                    disabled={loading || preparing}
                    style={({ pressed }) => [styles.removeButton, pressed && !loading && { opacity: 0.9 }]}>
                    <Text style={styles.removeButtonText}>Remove photo</Text>
                  </Pressable>
                </View>
              ) : (
                <View style={styles.dropZone}>
                  <View style={styles.dropIcon}>
                    <Ionicons name="camera-outline" size={28} color={primary} />
                  </View>
                  <Text style={styles.dropTitle}>Add a supporting photo</Text>
                  <Text style={styles.dropSub}>Photos are prepared as JPEG. Maximum upload size: 5 MiB.</Text>
                </View>
              )}
              <View style={styles.photoRow}>
                <Pressable
                  accessibilityRole="button"
                  accessibilityLabel={imageUri ? 'Retake photo with camera' : 'Take photo with camera'}
                  onPress={() => navigation.navigate('Camera', { returnTo: 'Complaint', complaintUserId: user?.id })}
                  disabled={loading || preparing}
                  style={({ pressed }) => [styles.photoBtnPrimary, pressed && !loading && { opacity: 0.9 }]}>
                  <Ionicons name="camera-outline" size={18} color="#FFFFFF" />
                  <Text style={styles.photoBtnPrimaryText}>{imageUri ? 'Retake' : 'Camera'}</Text>
                </Pressable>
                <Pressable
                  accessibilityRole="button"
                  accessibilityLabel={imageUri ? 'Replace photo from gallery' : 'Choose photo from gallery'}
                  onPress={() => void pickFromGallery()}
                  disabled={loading || preparing}
                  style={({ pressed }) => [styles.photoBtnOutline, pressed && !loading && { opacity: 0.9 }]}>
                  <Ionicons name="image-outline" size={18} color={primary} />
                  <Text style={styles.photoBtnOutlineText}>{imageUri ? 'Replace' : 'Gallery'}</Text>
                </Pressable>
              </View>
            </>
          ) : (
            <>
              <Text style={styles.reviewHeading}>Review Complaint</Text>
              <Text style={styles.reviewSub}>Please check the details before submitting.</Text>
              <Card style={styles.reviewCard}>
                <Text style={styles.reviewLabel}>Category</Text>
                <Text style={styles.reviewValue}>{category}</Text>
                {subject.trim()?<><Text style={styles.reviewLabel}>Subject</Text><Text style={styles.reviewValue}>{subject.trim()}</Text></>:null}
                <View style={styles.summaryDivider} />
                <Text style={styles.reviewLabel}>Description</Text>
                <Text style={styles.reviewValue}>{complaintText.trim()}</Text>
                <View style={styles.summaryDivider} />
                <Text style={styles.reviewLabel}>Photo</Text>
                {imageUri ? (
                  <Image accessibilityLabel="Complaint photo to submit" source={{ uri: imageUri }} style={styles.reviewPreview} resizeMode="contain" />
                ) : (
                  <Text style={styles.reviewValue}>No photo attached</Text>
                )}
              </Card>
            </>
          )}

          {!reviewing && !canContinue ? <FormNotice message="Choose a category and describe the issue before continuing. A photo is optional." /> : null}
          <PrimaryButton
            label={reviewing ? 'Submit Complaint' : 'Continue'}
            onPress={() => { if (reviewing) void submit(); else if (canContinue) setReviewing(true) }}
            disabled={loading || preparing || !canContinue}
            loading={loading}
            style={styles.primaryButton}
          />
          {reviewing ? (
            <Pressable
              accessibilityRole="button"
              onPress={() => setReviewing(false)}
              disabled={loading || preparing}
              style={({ pressed }) => [styles.editButton, pressed && { opacity: 0.9 }]}>
              <Text style={styles.editText}>Edit</Text>
            </Pressable>
          ) : null}
        </>
      )}
    </ServiceScreenShell>
  );
}

const styles = StyleSheet.create({
  sectionTitle: { ...formStyles.heading, color: textPrimary, marginTop: 6, marginBottom: 4 },
  fieldLabel: { ...formStyles.label, color: textSecondary, marginBottom: 8, marginTop: 8 },
  chipRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
  },
  chip: { justifyContent: 'center', paddingVertical: 10, paddingHorizontal: 16, borderRadius: 12, borderWidth: 1, borderColor: border, backgroundColor: '#FFFFFF', maxWidth: '100%', minHeight: 48, minWidth: 48 },
  chipActive: {
    backgroundColor: '#EAF2FF',
    borderColor: primary,
  },
  chipText: { ...typography.label, color: textSecondary },
  chipTextActive: {
    color: primary,
    fontWeight: '800',
  },
  detailsInput: { minHeight: 120, textAlignVertical: 'top' },
  dropZone: {
    borderWidth: 1,
    borderStyle: 'dashed',
    borderColor: border,
    borderRadius: 16,
    backgroundColor: '#FFFFFF',
    paddingVertical: 22,
    paddingHorizontal: 16,
    alignItems: 'center',
  },
  dropIcon: {
    width: 56,
    height: 56,
    borderRadius: 28,
    backgroundColor: '#EAF2FF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  dropTitle: { ...typography.label, color: primary, marginTop: 10 },
  dropSub: { ...typography.bodySmall, color: textSecondary, textAlign: 'center', marginTop: 4 },
  previewWrap: { gap: 10 },
  preview: {
    width: '100%',
    height: 220,
    borderRadius: 14,
    backgroundColor: '#EEF2F6',
    borderWidth: 1,
    borderColor: border,
  },
  removeButton: { borderRadius: 12, borderWidth: 1, borderColor: border, backgroundColor: '#FFFFFF', alignItems: 'center', justifyContent: 'center', minHeight: 48, minWidth: 48, paddingVertical: 12 },
  removeButtonText: { ...typography.label, color: textSecondary, flexShrink: 1, textAlign: 'center' },
  photoRow: { marginTop: 10, flexDirection: 'row', gap: 10, flexWrap: 'wrap' },
  photoBtnPrimary: { borderRadius: 12, backgroundColor: primary, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, flex: undefined, flexGrow: 1, flexShrink: 1, flexBasis: 120, padding: 12, minHeight: 48, minWidth: 48 },
  photoBtnPrimaryText: { ...typography.label, color: '#FFFFFF', flexShrink: 1, textAlign: 'center' },
  photoBtnOutline: { borderRadius: 12, borderWidth: 1, borderColor: primary, backgroundColor: '#FFFFFF', flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, flex: undefined, flexGrow: 1, flexShrink: 1, flexBasis: 120, padding: 12, minHeight: 48, minWidth: 48 },
  photoBtnOutlineText: { ...typography.label, color: primary, flexShrink: 1, textAlign: 'center' },
  primaryButton: { ...formStyles.primarySpacing, marginTop: 20, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  reviewHeading: { ...formStyles.reviewHeading, color: textPrimary, textAlign: 'center' },
  reviewSub: { ...formStyles.reviewIntro, color: textSecondary, textAlign: 'center', marginTop: 4, marginBottom: 14 },
  reviewCard: { gap: 2 },
  reviewLabel: { ...formStyles.reviewLabel, color: textSecondary, marginTop: 10, textTransform: 'none' },
  reviewValue: { ...formStyles.value, color: textPrimary, marginTop: 4 },
  reviewPreview: {
    width: '100%',
    height: 200,
    borderRadius: 12,
    marginTop: 8,
    backgroundColor: '#EEF2F6',
  },
  summaryDivider: { height: 1, backgroundColor: border, marginTop: 10 },
  editButton: { ...formStyles.secondaryButton, marginTop: 10, borderRadius: 12, borderWidth: 1, borderColor: primary, backgroundColor: '#FFFFFF', alignItems: 'center', justifyContent: 'center', minHeight: 48, minWidth: 48, paddingVertical: 12 },
  editText: { ...formStyles.secondaryText, color: primary },
  successCard: { ...formStyles.successCard, alignItems: 'center', marginTop: 18 },
  successIcon: { ...formStyles.successIcon, width: 72, height: 72, borderRadius: 36, backgroundColor: '#DFF3E7', alignItems: 'center', justifyContent: 'center' },
  successIconText: { color: success, fontSize: 36, fontWeight: '800' },
  successTitle: { ...typography.heading, color: textPrimary, marginTop: 16, textAlign: 'center' },
  successText: { ...typography.bodySmall, color: textSecondary, textAlign: 'center', marginTop: 8 },
  reference: { ...typography.label, color: primary, marginTop: 12 },
  successButton: { width: '100%', marginTop: 22, minHeight: 48, minWidth: 48, paddingVertical: 12 },
});
