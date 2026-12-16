import { StyleSheet, View } from 'react-native'

import { border, surface } from '@/src/theme/colors'

type Props = {
  lines?: number
}

export function SkeletonCard({ lines = 3 }: Props) {
  return (
    <View style={styles.card}>
      {Array.from({ length: Math.max(1, lines) }).map((_, i) => (
        <View
          key={i}
          style={[styles.line, i === 0 ? styles.lineTitle : null, i === lines - 1 ? styles.lineShort : null]}
        />
      ))}
    </View>
  )
}

const styles = StyleSheet.create({
  card: {
    borderRadius: 16,
    borderWidth: 1,
    borderColor: border,
    padding: 16,
    gap: 10,
    backgroundColor: surface,
  },
  line: {
    height: 10,
    borderRadius: 6,
    backgroundColor: '#E8EEF5',
  },
  lineTitle: {
    height: 14,
    width: '65%',
  },
  lineShort: {
    width: '45%',
  },
})
