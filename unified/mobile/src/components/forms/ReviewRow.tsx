import { StyleSheet, Text, View } from 'react-native'
import { border, textPrimary, textSecondary } from '@/src/theme/colors'
import { spacing } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'

/** Full-width values stay readable at narrow widths and large font scales. */
export function ReviewRow({ label, value }: { label: string; value: string }) {
  return <View style={styles.row}><Text style={styles.label}>{label}</Text><Text style={styles.value}>{value}</Text></View>
}
const styles = StyleSheet.create({
  row: { paddingVertical: spacing.md, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: border, gap: spacing.xs },
  label: { ...typography.label, color: textSecondary },
  value: { ...typography.body, color: textPrimary },
})
