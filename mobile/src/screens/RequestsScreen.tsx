import { useFocusEffect } from '@react-navigation/native'
import type { BottomTabScreenProps } from '@react-navigation/bottom-tabs'
import { useCallback, useMemo, useRef, useState } from 'react'
import { Ionicons } from '@expo/vector-icons'
import { ActivityIndicator, Alert, RefreshControl, StyleSheet, Text, View } from 'react-native'

import { AppHeader } from '@/src/components/AppHeader'
import { Card } from '@/src/components/Card'
import { PrimaryButton } from '@/src/components/PrimaryButton'
import { ServiceScreenShell } from '@/src/components/services/ServiceScreenShell'
import { useAuth } from '@/src/context/AuthContext'
import { useVerificationAccess } from '@/src/hooks/useVerificationAccess'
import type { ResidentTabParamList } from '@/src/navigation/types'
import api from '@/src/services/api'
import type { ListAppointmentsApiResponse } from '@/src/types/appointment'
import type { ListComplaintsApiResponse } from '@/src/types/complaint'
import type { ListDocumentsApiResponse } from '@/src/types/document'
import { primary, primarySoft, textPrimary, textSecondary } from '@/src/theme/colors'
import { radius, spacing } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'
import { getSessionEpoch } from '@/src/utils/sessionBoundary'
import { SkeletonCard } from '@/src/components/ui/SkeletonCard'
import {
  buildUnifiedRequests,
  summarizeRequests,
  type RequestFilter,
  type UnifiedRequest,
} from '@/src/components/requests/requestsModel'
import { RequestDetailModal } from '@/src/components/requests/RequestDetailModal'
import { ownedDocumentRows } from '@/src/utils/documentWorkflow'
import { ownedAppointments } from '@/src/utils/appointmentWorkflow'
import { ownedComplaints } from '@/src/utils/complaintWorkflow'
import { RequestListCard } from '@/src/components/requests/RequestListCard'
import { RequestsFilterChips, type FilterCounts } from '@/src/components/requests/RequestsFilterChips'
import { RequestsSummaryCard } from '@/src/components/requests/RequestsSummaryCard'

type Props = BottomTabScreenProps<ResidentTabParamList, 'RequestsTab'>

const EMPTY_COPY: Record<RequestFilter, { title: string; message: string }> = {
  all: { title: 'No requests yet', message: 'Your barangay service requests will appear here.' },
  documents: { title: 'No document requests yet', message: 'Your document requests will appear here.' },
  appointments: { title: 'No appointments yet', message: 'Your appointment requests will appear here.' },
  complaints: { title: 'No complaints yet', message: 'Your submitted complaints will appear here.' },
}

