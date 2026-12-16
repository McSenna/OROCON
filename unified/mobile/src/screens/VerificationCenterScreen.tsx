import type { CompositeScreenProps } from '@react-navigation/native'
import { useFocusEffect } from '@react-navigation/native'
import type { NativeStackScreenProps } from '@react-navigation/native-stack'
import { useCallback } from 'react'
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native'

import { Card } from '@/src/components/Card'
import { ErrorState } from '@/src/components/ui/ErrorState'
import { OfflineBanner } from '@/src/components/ui/OfflineBanner'
import { SkeletonCard } from '@/src/components/ui/SkeletonCard'
import type { ResidentVerificationStatus } from '@/src/components/VerificationStatusCard'
import { useAuth } from '@/src/context/AuthContext'
import { useCachedApi } from '@/src/hooks/useCachedApi'
import { useVerificationAccess } from '@/src/hooks/useVerificationAccess'
import { useRefreshVerification } from '@/src/hooks/useRefreshVerification'
import { TAB_BAR_SCROLL_PADDING } from '@/src/navigation/layout'
import type { AuthenticatedStackParamList, ProfileStackParamList } from '@/src/navigation/types'
import api from '@/src/services/api'
import { accent, border, danger, success, textPrimary, textSecondary, warning } from '@/src/theme/colors'
import { globalStyles } from '@/src/theme/styles'
import { ownedProfileBundle } from '@/src/utils/profileWorkflow'
import { verificationPresentation } from '@/src/utils/verificationPresentation'

type Props = CompositeScreenProps<
  NativeStackScreenProps<ProfileStackParamList, 'VerificationCenter'>,
  NativeStackScreenProps<AuthenticatedStackParamList>
>

type Bundle = {
  status: ResidentVerificationStatus
  identityAssurance?: string | null
  notes: string | null
  ocrStatus: string
  ocrConfidence: string | null
  faceStatus: string
  liveness: string
  hasActiveReview: boolean
  timeline: { event_title?: string; event_description?: string; created_at?: string }[]
}

function friendlyStatus(status: string, nameOnlyApproval = false): string {
  if (String(status).toLowerCase() === 'verified' && nameOnlyApproval) {
    return 'Account approved; identity not verified'
  }
  switch (String(status).toLowerCase()) {
    case 'verified':
    case 'manually_approved':
      return 'Verified'
    case 'pending':
    case 'under_review':
      return 'Pending review'
    case 'rejected':
    case 'manually_rejected':
      return 'Rejected'
    case 'failed':
      return 'Attempt failed'
    case 'success':
      return 'Completed'
    case 'not_started':
      return 'Not started'
    case 'passed':
      return 'Passed'
    default:
      return status.replace(/_/g, ' ')
  }
}

function statusColor(status: string): string {
  const s = String(status).toLowerCase()
  if (s === 'verified' || s === 'manually_approved' || s === 'success' || s === 'passed') return success
  if (s === 'pending' || s === 'under_review') return warning
  if (s === 'rejected' || s === 'manually_rejected' || s === 'failed') return danger
  return accent
}

