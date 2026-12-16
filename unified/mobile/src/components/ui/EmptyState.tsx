import { Ionicons } from '@expo/vector-icons'
import { StyleSheet, Text, View } from 'react-native'

import { textPrimary, textSecondary } from '@/src/theme/colors'

type Props = {
  message: string
  hint?: string
}

export function EmptyState({ message, hint }: Props) {
  return (
    <View style={styles.wrap}>
      <Ionicons name="folder-open-outline" size={28} color={textSecondary} />
      <Text style={styles.message}>{message}</Text>
      {hint ? <Text style={styles.hint}>{hint}</Text> : null}
    </View>
  )
}

const styles = StyleSheet.create({
  wrap: {
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 18,
    gap: 6,
  },
  message: {
    color: textPrimary,
    fontWeight: '700',
    fontSize: 14,
  },
  hint: {
    color: textSecondary,
    textAlign: 'center',
    fontSize: 12,
    lineHeight: 18,
  },
})