export function RequestsScreen({ navigation }: Props) {
  const { user, sessionEpoch } = useAuth()
  const scope = `${user?.id ?? 'anon'}:${sessionEpoch}`
  const { canRequestDocuments, canRequestAppointments, gateMessage } = useVerificationAccess()
  const [filter, setFilter] = useState<RequestFilter>('all')
  const [snapshot, setSnapshot] = useState<{ scope: string; items: UnifiedRequest[] } | null>(null)
  const items = useMemo(() => snapshot?.scope === scope ? snapshot.items : [], [snapshot, scope])
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)
  const [loadError, setLoadError] = useState(false)
  const [selection, setSelection] = useState<{ scope: string; item: UnifiedRequest } | null>(null)
  const selected = selection?.scope === scope ? selection.item : null
  const generation = useRef(0)

  const load = useCallback(async () => {
    const token = ++generation.current
    const current = () => token === generation.current && sessionEpoch === getSessionEpoch()
    if (!user?.id) {
      setSnapshot({ scope, items: [] })
      setSelection(null)
      setLoading(false)
      setRefreshing(false)
      return
    }
    setLoadError(false)
    setLoading(true)
    try {
      const [docs, appointments, complaints] = await Promise.all([
        api.get<ListDocumentsApiResponse>(`/document/user/${user.id}`),
        api.get<ListAppointmentsApiResponse>(`/appointment/user/${user.id}`),
        api.get<ListComplaintsApiResponse>(`/complaint/user/${user.id}`),
      ])
      if (!current()) return
      const documentRows = docs.data.success ? ownedDocumentRows(docs.data.data?.requests, user.id) : null
      const appointmentRows = appointments.data.success ? ownedAppointments(appointments.data.data?.appointments, user.id) : null
      const complaintRows = complaints.data.success ? ownedComplaints(complaints.data.data?.complaints, user.id) : null
      if (!documentRows || !appointmentRows || !complaintRows) throw new Error('Request data unavailable')
      setSnapshot({ scope, items: buildUnifiedRequests(
          documentRows,
          appointmentRows,
          complaintRows
        ) })
    } catch {
      if (!current()) return
      setSnapshot({ scope, items: [] })
      setSelection(null)
      setLoadError(true)
    } finally {
      if (current()) { setLoading(false); setRefreshing(false) }
    }
  }, [user?.id, sessionEpoch, scope])

  useFocusEffect(useCallback(() => { void load(); return () => { generation.current += 1; setSelection(null) } }, [load]))

  const summary = useMemo(() => summarizeRequests(items), [items])
  const counts: FilterCounts = useMemo(
    () => ({
      all: items.length,
      documents: items.filter((item) => item.kind === 'documents').length,
      appointments: items.filter((item) => item.kind === 'appointments').length,
      complaints: items.filter((item) => item.kind === 'complaints').length,
    }),
    [items]
  )
  const visible = useMemo(
    () => (filter === 'all' ? items : items.filter((item) => item.kind === filter)),
    [filter, items]
  )

  const needsVerification = () =>
    Alert.alert('Verification required', gateMessage ?? 'Complete identity verification first.')

  const goService = (filterValue: RequestFilter) => {
    if (filterValue === 'documents') {
      if (canRequestDocuments) navigation.navigate('DocumentsTab', { screen: 'RequestDocument' })
      else needsVerification()
    } else if (filterValue === 'appointments') {
      if (canRequestAppointments) navigation.navigate('AppointmentsTab', { screen: 'Appointment' })
      else needsVerification()
    } else if (filterValue === 'complaints') {
      navigation.navigate('ComplaintsTab', { screen: 'Complaint' })
    } else {
      navigation.navigate('ServicesTab')
    }
  }

  const serviceCta: Record<RequestFilter, string> = {
    all: 'Browse Services',
    documents: 'Request a Document',
    appointments: 'Book an Appointment',
    complaints: 'File a Complaint',
  }

  const showSkeletons = (loading || snapshot?.scope !== scope) && items.length === 0 && !loadError

  return (
    <ServiceScreenShell
      refreshControl={
        <RefreshControl
          refreshing={refreshing}
          onRefresh={() => { setRefreshing(true); void load() }}
          tintColor={primary}
        />
      }>
      <View style={styles.content}>
      <AppHeader title="Requests" subtitle="Track your documents, appointments, and complaints." />
      <RequestsSummaryCard total={summary.total} pending={summary.pending} processed={summary.processed} loading={showSkeletons} unavailable={loadError} />
      <RequestsFilterChips active={filter} counts={counts} onChange={setFilter} countsAvailable={!showSkeletons && !loadError} />

      <Text accessibilityRole="header" style={styles.sectionTitle}>Recent Requests</Text>

      {!user ? <Card><Text style={styles.emptyMessage}>Your session is unavailable. Sign in again to view your requests.</Text></Card> : loadError ? (
        <Card>
          <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={styles.errorTitle}>Requests unavailable</Text>
          <Text style={styles.errorText}>Couldn&apos;t load requests. Check your access and connection, then retry.</Text>
          <PrimaryButton label="Retry requests" onPress={() => { setRefreshing(true); void load() }} style={styles.retryButton} />
        </Card>
      ) : showSkeletons ? (
        <>
          <View style={styles.loadingRow} accessibilityState={{ busy: true }}>
            <ActivityIndicator color={primary} />
            <Text accessibilityLiveRegion="polite" style={styles.loadingText}>Loading requests…</Text>
          </View>
          <View accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
          <SkeletonCard lines={4} />
          <View style={styles.skeletonGap} />
          <SkeletonCard lines={3} />
          </View>
        </>
      ) : visible.length === 0 ? (
        <Card style={styles.emptyWrap}>
          <View style={styles.emptyIcon}><Ionicons name="file-tray-outline" size={32} color={primary} /></View>
          <Text style={styles.emptyTitle}>{EMPTY_COPY[filter].title}</Text>
          <Text style={styles.emptyMessage}>{EMPTY_COPY[filter].message}</Text>
          <PrimaryButton label={serviceCta[filter]} onPress={() => goService(filter)} style={styles.emptyButton} />
        </Card>
      ) : (
        visible.map((item) => (
          <RequestListCard
            key={`${item.kind}-${item.id}`}
            item={item}
            onPress={(item) => setSelection({ scope, item })}
          />
        ))
      )}
      <RequestDetailModal item={selected} onClose={() => setSelection(null)} />
      </View>
    </ServiceScreenShell>
  )
}

const styles = StyleSheet.create({
  content: { width: '100%', maxWidth: 640, alignSelf: 'center' },
  sectionTitle: { ...typography.heading, color: textPrimary, marginTop: spacing.xl, marginBottom: spacing.md },
  skeletonGap: { height: spacing.md },
  errorTitle: { ...typography.button, color: textPrimary, marginBottom: spacing.sm },
  errorText: { ...typography.bodySmall, color: textSecondary },
  retryButton: { marginTop: spacing.lg },
  loadingRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, marginBottom: spacing.md },
  loadingText: { ...typography.bodySmall, flexShrink: 1, color: textSecondary },
  emptyWrap: { alignItems: 'center', paddingVertical: spacing.xl, paddingHorizontal: spacing.lg },
  emptyIcon: { width: 56, height: 56, borderRadius: radius.lg, backgroundColor: primarySoft, alignItems: 'center', justifyContent: 'center', marginBottom: spacing.lg },
  emptyTitle: { ...typography.heading, color: textPrimary, textAlign: 'center' },
  emptyMessage: { ...typography.bodySmall, color: textSecondary, textAlign: 'center', marginTop: spacing.sm },
  emptyButton: { width: '100%', marginTop: spacing.xl },
})
