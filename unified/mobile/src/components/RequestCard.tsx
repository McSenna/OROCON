import { Ionicons } from '@expo/vector-icons'
import { Pressable, StyleSheet, Text, View } from 'react-native'
import type { ComponentProps } from 'react'

import { StatusBadge } from '@/src/components/StatusBadge'
import { border, primary, surface, textPrimary, textSecondary } from '@/src/theme/colors'

type IconName = ComponentProps<typeof Ionicons>['name']

type Props = {
  title: string
  subtitle?: string
  status: string
  icon: IconName
  onPress?: () => void
}

export function RequestCard({ title, subtitle, status, icon, onPress }: Props) {
  const content = (
    <View style={styles.row}>
      <View style={styles.icon}><Ionicons name={icon} size={20} color={primary} /></View>
      <View style={styles.copy}>
        <Text style={styles.title} numberOfLines={1}>{title}</Text>
        {subtitle ? <Text style={styles.subtitle} numberOfLines={2}>{subtitle}</Text> : null}
      </View>
      <StatusBadge status={status} />
      {onPress ? <Ionicons name="chevron-forward" size={18} color={textSecondary} /> : null}
    </View>
  )

  return onPress ? <Pressable onPress={onPress} style={({ pressed }) => [styles.card, pressed && styles.pressed]}>{content}</Pressable> : <View style={styles.card}>{content}</View>
}

const styles = StyleSheet.create({
  card: { backgroundColor: surface, borderWidth: 1, borderColor: border, borderRadius: 16, padding: 12, marginBottom: 10 },
  pressed: { opacity: 0.86 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  icon: { width: 40, height: 40, borderRadius: 12, backgroundColor: '#EAF2FF', alignItems: 'center', justifyContent: 'center' },
  copy: { flex: 1, minWidth: 0 },
  title: { color: textPrimary, fontSize: 14, fontWeight: '700' },
  subtitle: { color: textSecondary, fontSize: 12, marginTop: 3 },
})
