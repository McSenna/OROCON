import { Ionicons } from '@expo/vector-icons'
import { Pressable, StyleSheet, Text, View } from 'react-native'

import { StatusBadge } from '@/src/components/StatusBadge'
import { danger, dangerSoft, primary, primarySoft, textPrimary, textSecondary, warning, warningSoft } from '@/src/theme/colors'
import { radius, spacing, touchTarget } from '@/src/theme/spacing'
import { cardContent } from '@/src/theme/surfaces'
import { typography } from '@/src/theme/typography'
import type { UnifiedRequest } from './requestsModel'

type Props = { item: UnifiedRequest; onPress: (item: UnifiedRequest) => void }
const kinds = {
  documents: { label: 'Document', color: primary, tint: primarySoft },
  appointments: { label: 'Appointment', color: warning, tint: warningSoft },
  complaints: { label: 'Complaint', color: danger, tint: dangerSoft },
}

export function RequestListCard({ item, onPress }: Props) {
  const kind = kinds[item.kind]
  return (
    <Pressable accessibilityRole="button"
      accessibilityLabel={kind.label + ' request #' + item.id + '. ' + item.title + '. Status ' + String(item.status).replace(/_/g, ' ') + '. ' + item.dateLabel}
      accessibilityHint="Open request details."
      onPress={() => onPress(item)} style={({ pressed }) => [styles.card, pressed && styles.pressed]}>
      <View style={styles.top}>
        <View style={[styles.icon, { backgroundColor: kind.tint }]}><Ionicons name={item.icon} size={24} color={kind.color} /></View>
        <View style={styles.copy}>
          <Text style={styles.kind}>{kind.label}</Text>
          <Text style={styles.reference}>Reference #{item.id}</Text>
        </View>
        <Ionicons name="chevron-forward" size={22} color={textSecondary} />
      </View>
      <Text style={styles.title}>{item.title}</Text>
      <Text style={styles.date}>{item.dateLabel}</Text>
      <View style={styles.status}><StatusBadge status={item.status} wrap /></View>
    </Pressable>
  )
}

const styles = StyleSheet.create({
  card: { ...cardContent, minHeight: touchTarget, minWidth: touchTarget, marginBottom: spacing.md, shadowOpacity: 0.05, elevation: 1 },
  pressed: { opacity: 0.88 },
  top: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  icon: { width: 40, height: 40, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
  copy: { flex: 1, minWidth: 0 },
  kind: { ...typography.label, color: textSecondary },
  reference: { ...typography.caption, color: textSecondary },
  title: { ...typography.button, color: textPrimary, marginTop: spacing.md },
  date: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.xs },
  status: { alignSelf: 'flex-start', maxWidth: '100%', marginTop: spacing.md },
})