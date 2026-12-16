import { typography } from '@/src/theme/typography';
/**
 * OROCONNECT — Face Verification (registration + retry flows).
 *
 * TRUTHFUL SCOPE (verified against this implementation):
 * - Registration flow ('registration'): front camera → ONE confirmed face photo
 *   → stored in RegistrationContext → returned to Register Step 3 for later
 *   administrator review as part of POST /register. No biometric matching,
 *   no face detection library, no anti-spoof/liveness detection.
 * - Retry flow: manually tapped guided-capture steps (not auto-detected) plus
 *   a single photo upload to POST /face/verify for manual staff review.
 * - The oval overlay is a POSITIONING GUIDE only. The stored photo is the
 *   normal rectangular capture (quality 0.88), never cropped to the oval.
 */

import { useFocusEffect } from '@react-navigation/native'
import type { NativeStackScreenProps } from '@react-navigation/native-stack'
import { Ionicons } from '@expo/vector-icons'
import { CameraView, useCameraPermissions } from 'expo-camera'
import { StatusBar } from 'expo-status-bar'
import React, { useCallback, useRef, useState } from 'react'
import {
  ActivityIndicator,
  Image,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
  useWindowDimensions,
} from 'react-native'
import { SafeAreaView } from 'react-native-safe-area-context'

import { useAuth } from '@/src/context/AuthContext'
import { useRegistration } from '@/src/context/RegistrationContext'
import { useRefreshVerification } from '@/src/hooks/useRefreshVerification'
import type { RootStackParamList } from '@/src/navigation/types'
import { uploadFaceVerification } from '@/src/services/faceVerify'
import { danger, success, warning, navy, primary, background, gold } from '@/src/theme/colors';

type Props = NativeStackScreenProps<RootStackParamList, 'FaceVerification'>

type Phase = 'session' | 'uploading' | 'result'

const NAVY = navy
const NAVY_BUTTON = primary
const PAGE_BG = background
const GUIDE_GOLD = gold

/**
 * Guided-capture steps for the NON-registration retry flow only.
 * These are MANUALLY confirmed by tapping each button (400ms pause) —
 * nothing is automatically detected. Kept behavior-identical.
 */
const LIVENESS_STEPS = [
  { key: 'blink', instruction: 'Blink your eyes naturally', cta: 'Blink complete' },
  { key: 'left', instruction: 'Slowly turn your head to the left', cta: 'Left turn complete' },
  { key: 'right', instruction: 'Slowly turn your head to the right', cta: 'Right turn complete' },
  { key: 'smile', instruction: 'Give a clear, natural smile', cta: 'Smile complete' },
] as const