export function VerificationCenterScreen({ navigation }: Props) {
  const { user } = useAuth()
  const { canRequestDocuments, canRequestAppointments, gateMessage } = useVerificationAccess()
  const userId = user?.id
  const refreshVerification = useRefreshVerification(userId)

  const loader = useCallback(async (signal?: AbortSignal): Promise<Bundle> => {
    if (!userId) {
      return {
        status: 'unverified',
        notes: null,
        ocrStatus: 'not_started',
        ocrConfidence: null,
        faceStatus: 'not_started',
        liveness: 'not_started',
        hasActiveReview: false,
        timeline: [],
      }
    }
    await refreshVerification()
    const res = await api.get(`/resident/profile/${userId}`, { signal })
    const data = res.data?.success === true ? ownedProfileBundle(res.data.data, userId) : null
    if (!data) throw new Error('Could not load this account\u2019s verification profile.')
    const faceSt = String(data?.latest_face?.verification_status ?? 'not_started')
    const userSt = String(
      data?.user?.verification_status ?? user?.verification_status ?? 'unverified'
    ) as ResidentVerificationStatus
    const ocrSt = String(data?.latest_ocr?.status ?? 'not_started')
    const livenessPassed = Boolean(data?.latest_face?.liveness_passed)

    return {
      status: userSt,
      identityAssurance: data.identity_assurance,
      notes: (data?.user?.verification_notes as string | null) ?? user?.verification_notes ?? null,
      ocrStatus: ocrSt,
      ocrConfidence: data?.latest_ocr?.confidence ? String(data.latest_ocr.confidence) : null,
      faceStatus: faceSt,
      liveness: data?.latest_face
        ? livenessPassed
          ? 'passed'
          : 'not_passed'
        : 'not_started',
      hasActiveReview: faceSt === 'pending' || faceSt === 'under_review' || userSt === 'pending',
      timeline: Array.isArray(data?.timeline) ? data.timeline : [],
    }
  }, [refreshVerification, user?.verification_notes, user?.verification_status, userId])

  const cached = useCachedApi<Bundle>(`vc:${userId ?? 'anon'}`, loader)
  const refreshBundle = cached.refresh

  useFocusEffect(
    useCallback(() => {
      void refreshBundle()
    }, [refreshBundle])
  )

  const data = cached.data
  const status = data?.status ?? 'unverified'
  const ocrDone = data?.ocrStatus === 'success'
  const pending = status === 'pending' || data?.hasActiveReview
  const verified = status === 'verified'
  const rejected = status === 'rejected'
  const accountPresentation = verificationPresentation(status, data?.identityAssurance ?? user?.service_capabilities?.identity_assurance)

  const nextStep = (() => {
    if (verified) return null
    if (pending) return 'wait'
    if (!ocrDone) return 'ocr'
    return 'face'
  })()

  return (
    <ScrollView style={globalStyles.container} contentContainerStyle={styles.content}>
      <Text style={styles.title}>Verification Center</Text>
      <Text style={styles.subtitle}>
        Barangay services that need identity confirmation use a guided capture check. Staff review your submission
        before you are marked verified.
      </Text>
      <OfflineBanner visible={cached.offline} />
      {cached.error ? <ErrorState message={cached.error} onRetry={() => void cached.refresh()} /> : null}

      {cached.loading && !cached.data ? (
        <View style={{ gap: 10 }}>
          <SkeletonCard lines={3} />
          <SkeletonCard lines={3} />
        </View>
      ) : (
        <>
          <Card>
            <Text style={styles.section}>Your status</Text>
            <Text style={[styles.statusHero, { color: statusColor(status) }]}>
              {accountPresentation.label}
            </Text>
            <Text style={styles.helpText}>{accountPresentation.subtitle}</Text>
            <Text style={styles.helpText}>
              {verified
                ? (canRequestDocuments && canRequestAppointments ? 'You can request documents and appointments.' : gateMessage)
                : pending
                  ? 'Your submission is with barangay staff. You will see the result here when review finishes.'
                  : rejected
                    ? 'Your last submission was not approved. Review the notes below, then try again.'
                    : 'Complete the steps below so staff can confirm your identity.'}
            </Text>
            {data?.notes ? (
              <View style={styles.notesBox}>
                <Text style={styles.notesTitle}>{rejected ? 'Rejection reason' : 'Review notes'}</Text>
                <Text style={styles.notesText}>{data.notes}</Text>
              </View>
            ) : null}
          </Card>

          <Card>
            <Text style={styles.section}>Checklist</Text>
            <StepRow
              step={1}
              title="Upload government ID"
              detail={
                ocrDone
                  ? `OCR ${friendlyStatus(data?.ocrStatus ?? '')}${
                      data?.ocrConfidence ? ` · ${data.ocrConfidence} confidence` : ''
                    }`
                  : 'Take a clear photo of your ID'
              }
              done={ocrDone}
              active={nextStep === 'ocr'}
            />
            <StepRow
              step={2}
              title="Face & liveness check"
              detail={
                data?.faceStatus && data.faceStatus !== 'not_started'
                  ? `${friendlyStatus(data.faceStatus)} · Capture check ${friendlyStatus(data.liveness)}`
                  : 'Complete the guided capture check, then capture a selfie'
              }
              done={Boolean(
                data?.faceStatus &&
                  ['pending', 'under_review', 'verified', 'manually_approved'].includes(data.faceStatus)
              )}
              active={nextStep === 'face'}
            />
            <StepRow
              step={3}
              title="Staff review"
              detail={
                verified
                  ? 'Approved'
                  : pending
                    ? 'Waiting for barangay staff'
                    : rejected
                      ? 'Rejected — you can retry'
                      : 'Submitted after face verification'
              }
              done={verified}
              active={nextStep === 'wait'}
            />
          </Card>

          <Card>
            <Text style={styles.section}>What to do next</Text>
            {verified ? (
              <Text style={styles.helpText}>No further action needed. Your identity is verified.</Text>
            ) : pending ? (
              <Text style={styles.helpText}>
                Please wait. Submitting again while a review is open is blocked to avoid duplicate requests.
              </Text>
            ) : nextStep === 'ocr' ? (
              <>
                <Text style={styles.helpText}>
                  Start with a clear photo of your government ID. AI will suggest details — you should still review them.
                </Text>
                <ActionButton label="Upload government ID" onPress={() => navigation.navigate('OcrUpload')} />
              </>
            ) : (
              <>
                <Text style={styles.helpText}>
                  Next, complete the guided capture steps and capture your selfie. Staff will review the submission.
                </Text>
                <ActionButton
                  label={rejected ? 'Retry face verification' : 'Continue to face verification'}
                  onPress={() => navigation.navigate('FaceVerification', { flow: 'retry' })}
                />
                <Pressable
                  onPress={() => navigation.navigate('OcrUpload')}
                  style={({ pressed }) => [globalStyles.buttonOutline, pressed && { opacity: 0.85 }]}
                >
                  <Text style={globalStyles.buttonOutlineText}>Re-scan ID (optional)</Text>
                </Pressable>
              </>
            )}
          </Card>

          <Card>
            <Text style={styles.section}>Recent activity</Text>
            {data?.timeline?.length ? (
              [...data.timeline].reverse().slice(0, 10).map((ev, i) => (
                <View key={`${ev.created_at ?? 't'}-${i}`} style={styles.timelineItem}>
                  <Text style={styles.timelineTitle}>{ev.event_title ?? 'Verification update'}</Text>
                  {ev.event_description ? (
                    <Text style={styles.timelineDesc}>{ev.event_description}</Text>
                  ) : null}
                  <Text style={styles.timelineMeta}>{ev.created_at ?? '—'}</Text>
                </View>
              ))
            ) : (
              <Text style={styles.empty}>No verification events yet.</Text>
            )}
          </Card>
        </>
      )}
    </ScrollView>
  )
}

