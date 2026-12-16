import { Ionicons } from '@expo/vector-icons'
import { Pressable, StyleSheet, Text, View, type ViewStyle } from 'react-native'
import type { ReactNode } from 'react'

import { border, surface, textPrimary, textSecondary } from '@/src/theme/colors'
import { radius, spacing, touchTarget } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'

type Props = {
  title: string
  subtitle?: string
  onBack?: () => void
  right?: ReactNode
  style?: ViewStyle
}

export function AppHeader({ title, subtitle, onBack, right, style }: Props) {
  return (
    <View style={[styles.root, style]}>
      {onBack ? (
        <Pressable accessibilityRole="button" accessibilityLabel="Go back" onPress={onBack} style={styles.back}>
          <Ionicons name="arrow-back" size={22} color={textPrimary} />
        </Pressable>
      ) : null}
      <View style={styles.copy}>
        <Text accessibilityRole="header" style={styles.title}>{title}</Text>
        {subtitle ? <Text style={styles.subtitle}>{subtitle}</Text> : null}
      </View>
      {right ? <View style={styles.right}>{right}</View> : null}
    </View>
  )
}

const styles = StyleSheet.create({
  root: {
    minHeight: 56,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingVertical: spacing.sm,
    borderBottomWidth: 1,
    borderBottomColor: border,
    backgroundColor: surface,
  },
  back: {
    width: touchTarget,
    height: touchTarget,
    borderRadius: radius.md,
    alignItems: 'center',
    justifyContent: 'center',
  },
  copy: { flex: 1, minWidth: 0 },
  title: { ...typography.heading, color: textPrimary },
  subtitle: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.xs },
  right: { alignItems: 'center', justifyContent: 'center' },
})
