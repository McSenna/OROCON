import { Pressable, StyleSheet, Text, View } from 'react-native'

import { border, onPrimary, primary, surface, textSecondary } from '@/src/theme/colors'
import { radius, spacing, touchTarget } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'
import type { RequestFilter } from './requestsModel'

export type FilterCounts = { all: number; documents: number; appointments: number; complaints: number }

const FILTERS: { value: RequestFilter; label: string }[] = [
  { value: 'all', label: 'All' },
  { value: 'documents', label: 'Documents' },
  { value: 'appointments', label: 'Appointments' },
  { value: 'complaints', label: 'Complaints' },
]

type Props = { active: RequestFilter; counts: FilterCounts; onChange: (filter: RequestFilter) => void; countsAvailable?: boolean }

/** All four filters remain visible; labels wrap instead of requiring a horizontal swipe. */
export function RequestsFilterChips({ active, counts, onChange, countsAvailable = true }: Props) {
  return (
    <View style={styles.row}>
      {FILTERS.map((filter) => {
        const selected = active === filter.value
        return (
          <Pressable key={filter.value} accessibilityRole="button" accessibilityState={{ selected }}
            accessibilityLabel={filter.label + (countsAvailable ? ', ' + counts[filter.value] + ' requests' : '')}
            onPress={() => onChange(filter.value)}
            style={({ pressed }) => [styles.chip, selected && styles.chipActive, pressed && styles.pressed]}>
            <Text style={[styles.text, selected && styles.activeText]}>
              {filter.label}{countsAvailable ? ' (' + counts[filter.value] + ')' : ''}
            </Text>
          </Pressable>
        )
      })}
    </View>
  )
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, marginTop: spacing.xl },
  chip: { minHeight: touchTarget, minWidth: touchTarget, maxWidth: '100%', justifyContent: 'center', paddingHorizontal: spacing.lg, paddingVertical: spacing.md, borderRadius: radius.pill, borderWidth: 1, borderColor: border, backgroundColor: surface },
  chipActive: { backgroundColor: primary, borderColor: primary },
  text: { ...typography.label, color: textSecondary, flexShrink: 1 },
  activeText: { color: onPrimary },
  pressed: { opacity: 0.85 },
})