import { Platform, StyleSheet } from 'react-native';

import { border, danger, muted, onPrimary, primary, surface, textPrimary, textSecondary } from '@/src/theme/colors';
import { radius, spacing, touchTarget } from '@/src/theme/spacing';
import { typography } from '@/src/theme/typography';

export const authStyles = StyleSheet.create({
  formCard: {
    backgroundColor: surface,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: border,
    padding: spacing.lg,
  },
  inputGroup: {
    marginBottom: spacing.sm,
  },
  inputLabel: {
    color: textSecondary,
    ...typography.label,
    marginBottom: spacing.xs,
  },
  inputRow: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: surface,
    borderWidth: 1,
    borderColor: border,
    borderRadius: 12,
    minHeight: touchTarget + spacing.xs,
    paddingHorizontal: spacing.md,
    gap: spacing.sm,
  },
  inputFocused: {
    borderColor: primary,
  },
  inputError: {
    borderColor: danger,
  },
  textInput: {
    flex: 1,
    minWidth: 0,
    minHeight: touchTarget,
    color: textPrimary,
    ...typography.body,
    paddingVertical: Platform.select({ ios: 12, default: 9 }),
  },
  errorText: {
    marginTop: spacing.xs,
    color: danger,
    ...typography.bodySmall,
  },
  submitButton: {
    marginTop: spacing.md,
    borderRadius: 12,
    minHeight: touchTarget + spacing.xs,
    minWidth: touchTarget,
    padding: spacing.md,
    backgroundColor: primary,
    alignItems: 'center',
    justifyContent: 'center',
  },
  submitButtonDisabled: {
    opacity: 0.55,
  },
  submitButtonText: {
    color: onPrimary,
    ...typography.button,
    textAlign: 'center',
    flexShrink: 1,
  },
  helperText: {
    color: muted,
    ...typography.bodySmall,
  },
});
