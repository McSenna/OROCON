import { StyleSheet, Text, View } from 'react-native'
import { danger, dangerSoft, primarySoft, textSecondary } from '@/src/theme/colors'
import { radius, spacing } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'

export function FormNotice({ message, error = false }: { message: string; error?: boolean }) {
  return <View style={[styles.notice, error && styles.error]}>
    <Text accessibilityRole={error ? 'alert' : undefined} accessibilityLiveRegion="polite" style={[styles.text, error && styles.errorText]}>{message}</Text>
  </View>
}
const styles = StyleSheet.create({
  notice: { padding: spacing.md, borderRadius: radius.md, backgroundColor: primarySoft, marginVertical: spacing.md },
  text: { ...typography.bodySmall, color: textSecondary },
  error: { backgroundColor: dangerSoft },
  errorText: { color: danger },
})