export default function FaceVerificationScreen({ navigation, route }: Props) {
  const flow = route.params?.flow ?? 'retry'
  const isRegistration = flow === 'registration'

  const { user } = useAuth()
  const userId = user?.id
  const refreshVerification = useRefreshVerification(userId)
  const { setSelfieUri, setLivenessPassed, resetRegistration } = useRegistration()

  const camRef = useRef<CameraView>(null)
  const [permission, requestPermission] = useCameraPermissions()
  const [phase, setPhase] = useState<Phase>('session')
  const [livenessIndex, setLivenessIndex] = useState(0)
  const [livenessDone, setLivenessDone] = useState(false)
  const [registrationPreviewUri, setRegistrationPreviewUri] = useState<string | null>(null)
  const [stepBusy, setStepBusy] = useState(false)
  const [cameraReady, setCameraReady] = useState(false)
  const [capturing, setCapturing] = useState(false)
  const [result, setResult] = useState<{ ok: boolean; message: string; status?: string } | null>(null)

  const uploadStarted = useRef(false)

  // Responsive vertical-oval guide (positioning aid only — never crops the photo).
  const { width } = useWindowDimensions()
  const ovalW = Math.min(Math.max(width * 0.64, 200), 270)
  const ovalH = ovalW * 1.32

  useFocusEffect(
    useCallback(() => {
      uploadStarted.current = false
      if (!isRegistration) {
        setPhase('session')
        setLivenessIndex(0)
        setLivenessDone(false)
        setResult(null)
      } else {
        // Clear only the unconfirmed preview; the accepted context selfie survives retake cancel.
        setRegistrationPreviewUri(null)
      }
    }, [isRegistration])
  )

  const submitVerification = useCallback(
    async (uri: string) => {
      if (uploadStarted.current) return
      uploadStarted.current = true
      setPhase('uploading')

      const res = await uploadFaceVerification(uri, {
        userId: userId ?? undefined,
        livenessPassed: true,
      })

      if (res.ok && userId) {
        await refreshVerification()
      }

      setResult({
        ok: res.ok,
        message: res.message,
        status: res.data?.verification_status,
      })
      setPhase('result')
    },
    [refreshVerification, userId]
  )

  async function confirmLivenessStep() {
    if (stepBusy || !cameraReady) return
    setStepBusy(true)
    await new Promise((r) => setTimeout(r, 400))
    const next = livenessIndex + 1
    if (next >= LIVENESS_STEPS.length) {
      setLivenessDone(true)
      setLivenessPassed(true)
    } else {
      setLivenessIndex(next)
    }
    setStepBusy(false)
  }

  async function captureAndContinue() {
    if (capturing || !cameraReady) return
    setCapturing(true)
    try {
      const photo = await camRef.current?.takePictureAsync({ quality: 0.88 })
      if (!photo?.uri) {
        uploadStarted.current = false
        setResult({
          ok: false,
          message: 'Could not capture a photo. Please try again.',
        })
        setPhase('result')
        return
      }
      if (isRegistration) {
        setRegistrationPreviewUri(photo.uri)
        return
      }

      setSelfieUri(photo.uri)

      await submitVerification(photo.uri)
    } catch {
      uploadStarted.current = false
      setResult({
        ok: false,
        message: 'Camera capture failed. Check permissions and try again.',
      })
      setPhase('result')
    } finally {
      setCapturing(false)
    }
  }

  function confirmRegistrationSelfie() {
    if (!registrationPreviewUri) return
    setSelfieUri(registrationPreviewUri)
    navigation.navigate('Register')
  }

  function retryFull() {
    resetRegistration()
    setPhase('session')
    setLivenessIndex(0)
    setLivenessDone(false)
    setRegistrationPreviewUri(null)
    setResult(null)
    uploadStarted.current = false
  }

  const tier = (() => {
    if (!result) return 'failed' as const
    const st = String(result.status ?? '').toLowerCase()
    if (!result.ok || st === 'failed' || st === 'manually_rejected') return 'failed' as const
    if (st === 'verified' || st === 'manually_approved') return 'high' as const
    if (st === 'pending' || st === 'under_review') return 'medium' as const
    return 'medium' as const
  })()

  const resultTitle =
    tier === 'high'
      ? 'Staff-approved submission'
      : tier === 'medium'
        ? 'Submitted for staff review'
        : 'Verification failed. Please retry.'

  const resultBody =
    result?.message ||
    (tier === 'medium'
      ? 'Your selfie was accepted for review. Barangay staff will confirm your identity.'
      : 'Please retry with clearer lighting and framing.')

  if (!permission) {
    return (
      <SafeAreaView style={styles.safeNavy} edges={['top', 'bottom', 'left', 'right']}>
        <StatusBar style="light" />
        <ScrollView contentContainerStyle={styles.loadingWrap}>
          <ActivityIndicator size="large" color={GUIDE_GOLD} />
          <Text style={styles.loadingText}>Checking camera permission…</Text>
        </ScrollView>
      </SafeAreaView>
    )
  }

  if (!permission.granted) {
    const blocked = permission.status === 'denied' && !permission.canAskAgain
    return (
      <SafeAreaView style={styles.safeNavy} edges={['top', 'bottom', 'left', 'right']}>
        <StatusBar style="light" />
        <ScrollView contentContainerStyle={styles.permissionWrap}>
          <View style={styles.permissionIcon}>
            <Ionicons name="camera-outline" size={34} color={GUIDE_GOLD} />
          </View>
          <Text style={styles.permissionTitle}>Camera Access</Text>
          <Text style={styles.permissionBody}>
            OroConnect needs camera access to take your face photo for registration review.
          </Text>
          <Text style={styles.permissionBodyDim}>
            Your photo will be included with your registration for barangay staff review.
          </Text>
          {blocked ? (
            <Text style={styles.permissionBodyDim}>
              Camera access is blocked. Please enable Camera permission for OroConnect in your
              Android Settings, then return here.
            </Text>
          ) : null}
          {!blocked ? (
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Allow camera access"
              onPress={() => void requestPermission()}
              style={({ pressed }) => [styles.permissionPrimary, pressed && { opacity: 0.88 }]}>
              <Text style={styles.permissionPrimaryText}>Allow Camera Access</Text>
            </Pressable>
          ) : null}
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Not now"
            onPress={() => navigation.goBack()}
            hitSlop={10}
            style={styles.permissionLink}>
            <Text style={styles.permissionLinkText}>Not Now</Text>
          </Pressable>
        </ScrollView>
      </SafeAreaView>
    )
  }

  if (phase === 'uploading') {
    return (
      <SafeAreaView style={styles.safeNavy} edges={['top', 'bottom', 'left', 'right']}>
        <StatusBar style="light" />
        <ScrollView contentContainerStyle={styles.centerPanel}>
          <ActivityIndicator size="large" color={GUIDE_GOLD} />
          <Text style={styles.title}>Submitting photo…</Text>
          <Text style={styles.body}>Sending your selfie securely to OroConnect for manual review.</Text>
        </ScrollView>
      </SafeAreaView>
    )
  }

  if (phase === 'result' && result) {
    return (
      <SafeAreaView style={styles.safeNavy} edges={['top', 'bottom', 'left', 'right']}>
        <StatusBar style="light" />
        <ScrollView contentContainerStyle={styles.centerPanel}>
          <Text
            style={[
              styles.resultTitle,
              tier === 'high' && { color: success },
              tier === 'medium' && { color: warning },
              tier === 'failed' && { color: danger },
            ]}
          >
            {resultTitle}
          </Text>
          <Text style={styles.body}>{resultBody}</Text>
          {tier === 'medium' ? (
            <Text style={styles.noticeText}>
              Your submission is queued for manual review. The capture steps are not biometric proof.
            </Text>
          ) : null}
          {tier === 'failed' ? (
            <Pressable accessibilityRole="button" style={styles.goldBtn} onPress={retryFull}>
              <Text style={styles.goldBtnText}>Retry verification</Text>
            </Pressable>
          ) : (
            <Pressable accessibilityRole="button"
              style={styles.goldBtn}
              onPress={() => {
                void refreshVerification()
                if (user) {
                  navigation.navigate('MainTabs', { screen: 'ProfileTab', params: { screen: 'VerificationCenter' } })
                } else {
                  navigation.goBack()
                }
              }}
            >
              <Text style={styles.goldBtnText}>
                {tier === 'high' ? 'Back to Verification Center' : 'View verification status'}
              </Text>
            </Pressable>
          )}
          <Pressable accessibilityRole="button"
            style={styles.linkBtn}
            onPress={() => {
              void refreshVerification()
              if (user) {
                navigation.navigate('MainTabs', { screen: 'DashboardTab' })
              } else {
                navigation.goBack()
              }
            }}
          >
            <Text style={styles.linkText}>Back to dashboard</Text>
          </Pressable>
        </ScrollView>
      </SafeAreaView>
    )
  }

  if (isRegistration && registrationPreviewUri) {
    return (
      <SafeAreaView style={styles.safeLight} edges={['top', 'bottom', 'left', 'right']}>
        <StatusBar style="dark" />
        <ScrollView
          contentContainerStyle={styles.reviewContent}
          showsVerticalScrollIndicator={false}
          bounces={false}>
          <Text style={styles.reviewTitle}>Review your face photo</Text>
          <Text style={styles.reviewSub}>Make sure your face is clearly visible before continuing.</Text>

          <View style={styles.reviewImageWrap}>
            <Image accessibilityLabel="Face photo for administrator review" source={{ uri: registrationPreviewUri }} style={styles.reviewImage} resizeMode="cover" />
          </View>

          <Text style={styles.reviewCheckTitle}>Before continuing, make sure:</Text>
          <View style={styles.reviewCheckList}>
            <View style={styles.reviewCheckRow}>
              <Ionicons name="checkmark" size={15} color={success} />
              <Text style={styles.reviewCheckText}>Your face is clearly visible</Text>
            </View>
            <View style={styles.reviewCheckRow}>
              <Ionicons name="checkmark" size={15} color={success} />
              <Text style={styles.reviewCheckText}>You are looking toward the camera</Text>
            </View>
            <View style={styles.reviewCheckRow}>
              <Ionicons name="checkmark" size={15} color={success} />
              <Text style={styles.reviewCheckText}>Lighting is clear</Text>
            </View>
            <View style={styles.reviewCheckRow}>
              <Ionicons name="checkmark" size={15} color={success} />
              <Text style={styles.reviewCheckText}>The photo is not heavily blurred</Text>
            </View>
          </View>

          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Use this photo"
            onPress={confirmRegistrationSelfie}
            style={({ pressed }) => [styles.reviewPrimary, pressed && { opacity: 0.9 }]}>
            <Text style={styles.reviewPrimaryText}>Use This Photo</Text>
            <Ionicons name="arrow-forward" size={18} color="#FFFFFF" />
          </Pressable>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Retake photo"
            onPress={() => setRegistrationPreviewUri(null)}
            style={({ pressed }) => [styles.reviewSecondary, pressed && { opacity: 0.85 }]}>
            <Ionicons name="refresh-outline" size={17} color={NAVY_BUTTON} />
            <Text style={styles.reviewSecondaryText}>Retake</Text>
          </Pressable>
        </ScrollView>
      </SafeAreaView>
    )
  }

  const step = LIVENESS_STEPS[Math.min(livenessIndex, LIVENESS_STEPS.length - 1)]
  const captureLabel = !cameraReady ? 'Preparing camera…' : capturing ? 'Capturing…' : 'Take Photo'

  return (
    <View style={styles.cameraRoot}>
      <StatusBar style="light" />
      <CameraView
        ref={camRef}
        style={StyleSheet.absoluteFill}
        facing="front"
        onCameraReady={() => setCameraReady(true)}
      />
      {/* Preview-only guidance mask: darkens outside the oval, keeps inside clear. */}
      <View style={styles.mask} pointerEvents="none">
        <View style={styles.maskTop} />
        <View style={[styles.maskMiddle, { height: ovalH }]}>
          <View style={styles.maskSide} />
          <View style={[styles.oval, { width: ovalW, height: ovalH }]} />
          <View style={styles.maskSide} />
        </View>
        <View style={styles.maskBottom} />
      </View>

      <SafeAreaView style={styles.overlay} edges={['top', 'bottom', 'left', 'right']}>
        <ScrollView style={styles.cameraControls} contentContainerStyle={styles.cameraControlsContent} keyboardShouldPersistTaps="handled">
        <View style={styles.topBar}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Back to registration"
            onPress={() => navigation.goBack()}
            hitSlop={12}
            style={styles.backBtn}>
            <Ionicons name="chevron-back" size={22} color="#FFFFFF" />
            <Text style={styles.backText}>Face Verification</Text>
          </Pressable>
        </View>

        <View style={styles.guideBlock}>
          <Text style={styles.guidePrimary}>Center your face inside the guide</Text>
          <Text style={styles.guideSecondary}>Look directly at the camera</Text>
          <Text style={styles.guideSecondary}>Use good lighting</Text>
        </View>

        <View style={{ flex: 1 }} />

        {isRegistration ? (
          <View style={styles.captureBlock}>
            <Pressable accessibilityState={{ disabled: !cameraReady || capturing }}
              accessibilityRole="button"
              accessibilityLabel="Take photo"
              disabled={!cameraReady || capturing}
              onPress={() => void captureAndContinue()}
              style={({ pressed }) => [
                styles.shutterOuter,
                (!cameraReady || capturing) && { opacity: 0.55 },
                pressed && cameraReady && !capturing && { opacity: 0.85 },
              ]}>
              <View style={styles.shutterInner}>
                {capturing ? (
                  <ActivityIndicator size="small" color="#FFFFFF" />
                ) : (
                  <Ionicons name="camera" size={30} color="#FFFFFF" />
                )}
              </View>
            </Pressable>
            <Text style={styles.shutterLabel}>{captureLabel}</Text>
          </View>
        ) : !livenessDone ? (
          <View style={styles.instructionCard}>
            <Text style={styles.stepLabel}>
              Guided capture {livenessIndex + 1} / {LIVENESS_STEPS.length}
            </Text>
            <Text style={styles.instructionTitle}>{step.instruction}</Text>
            <Pressable accessibilityRole="button" accessibilityState={{ disabled: stepBusy || !cameraReady }}
              disabled={stepBusy || !cameraReady}
              style={[styles.goldBtn, (stepBusy || !cameraReady) && { opacity: 0.7 }]}
              onPress={() => void confirmLivenessStep()}
            >
              <Text style={styles.goldBtnText}>
                {!cameraReady ? 'Preparing camera…' : stepBusy ? 'Processing…' : step.cta}
              </Text>
            </Pressable>
          </View>
        ) : (
          <View style={styles.instructionCard}>
            <Text style={styles.instructionTitle}>Center your face and capture one reference photo for administrator review</Text>
            <Pressable accessibilityRole="button" accessibilityState={{ disabled: !cameraReady || capturing }}
              disabled={!cameraReady || capturing}
              style={[styles.goldBtn, (!cameraReady || capturing) && { opacity: 0.7 }]}
              onPress={() => void captureAndContinue()}
            >
              <Text style={styles.goldBtnText}>
                {!cameraReady ? 'Preparing camera…' : capturing ? 'Capturing…' : 'Capture & submit'}
              </Text>
            </Pressable>
            <Text style={styles.noticeText}>
              Capture steps support manual review and are not a biometric security check.
            </Text>
          </View>
        )}
      </ScrollView>
      </SafeAreaView>
    </View>
  )
}

