import { Ionicons } from '@expo/vector-icons'
import { useEffect, useMemo, useState } from 'react'
import { Modal, Pressable, ScrollView, StyleSheet, Text, View, useWindowDimensions } from 'react-native'
import { useSafeAreaInsets } from 'react-native-safe-area-context'

import { border, primary, surface, textPrimary, textSecondary } from '@/src/theme/colors'
import { radius, spacing, touchTarget } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'

const MONTH_NAMES = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
]
const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']

/** Backend contract value: YYYY-MM-DD. */
export function toYmd(year: number, month: number, day: number): string {
  const mm = String(month + 1).padStart(2, '0')
  const dd = String(day).padStart(2, '0')
  return `${year}-${mm}-${dd}`
}

/** Human-readable display only, e.g. "September 24, 2026". */
export function formatHumanDate(ymd: string): string {
  const [y, m, d] = ymd.split('-').map((part) => parseInt(part, 10))
  if (!y || !m || !d) return ymd
  return `${MONTH_NAMES[m - 1]} ${d}, ${y}`
}

export function parseYmd(ymd: string): { year: number; month: number; day: number } | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd.trim())
  if (!match) return null
  const year = parseInt(match[1], 10)
  const month = parseInt(match[2], 10) - 1
  const day = parseInt(match[3], 10)
  if (month < 0 || month > 11 || day < 1 || day > 31) return null
  return { year, month, day }
}

function todayYmd(): string {
  const now = new Date()
  return toYmd(now.getFullYear(), now.getMonth(), now.getDate())
}

type Props = {
  visible: boolean
  /** Existing YYYY-MM-DD selection, or '' when none. */
  selectedYmd: string
  onSelect: (ymd: string) => void
  onClose: () => void
}

/**
 * Pure React Native calendar sheet — no new native dependency.
 * Disables past dates and Sundays to mirror backend rules
 * ("Cannot book a date in the past", "Sunday is closed").
 * This picker selects a preferred date only. The owning form separately
 * checks the real availability API; this view never invents slots.
 */
export function DatePickerModal({ visible, selectedYmd, onSelect, onClose }: Props) {
  const insets = useSafeAreaInsets()
  const { width, fontScale } = useWindowDimensions()
  const listMode = width - insets.left - insets.right < 400 || fontScale > 1.3
  const today = useMemo(() => todayYmd(), [])
  const initial = parseYmd(selectedYmd)
  const now = new Date()
  const [viewYear, setViewYear] = useState(initial?.year ?? now.getFullYear())
  const [viewMonth, setViewMonth] = useState(initial?.month ?? now.getMonth())
  const [draft, setDraft] = useState(selectedYmd)
  useEffect(() => {
    if (!visible) return
    const selected = parseYmd(selectedYmd)
    const current = new Date()
    setDraft(selectedYmd)
    setViewYear(selected?.year ?? current.getFullYear())
    setViewMonth(selected?.month ?? current.getMonth())
  }, [visible, selectedYmd])

  const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate()
  const leadingBlanks = new Date(viewYear, viewMonth, 1).getDay()

  const canGoPrev = viewYear > now.getFullYear() || (viewYear === now.getFullYear() && viewMonth > now.getMonth())

  const goPrev = () => {
    if (!canGoPrev) return
    if (viewMonth === 0) {
      setViewYear(viewYear - 1)
      setViewMonth(11)
    } else {
      setViewMonth(viewMonth - 1)
    }
  }

  const goNext = () => {
    if (viewMonth === 11) {
      setViewYear(viewYear + 1)
      setViewMonth(0)
    } else {
      setViewMonth(viewMonth + 1)
    }
  }

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <View style={[styles.overlay, { paddingTop: spacing.md + insets.top, paddingLeft: insets.left, paddingRight: insets.right }]}>
      <Pressable style={styles.backdrop} onPress={onClose} accessible={false} importantForAccessibility="no" />
      <View style={[styles.sheet, { paddingBottom: spacing.lg + insets.bottom }]}>
        <ScrollView style={styles.scroll} keyboardShouldPersistTaps="handled">
        <View style={styles.grabber} />
        <View style={styles.sheetHeader}>
          <Text style={styles.sheetTitle}>Select Date</Text>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Close date picker"
            onPress={onClose}
            style={styles.closeHit}>
            <Ionicons name="close" size={24} color={textPrimary} />
          </Pressable>
        </View>
        <View style={styles.monthRow}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Previous month"
            onPress={goPrev}
            disabled={!canGoPrev}
            accessibilityState={{ disabled: !canGoPrev }}
            style={[styles.monthHit, !canGoPrev && styles.monthHitDisabled]}>
            <Ionicons name="chevron-back" size={22} color={canGoPrev ? textPrimary : border} />
          </Pressable>
          <Text style={styles.monthLabel}>
            {MONTH_NAMES[viewMonth]} {viewYear}
          </Text>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Next month"
            onPress={goNext}
            style={styles.monthHit}>
            <Ionicons name="chevron-forward" size={22} color={textPrimary} />
          </Pressable>
        </View>
        {!listMode && <View style={styles.weekRow}>
          {WEEKDAYS.map((day) => (
            <Text key={day} style={styles.weekLabel}>{day}</Text>
          ))}
        </View>}
        <View style={listMode ? styles.dayList : styles.grid}>
          {!listMode && Array.from({ length: leadingBlanks }, (_, i) => (
            <View key={`blank-${i}`} style={styles.cell} />
          ))}
          {Array.from({ length: daysInMonth }, (_, i) => {
            const day = i + 1
            const ymd = toYmd(viewYear, viewMonth, day)
            const isSunday = new Date(viewYear, viewMonth, day).getDay() === 0
            const isPast = ymd < today
            const disabled = isSunday || isPast
            const selected = draft === ymd
            return (
              <View key={day} style={listMode ? styles.listCell : styles.cell}>
                <Pressable
                  accessibilityRole="button"
                  accessibilityLabel={`${MONTH_NAMES[viewMonth]} ${day}, ${viewYear}${isSunday ? ', closed on Sundays' : ''}`}
                  accessibilityState={{ disabled, selected }}
                  disabled={disabled}
                  onPress={() => setDraft(ymd)}
                  style={[styles.day, listMode && styles.listDay, selected && styles.daySelected]}>
                  <Text style={[styles.dayText, disabled && styles.dayTextDisabled, selected && styles.dayTextSelected]}>
                    {listMode ? `${WEEKDAYS[new Date(viewYear, viewMonth, day).getDay()]} · ${formatHumanDate(ymd)}` : day}
                  </Text>
                </Pressable>
              </View>
            )
          })}
        </View>
        <Text style={styles.note}>Barangay office is closed on Sundays.</Text>
        <View style={[styles.actions, listMode && styles.stackedActions]}>
          <Pressable
            accessibilityRole="button"
            onPress={onClose}
            accessibilityLabel="Cancel date selection"
            style={({ pressed }) => [styles.cancelBtn, listMode && styles.stackedButton, pressed && { opacity: 0.9 }]}>
            <Text style={styles.cancelText}>Cancel</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Confirm date"
            disabled={!draft}
            accessibilityState={{ disabled: !draft }}
            onPress={() => {
              if (draft) {
                onSelect(draft)
                onClose()
              }
            }}
            style={({ pressed }) => [styles.confirmBtn, listMode && styles.stackedButton, !draft && styles.confirmBtnDisabled, pressed && draft && { opacity: 0.9 }]}>
            <Text style={styles.confirmText}>Confirm Date</Text>
          </Pressable>
        </View>
        </ScrollView>
      </View>
      </View>
    </Modal>
  )
}

