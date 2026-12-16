import { useState } from 'react'
import { StyleSheet, Text, TextInput, type TextInputProps } from 'react-native'

import { border, danger, primary, surface, textPrimary, textSecondary } from '@/src/theme/colors'
import { radius, spacing, touchTarget } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'

type Props = TextInputProps & {
  label: string
  error?: string
  hint?: string
}

export function FormField({ label, error, hint, onFocus, onBlur, style, ...props }: Props) {
  const [focused, setFocused] = useState(false)
  return (
    <>
      <Text style={styles.label}>{label}</Text>
      <TextInput
        {...props}
        accessibilityLabel={props.accessibilityLabel ?? label}
        accessibilityHint={props.accessibilityHint ?? error ?? hint}
        onFocus={(event) => { setFocused(true); onFocus?.(event) }}
        onBlur={(event) => { setFocused(false); onBlur?.(event) }}
        placeholderTextColor={textSecondary}
        style={[styles.input, focused && styles.focused, error && styles.error, style]}
      />
      {error ? <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={styles.errorText}>{error}</Text> : null}
      {!error && hint ? <Text style={styles.hint}>{hint}</Text> : null}
    </>
  )
}

const styles = StyleSheet.create({
  label: { ...typography.label, color: textSecondary, marginBottom: spacing.xs, marginTop: spacing.sm },
  input: {
    minHeight: touchTarget + 4,
    borderWidth: 1,
    borderColor: border,
    borderRadius: radius.md,
    backgroundColor: surface,
    color: textPrimary,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.md,
    ...typography.body,
  },
  focused: { borderColor: primary },
  error: { borderColor: danger },
  errorText: { ...typography.bodySmall, color: danger, marginTop: spacing.xs },
  hint: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.xs },
})