const styles = StyleSheet.create({
  cameraControls: { flex: 1 },
  cameraControlsContent: { flexGrow: 1, paddingBottom: 16 },
  safeNavy: { flex: 1, backgroundColor: NAVY },
  safeLight: { flex: 1, backgroundColor: PAGE_BG },
  loadingWrap: { flexGrow: 1, alignItems: 'center', justifyContent: 'center', gap: 12, padding: 24 },
  loadingText: { ...typography.bodySmall, color: '#8A9BB5' },
  // ---- Permission ----
  permissionWrap: {
    flexGrow: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 28,
    gap: 8,
  },
  permissionIcon: {
    width: 76,
    height: 76,
    borderRadius: 38,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: 'rgba(229,166,20,0.14)',
    borderWidth: 1,
    borderColor: 'rgba(229,166,20,0.45)',
    marginBottom: 8,
  },
  permissionTitle: { ...typography.heading, color: '#FFFFFF', textAlign: 'center' },
  permissionBody: { ...typography.bodySmall, color: '#E8EDF5', textAlign: 'center', marginTop: 4 },
  permissionBodyDim: { ...typography.bodySmall, color: '#8A9BB5', textAlign: 'center' },
  permissionPrimary: {
    marginTop: 16,
    width: '100%',
    minHeight: 52,
    borderRadius: 14,
    backgroundColor: '#1464D2',
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 20,
  },
  permissionPrimaryText: { ...typography.button, color: '#FFFFFF' },
  permissionLink: { minHeight: 48, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 20 },
  permissionLinkText: { ...typography.label, color: '#8A9BB5' },
  // ---- Shared navy panels ----
  centerPanel: { flexGrow: 1, padding: 24, justifyContent: 'center', gap: 10 },
  title: { ...typography.heading, color: '#F0EAD6' },
  body: { ...typography.bodySmall, color: '#8A9BB5' },
  resultTitle: { ...typography.heading, textAlign: 'center' },
  noticeText: { ...typography.bodySmall, color: '#8A9BB5' },
  goldBtn: { backgroundColor: '#C8922A', paddingVertical: 14, paddingHorizontal: 16, borderRadius: 14, alignItems: 'center', minHeight: 48, minWidth: 48 },
  goldBtnText: { ...typography.button, color: '#0A1628', flexShrink: 1, textAlign: 'center' },
  linkBtn: { paddingVertical: 10, alignItems: 'center', minHeight: 48, minWidth: 48, justifyContent: 'center' },
  linkText: { ...typography.label, color: '#8A9BB5' },
  // ---- Registration review (light) ----
  reviewContent: {
    flexGrow: 1,
    paddingHorizontal: 20,
    paddingTop: 16,
    paddingBottom: 28,
    maxWidth: 430,
    width: '100%',
    alignSelf: 'center',
  },
  reviewTitle: { ...typography.heading, color: NAVY },
  reviewSub: { ...typography.bodySmall, marginTop: 4, color: '#5B6B82' },
  reviewImageWrap: {
    marginTop: 14,
    alignSelf: 'center',
    width: '100%',
    maxWidth: 300,
    borderRadius: 16,
    overflow: 'hidden',
    borderWidth: 1,
    borderColor: '#DCE5EF',
    backgroundColor: '#000',
  },
  reviewImage: { width: '100%', aspectRatio: 3 / 4, maxHeight: 400 },
  reviewCheckTitle: { ...typography.label, marginTop: 14, color: NAVY },
  reviewCheckList: { marginTop: 8, gap: 6 },
  reviewCheckRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  reviewCheckText: { ...typography.bodySmall, flex: 1, color: '#33415C' },
  reviewPrimary: {
    marginTop: 16,
    minHeight: 54,
    borderRadius: 14,
    backgroundColor: NAVY_BUTTON,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 10,
    paddingHorizontal: 20,
  },
  reviewPrimaryText: { ...typography.button, color: '#FFFFFF', flexShrink: 1, textAlign: 'center' },
  reviewSecondary: {
    marginTop: 10,
    minHeight: 52,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: '#B9C6D8',
    backgroundColor: '#FFFFFF',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    paddingHorizontal: 20,
  },
  reviewSecondaryText: { ...typography.label, color: NAVY_BUTTON, flexShrink: 1, textAlign: 'center' },
  // ---- Camera ----
  cameraRoot: { flex: 1, backgroundColor: '#000' },
  mask: { ...StyleSheet.absoluteFillObject, flexDirection: 'column' },
  maskTop: { flex: 1, backgroundColor: 'rgba(7, 25, 55, 0.62)' },
  maskMiddle: { flexDirection: 'row' },
  maskSide: { flex: 1, backgroundColor: 'rgba(7, 25, 55, 0.62)' },
  maskBottom: { flex: 1.25, backgroundColor: 'rgba(7, 25, 55, 0.62)' },
  oval: {
    borderWidth: 2.5,
    borderColor: GUIDE_GOLD,
    borderRadius: 999,
    backgroundColor: 'transparent',
  },
  overlay: { flex: 1, paddingHorizontal: 18 },
  topBar: { flexDirection: 'row', alignItems: 'center', paddingTop: 4 },
  backBtn: { flexDirection: 'row', alignItems: 'center', paddingRight: 16, minHeight: 48, minWidth: 48 },
  backText: { ...typography.button, color: '#FFFFFF', flexShrink: 1, textAlign: 'center' },
  guideBlock: { marginTop: 10, alignItems: 'center', gap: 2 },
  guidePrimary: { ...typography.button, color: '#FFFFFF', textAlign: 'center', textShadowColor: 'rgba(0,0,0,0.6)', textShadowRadius: 6 },
  guideSecondary: { ...typography.label, color: '#D7DEE9', textAlign: 'center', textShadowColor: 'rgba(0,0,0,0.6)', textShadowRadius: 6 },
  captureBlock: { alignItems: 'center', gap: 8, paddingBottom: 10 },
  shutterOuter: {
    width: 78,
    height: 78,
    borderRadius: 39,
    borderWidth: 3,
    borderColor: '#FFFFFF',
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: 'transparent',
  },
  shutterInner: {
    width: 62,
    height: 62,
    borderRadius: 31,
    backgroundColor: '#1464D2',
    alignItems: 'center',
    justifyContent: 'center',
  },
  shutterLabel: { ...typography.label, color: '#FFFFFF' },
  instructionCard: {
    marginBottom: 12,
    padding: 16,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: 'rgba(200,146,42,0.28)',
    backgroundColor: 'rgba(15,32,64,0.88)',
    gap: 10,
  },
  stepLabel: { ...typography.label, color: '#8A9BB5' },
  instructionTitle: { ...typography.button, color: '#F0EAD6' },
})