const styles = StyleSheet.create({
  overlay: { flex: 1, justifyContent: 'flex-end' },
  backdrop: { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(12, 32, 57, 0.5)' },
  scroll: { flexGrow: 0 },
  sheet: {
    backgroundColor: surface,
    borderTopLeftRadius: 24,
    borderTopRightRadius: 24,
    paddingHorizontal: 20,
    paddingTop: 8,
    width: '100%', maxWidth: 640, maxHeight: '100%', alignSelf: 'center',
  },
  grabber: { width: 44, height: 4, borderRadius: 2, backgroundColor: border, alignSelf: 'center', marginBottom: 8 },
  sheetHeader: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', minHeight: 48 },
  sheetTitle: { ...typography.heading, color: textPrimary, flex: 1 },
  closeHit: { width: 48, height: 48, alignItems: 'center', justifyContent: 'center' },
  monthRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 4 },
  monthHit: { width: 48, height: 48, alignItems: 'center', justifyContent: 'center' },
  monthHitDisabled: { opacity: 0.5 },
  monthLabel: { ...typography.button, color: textPrimary, flex: 1, textAlign: 'center' },
  weekRow: { flexDirection: 'row', marginTop: 8 },
  weekLabel: { flex: 1, textAlign: 'center', color: textSecondary, fontSize: 12, fontWeight: '700' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', marginTop: 4 },
  cell: { width: '14.28%', alignItems: 'center', justifyContent: 'center', paddingVertical: 2 },
  day: { width: touchTarget, minHeight: touchTarget, borderRadius: radius.md, paddingVertical: spacing.sm, alignItems: 'center', justifyContent: 'center' },
  dayList: { gap: spacing.sm, marginTop: spacing.md },
  listCell: { width: '100%' },
  listDay: { width: '100%', padding: spacing.md, borderWidth: 1, borderColor: border },
  daySelected: { backgroundColor: primary },
  dayText: { ...typography.label, color: textPrimary },
  dayTextDisabled: { color: textSecondary },
  dayTextSelected: { color: '#FFFFFF', fontWeight: '800' },
  note: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.md },
  stackedActions: { flexDirection: 'column' },
  stackedButton: { flex: 0, width: '100%' },
  actions: { flexDirection: 'row', gap: 10, marginTop: 12 },
  cancelBtn: {
    flex: 1,
    minHeight: 52,
    borderRadius: 12,
    borderWidth: 1,
    borderColor: primary,
    backgroundColor: surface,
    alignItems: 'center',
    justifyContent: 'center',
  },
  cancelText: { ...typography.button, color: primary, textAlign: 'center' },
  confirmBtn: {
    flex: 2,
    minHeight: 52,
    borderRadius: 12,
    backgroundColor: primary,
    alignItems: 'center',
    justifyContent: 'center',
  },
  confirmBtnDisabled: { opacity: 0.5 },
  confirmText: { ...typography.button, color: '#FFFFFF', textAlign: 'center' },
})
