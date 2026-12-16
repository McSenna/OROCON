import { Ionicons } from '@expo/vector-icons'
import { Modal, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native'
import { SafeAreaView } from 'react-native-safe-area-context'

import { Card } from '@/src/components/Card'
import { PrimaryButton } from '@/src/components/PrimaryButton'
import { StatusBadge } from '@/src/components/StatusBadge'
import { AuthenticatedComplaintImage } from '@/src/components/AuthenticatedComplaintImage'
import { background, border, primary, primarySoft, surface, textPrimary, textSecondary } from '@/src/theme/colors'
import { radius, spacing, touchTarget } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'
import { formatShortDate, formatTime12h, type UnifiedRequest } from './requestsModel'
import { DocumentStatusHistory } from './DocumentStatusHistory'

type Props = {
  item: UnifiedRequest | null
  onClose: () => void
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <View style={styles.row}>
      <Text style={styles.rowLabel}>{label}</Text>
      <Text style={styles.rowValue}>{value}</Text>
    </View>
  )
}

/** Generic status restatement derived from the real backend status — never a fabricated event. */
function statusHint(status: string): string {
  const hints: Record<string, string> = {
    pending: 'This request is awaiting barangay action.',
    approved: 'This request has been approved. Approval does not mean it is completed.',
    in_progress: 'The barangay is processing this request.',
    processing: 'The barangay is processing this request.',
    ready_for_pickup: 'This document is ready for pickup.',
    ready_for_release: 'This document is ready for release.',
    released: 'This document has been released.',
    completed: 'This request has been completed.',
    resolved: 'This complaint has been resolved.',
    rejected: 'This request has been rejected.',
    cancelled: 'This request has been cancelled.',
  }
  return hints[String(status).trim().toLowerCase()] ?? 'The latest status reported by the barangay is shown above.'
}

function headerOf(item: UnifiedRequest): { title: string; subtitle: string } {
  if (item.kind === 'documents') return { title: item.ref.document_type, subtitle: 'Document Request' }
  if (item.kind === 'appointments') return { title: 'Barangay Appointment', subtitle: 'Appointment Request' }
  return { title: item.ref.category || 'Complaint', subtitle: 'Complaint' }
}