function StepRow({
  step,
  title,
  detail,
  done,
  active,
}: {
  step: number
  title: string
  detail: string
  done: boolean
  active: boolean
}) {
  return (
    <View style={[styles.stepRow, active && styles.stepActive]}>
      <View style={[styles.stepBadge, done && styles.stepBadgeDone, active && styles.stepBadgeActive]}>
        <Text style={styles.stepBadgeText}>{done ? '✓' : step}</Text>
      </View>
      <View style={{ flex: 1 }}>
        <Text style={styles.stepTitle}>{title}</Text>
        <Text style={styles.stepDetail}>{detail}</Text>
      </View>
    </View>
  )
}

function ActionButton({ label, onPress }: { label: string; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={({ pressed }) => [globalStyles.buttonPrimary, pressed && { opacity: 0.85 }]}>
      <Text style={globalStyles.buttonPrimaryText}>{label}</Text>
    </Pressable>
  )
}

const styles = StyleSheet.create({
  content: {
    paddingBottom: TAB_BAR_SCROLL_PADDING,
    gap: 10,
  },
  title: {
    color: textPrimary,
    fontSize: 22,
    fontWeight: '800',
  },
  subtitle: {
    color: textSecondary,
    fontSize: 13,
    lineHeight: 18,
    marginBottom: 4,
  },
  section: {
    color: '#C8922A',
    fontWeight: '700',
    marginBottom: 10,
    fontSize: 13,
    textTransform: 'uppercase',
    letterSpacing: 0.4,
  },
  statusHero: {
    fontSize: 22,
    fontWeight: '900',
    marginBottom: 6,
  },
  helpText: {
    color: textSecondary,
    fontSize: 13,
    lineHeight: 19,
    marginBottom: 8,
  },
  notesBox: {
    marginTop: 8,
    padding: 10,
    borderRadius: 10,
    borderWidth: 1,
    borderColor: border,
    backgroundColor: 'rgba(15,32,64,0.5)',
  },
  notesTitle: {
    fontSize: 11,
    fontWeight: '700',
    color: textSecondary,
    textTransform: 'uppercase',
    marginBottom: 4,
  },
  notesText: { color: textPrimary, fontSize: 13, lineHeight: 18 },
  stepRow: {
    flexDirection: 'row',
    gap: 12,
    paddingVertical: 10,
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderBottomColor: border,
  },
  stepActive: {
    backgroundColor: 'rgba(200,146,42,0.08)',
    marginHorizontal: -8,
    paddingHorizontal: 8,
    borderRadius: 10,
  },
  stepBadge: {
    width: 28,
    height: 28,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: border,
    alignItems: 'center',
    justifyContent: 'center',
  },
  stepBadgeDone: { borderColor: success, backgroundColor: 'rgba(34,197,94,0.15)' },
  stepBadgeActive: { borderColor: accent, backgroundColor: '#EAF2FF' },
  stepBadgeText: { color: textPrimary, fontWeight: '800', fontSize: 12 },
  stepTitle: { color: textPrimary, fontWeight: '700', fontSize: 14 },
  stepDetail: { color: textSecondary, fontSize: 12, marginTop: 2, lineHeight: 16 },
  empty: { color: textSecondary, fontSize: 13 },
  timelineItem: {
    borderLeftWidth: 2,
    borderLeftColor: accent,
    paddingLeft: 10,
    marginBottom: 10,
  },
  timelineTitle: { color: textPrimary, fontWeight: '700', fontSize: 14 },
  timelineDesc: { color: textSecondary, fontSize: 12, marginTop: 2, lineHeight: 16 },
  timelineMeta: { color: textSecondary, fontSize: 11, marginTop: 2 },
})
