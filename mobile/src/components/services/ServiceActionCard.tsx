import { Ionicons } from '@expo/vector-icons'
import type { ComponentProps } from 'react'
import { Pressable, StyleSheet, Text, View } from 'react-native'

import { textPrimary, textSecondary } from '@/src/theme/colors'
import { cardSurface } from '@/src/theme/surfaces'
import { radius, spacing, touchTarget } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'

type IconName = ComponentProps<typeof Ionicons>['name']

type Props = {
  icon: IconName
  /** Soft icon-container background, e.g. '#E3EEFD'. */
  iconTint: string
  iconColor: string
  title: string
  description: string
  onPress: () => void
}

/** Full-width horizontal service action card (min 48px touch target). */
export function ServiceActionCard({ icon, iconTint, iconColor, title, description, onPress }: Props) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={title}
      onPress={onPress}
      style={({ pressed }) => [styles.root, pressed && styles.pressed]}>
      <View style={[styles.iconBox, { backgroundColor: iconTint }]}>
        <Ionicons name={icon} size={26} color={iconColor} />
      </View>
      <View style={styles.copy}>
        <Text style={styles.title}>{title}</Text>
        <Text style={styles.description}>{description}</Text>
      </View>
      <Ionicons name="chevron-forward" size={22} color={textSecondary} />
    </Pressable>
  )
}

const styles = StyleSheet.create({
  root: {
    ...cardSurface,
    minHeight: 84,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    paddingVertical: 14,
    paddingHorizontal: 14,
    marginBottom: 10,
  },
  pressed: { opacity: 0.9 },
  iconBox: { width: touchTarget, height: touchTarget, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
  copy: { flex: 1, minWidth: 0 },
  title: { ...typography.button, color: textPrimary },
  description: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.xs },
})
