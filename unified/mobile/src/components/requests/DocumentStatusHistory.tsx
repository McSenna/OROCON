import { useEffect, useState } from 'react'
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native'
import { Card } from '@/src/components/Card'
import { StatusBadge } from '@/src/components/StatusBadge'
import api from '@/src/services/api'
import { border, primary, textPrimary, textSecondary } from '@/src/theme/colors'
import { radius, spacing, touchTarget } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'
import { formatShortDate, formatTime12h } from './requestsModel'

type Event = { id: string; previous_status: string | null; status: string; created_at: string }
type History = { request_id: number; current_status: string; history: Event[]; history_matches_current_status: boolean }

export function DocumentStatusHistory({ requestId, initialStatus }: { requestId: number; initialStatus: string }) {
  const [data, setData] = useState<History | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [retry, setRetry] = useState(0)
  useEffect(() => {
    let current = true
    const controller = new AbortController()
    setData(null)
    setLoading(true)
    setError('')
    async function load() {
      try {
        const response = await api.get<{ success: boolean; message?: string; data?: History }>('/documents/history', {
          params: { request_id: requestId }, signal: controller.signal,
        })
        if (!current) return
        const history = response.data?.data
        if (!response.data?.success || String(history?.request_id) !== String(requestId)
          || typeof history?.current_status !== 'string' || !Array.isArray(history?.history)) {
          throw new Error('Could not load status history for this request.')
        }
        setData(history)
      } catch (e) {
        if (current) setError(e instanceof Error ? e.message : 'Could not load status history. Please try again.')
      } finally {
        if (current) setLoading(false)
      }
    }
    void load()
    return () => { current = false; controller.abort() }
  }, [requestId, retry])

  return <Card>
    <Text accessibilityRole="header" style={styles.title}>Current status</Text>
    <View style={styles.badge}><StatusBadge status={data?.current_status ?? initialStatus} wrap /></View>
    <Text accessibilityRole="header" style={styles.title}>Status history</Text>
    {loading ? <View style={styles.loading} accessibilityState={{ busy: true }}>
      <ActivityIndicator color={primary} />
      <Text accessibilityLiveRegion="polite" style={styles.text}>Loading status history…</Text>
    </View> : null}
    {error ? <Text accessibilityRole="alert" style={styles.text}>{error}</Text> : null}
    {data ? <>
      {data.history.length === 0 ? <Text style={styles.text}>No recorded status history is available for this request.</Text> : <>
        <Text style={styles.text}>Oldest first</Text>
        {data.history.map((event) => <View key={event.id} style={styles.event}>
          <View style={styles.dot} />
          <View style={styles.badge}><StatusBadge status={event.status} wrap /></View>
          <Text style={styles.text}>{formatShortDate(event.created_at) ?? 'Date unavailable'} · {formatTime12h(event.created_at.slice(11)) ?? 'Time unavailable'}</Text>
        </View>)}
        {!data.history_matches_current_status ? <Text style={styles.text}>Some status changes may not have been recorded. The current status is shown above.</Text> : null}
      </>}
    </> : null}
    <Pressable accessibilityRole="button" accessibilityLabel={error ? 'Retry status history' : 'Refresh status history'}
      accessibilityState={{ disabled: loading, busy: loading }}
      disabled={loading} onPress={() => setRetry((n) => n + 1)} style={[styles.retry, loading && styles.disabled]}>
      <Text style={styles.retryText}>{error ? 'Retry status history' : 'Refresh status history'}</Text>
    </Pressable>
  </Card>
}

const styles = StyleSheet.create({
  title: { ...typography.button, color: textPrimary, marginVertical: spacing.sm },
  text: { ...typography.bodySmall, color: textSecondary, flexShrink: 1 },
  badge: { alignSelf: 'flex-start', maxWidth: '100%', marginBottom: spacing.sm },
  event: { borderLeftWidth: 2, borderLeftColor: border, paddingLeft: spacing.lg, paddingBottom: spacing.md, marginLeft: spacing.xs, marginTop: spacing.md },
  dot: { position: 'absolute', top: 0, left: -5, width: 8, height: 8, borderRadius: radius.pill, backgroundColor: primary },
  loading: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, marginVertical: spacing.sm },
  retry: { alignSelf: 'flex-start', maxWidth: '100%', minHeight: touchTarget, minWidth: touchTarget, justifyContent: 'center', paddingHorizontal: spacing.md, paddingVertical: spacing.md, marginTop: spacing.md, borderWidth: 1, borderColor: border, borderRadius: radius.md },
  retryText: { ...typography.label, color: primary, flexShrink: 1 },
  disabled: { opacity: 0.5 },
})
