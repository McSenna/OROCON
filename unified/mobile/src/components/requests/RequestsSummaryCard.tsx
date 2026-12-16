import { Ionicons } from '@expo/vector-icons'
import { StyleSheet, Text, View, useWindowDimensions } from 'react-native'

import { Card } from '@/src/components/Card'
import { primary, primarySoft, success, successSoft, textPrimary, textSecondary, warning, warningSoft } from '@/src/theme/colors'
import { radius, spacing } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'
import type { IonIconName } from './requestsModel'

type Props = { total: number; pending: number; processed: number; loading?: boolean; unavailable?: boolean }
type Metric = { icon: IonIconName; tint: string; color: string; value: number; label: string }

export function RequestsSummaryCard({ total, pending, processed, loading = false, unavailable = false }: Props) {
  const { width, fontScale } = useWindowDimensions()
  const stacked = width < 380 || fontScale > 1.3
  const metrics: Metric[] = [
    { icon: 'documents-outline', tint: primarySoft, color: primary, value: total, label: 'Total' },
    { icon: 'time-outline', tint: warningSoft, color: warning, value: pending, label: 'Pending' },
    { icon: 'checkmark-circle-outline', tint: successSoft, color: success, value: processed, label: 'Processed' },
  ]
  return (
    <View style={styles.summary}>
      <View style={[styles.metrics, stacked && styles.stacked]}>
        {metrics.map((metric) => (
          <Card key={metric.label} style={{ ...styles.card, ...(stacked ? styles.stackedCard : {}) }}>
            <View style={[styles.metric, stacked && styles.stackedMetric]} accessible
              accessibilityLabel={metric.label + ' requests, ' + (loading ? 'loading' : unavailable ? 'count unavailable' : metric.value)}>
              <View style={[styles.iconBox, { backgroundColor: metric.tint }]}>
                <Ionicons name={metric.icon} size={24} color={metric.color} />
              </View>
              <View style={styles.copy}>
                <Text style={styles.value}>{loading || unavailable ? '—' : metric.value}</Text>
                <Text style={styles.label}>{metric.label}</Text>
              </View>
            </View>
          </Card>
        ))}
      </View>
      <Text style={styles.note}>Processed includes approved and ready requests. Check each request’s status for completion.</Text>
    </View>
  )
}

const styles = StyleSheet.create({
  summary: { marginTop: spacing.lg },
  metrics: { flexDirection: 'row', gap: spacing.md },
  stacked: { flexDirection: 'column' },
  card: { flex: 1, minWidth: 0, padding: spacing.md, marginBottom: 0, shadowOpacity: 0.05, elevation: 1 },
  stackedCard: { flex: 0, width: '100%' },
  metric: { alignItems: 'center', gap: spacing.sm },
  stackedMetric: { flexDirection: 'row', gap: spacing.lg },
  iconBox: { width: 40, height: 40, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
  copy: { flexShrink: 1, minWidth: 0 },
  value: { ...typography.title, color: textPrimary, textAlign: 'center' },
  label: { ...typography.label, color: textSecondary, textAlign: 'center' },
  note: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.md },
})