export function RequestDetailModal({ item, onClose }: Props) {
  return (
    <Modal visible={item !== null} animationType="slide" onRequestClose={onClose}>
      <SafeAreaView style={styles.safe} edges={['top', 'bottom', 'left', 'right']}>
        {item ? (
          <View style={styles.flex}>
            <View style={styles.header}>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel="Back to requests"
                onPress={onClose}
                style={styles.backHit}>
                <Ionicons name="arrow-back" size={24} color={textPrimary} />
              </Pressable>
              <View style={styles.headerCopy}>
                <Text accessibilityRole="header" style={styles.headerTitle}>Request details</Text>
              </View>
            </View>
            <ScrollView
              style={styles.flex}
              contentContainerStyle={styles.content}
              keyboardShouldPersistTaps="handled">
              <View style={styles.contentWidth}>
              <Text style={styles.headerSub}>{headerOf(item).subtitle} · Reference #{item.id}</Text>
              <Text accessibilityRole="header" style={styles.requestTitle}>{headerOf(item).title}</Text>
              {item.kind === 'documents' ? (
                <DocumentStatusHistory key={`${item.id}:${item.status}`} requestId={item.id} initialStatus={item.status} />
              ) : <Card style={styles.statusCard}>
                <View style={styles.statusRow}>
                  <StatusBadge status={item.status} wrap />
                </View>
                <Text style={styles.statusHint}>{statusHint(item.status)}</Text>
              </Card>}

              <Text style={styles.sectionTitle}>Request Details</Text>
              <Card>
                <Row label="Reference" value={`#${item.id}`} />
                {item.kind === 'documents' ? (
                  <>
                    <Row label="Document Type" value={item.ref.document_type} />
                    <Row label="Purpose" value={item.ref.purpose} />
                    <Row label="Date Requested" value={formatShortDate(item.ref.created_at) ?? 'Not available'} />
                  </>
                ) : null}
                {item.kind === 'appointments' ? (
                  <>
                    <Row label="Date" value={formatShortDate(item.ref.appointment_date) ?? item.ref.appointment_date} />
                    <Row
                      label="Time"
                      value={(() => {
                        const start = formatTime12h(item.ref.start_time)
                        const end = formatTime12h(item.ref.end_time)
                        if (start && end) return `${start} – ${end}`
                        return start ?? 'To be assigned automatically'
                      })()}
                    />
                    <Row label="Reason" value={item.ref.reason} />
                    {item.ref.requested_date && item.ref.requested_date !== item.ref.appointment_date ? (
                      <Row label="Preferred Date" value={formatShortDate(item.ref.requested_date) ?? item.ref.requested_date} />
                    ) : null}
                    <Row label="Date Requested" value={formatShortDate(item.ref.created_at) ?? 'Not available'} />
                  </>
                ) : null}
                {item.kind === 'complaints' ? (
                  <>
                    <Row label="Category" value={item.ref.category || 'Complaint'} />
                    <Row label="Description" value={item.ref.complaint_text} />
                    <Text style={styles.photoLabel}>Photo</Text>
                    {item.ref.image ? (
                      <AuthenticatedComplaintImage complaintId={item.ref.id} style={styles.photo} />
                    ) : (
                      <Text style={styles.noPhoto}>No photo attached</Text>
                    )}
                    <Row label="Date Submitted" value={formatShortDate(item.ref.created_at) ?? 'Not available'} />
                  </>
                ) : null}
              </Card>

              {item.kind === 'complaints' && item.ref.response ? (
                <>
                  <Text style={styles.sectionTitle}>Barangay Response</Text>
                  <View style={styles.responseBox}>
                    <Text style={styles.responseLabel}>Staff reply</Text>
                    <Text style={styles.responseText}>{item.ref.response}</Text>
                  </View>
                </>
              ) : null}

              <PrimaryButton label="Back to Requests" onPress={onClose} style={styles.backButton} />
              </View>
            </ScrollView>
          </View>
        ) : null}
      </SafeAreaView>
    </Modal>
  )
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: background },
  flex: { flex: 1 },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.sm,
    borderBottomWidth: 1,
    borderBottomColor: border,
    backgroundColor: surface,
  },
  backHit: { width: touchTarget, height: touchTarget, alignItems: 'center', justifyContent: 'center' },
  headerCopy: { flex: 1, minWidth: 0 },
  headerTitle: { ...typography.heading, color: textPrimary },
  headerSub: { ...typography.label, color: textSecondary, marginBottom: spacing.sm },
  requestTitle: { ...typography.title, color: textPrimary, marginBottom: spacing.lg },
  content: { paddingHorizontal: spacing.page, paddingVertical: spacing.lg, paddingBottom: spacing.xxl },
  contentWidth: { width: '100%', maxWidth: 640, alignSelf: 'center' },
  statusCard: { alignItems: 'flex-start', gap: spacing.sm },
  statusRow: { maxWidth: '100%' },
  statusHint: { ...typography.bodySmall, color: textSecondary },
  sectionTitle: { ...typography.heading, color: textPrimary, marginTop: spacing.xl, marginBottom: spacing.md },
  row: { gap: spacing.xs, paddingVertical: spacing.md },
  rowLabel: { ...typography.label, color: textSecondary },
  rowValue: { ...typography.body, minWidth: 0, color: textPrimary },
  photoLabel: { ...typography.label, color: textSecondary, marginTop: spacing.md },
  photo: {
    width: '100%',
    height: 220,
    borderRadius: radius.md,
    marginTop: spacing.sm,
    backgroundColor: primarySoft,
  },
  noPhoto: { ...typography.body, color: textPrimary, marginTop: spacing.xs },
  responseBox: {
    padding: spacing.lg,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: border,
    backgroundColor: primarySoft,
  },
  responseLabel: { ...typography.label, color: primary, marginBottom: spacing.sm },
  responseText: { ...typography.body, color: textPrimary },
  backButton: { marginTop: spacing.xl },
})
