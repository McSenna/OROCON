import { ActivityIndicator, Pressable, StyleSheet, Text, type ViewStyle } from 'react-native'

import { onPrimary, primary } from '@/src/theme/colors'
import { radius, spacing, touchTarget } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'

type Props = {
  label: string
  onPress: () => void
  disabled?: boolean
  loading?: boolean
  style?: ViewStyle
}

export function PrimaryButton({ label, onPress, disabled = false, loading = false, style }: Props) {
  const unavailable = disabled || loading
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityState={{ disabled: unavailable, busy: loading }}
      disabled={unavailable}
      onPress={onPress}
      style={({ pressed }) => [styles.root, unavailable && styles.disabled, pressed && styles.pressed, style]}>
      {loading ? <ActivityIndicator color={onPrimary} /> : <Text style={styles.label}>{label}</Text>}
    </Pressable>
  )
}

const styles = StyleSheet.create({
  root: {
    minHeight: touchTarget + spacing.xs,
    minWidth: touchTarget,
    borderRadius: radius.md,
    backgroundColor: primary,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: spacing.control,
    paddingVertical: spacing.md,
  },
  label: { ...typography.button, color: onPrimary, textAlign: 'center', flexShrink: 1 },
  disabled: { opacity: 0.5 },
  pressed: { opacity: 0.88 },
})
