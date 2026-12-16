import { StyleSheet, Text, View, useWindowDimensions } from 'react-native'
import { border, onPrimary, primary, surface, textPrimary, textSecondary } from '@/src/theme/colors'
import { radius, spacing } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'

type Props = { current: number; total: number; labels?: string[] }

/** Workflow progress only; a completed capture step does not imply account approval. */
export function StepIndicator({ current, total, labels = [] }: Props) {
  const { width, fontScale } = useWindowDimensions()
  const stacked = width < 360 || fontScale > 1.3
  const dotSize = Math.max(32, Math.ceil(typography.label.lineHeight * fontScale + spacing.sm))
  const safeTotal = Math.max(total, 1)
  const safeCurrent = Math.min(Math.max(current, 1), safeTotal)
  const currentLabel = labels[safeCurrent - 1] ?? 'Step ' + safeCurrent
  return (
    <View accessible accessibilityRole="progressbar"
      accessibilityLabel={'Step ' + safeCurrent + ' of ' + safeTotal + ': ' + currentLabel}
      accessibilityValue={{ min: 1, max: safeTotal, now: safeCurrent }}
      style={styles.root}>
      <Text style={styles.current}>Step {safeCurrent} of {safeTotal} · {currentLabel}</Text>
      <View style={[styles.track, stacked && styles.stacked]} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
        {Array.from({ length: safeTotal }, (_, index) => {
          const step = index + 1
          const reached = step <= safeCurrent
          return <View key={step} style={[styles.segment, stacked && styles.stackedSegment]}>
            <View style={[styles.dot, { width: dotSize, height: dotSize, borderRadius: dotSize / 2 }, reached && styles.reached]}><Text style={[styles.number, reached && styles.reachedNumber]}>{step}</Text></View>
            <Text style={[styles.label, step === safeCurrent && styles.active]}>{labels[index] ?? 'Step ' + step}</Text>
          </View>
        })}
      </View>
    </View>
  )
}
const styles = StyleSheet.create({
  root: { marginBottom: spacing.xl, marginTop: spacing.md },
  current: { ...typography.label, color: textPrimary, marginBottom: spacing.md },
  track: { flexDirection: 'row', gap: spacing.sm },
  stacked: { flexDirection: 'column' },
  segment: { flex: 1, minWidth: 0, alignItems: 'center', gap: spacing.sm },
  stackedSegment: { flex: 0, flexDirection: 'row', alignItems: 'center' },
  dot: { width: 32, height: 32, borderRadius: radius.pill, backgroundColor: surface, borderWidth: 1, borderColor: border, alignItems: 'center', justifyContent: 'center' },
  reached: { backgroundColor: primary, borderColor: primary },
  number: { ...typography.label, color: textSecondary },
  reachedNumber: { color: onPrimary },
  label: { ...typography.bodySmall, color: textSecondary, flexShrink: 1 },
  active: { color: textPrimary, fontWeight: '700' },
})
