import { border, primary, primarySoft, successSoft, surface, textPrimary, textSecondary } from './colors'
import { radius, spacing, touchTarget } from './spacing'
import { typography } from './typography'

/** Shared presentation only: screens continue to own validation and business rules. */
export const formStyles = {
  heading: { ...typography.heading, color: textPrimary, marginTop: spacing.lg, marginBottom: spacing.sm },
  label: { ...typography.label, color: textSecondary, marginTop: spacing.md, marginBottom: spacing.sm },
  helper: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.xs },
  value: { ...typography.body, color: textPrimary, marginTop: spacing.xs },
  reviewLabel: { ...typography.label, color: textSecondary, marginTop: spacing.md },
  selector: { minHeight: touchTarget + spacing.xs, minWidth: touchTarget, borderWidth: 1, borderColor: border, borderRadius: radius.md, backgroundColor: surface, padding: spacing.md },
  selected: { borderColor: primary, backgroundColor: primarySoft },
  secondaryButton: { minHeight: touchTarget + spacing.xs, minWidth: touchTarget, maxWidth: '100%' as const, borderWidth: 1, borderColor: primary, borderRadius: radius.md, padding: spacing.md, backgroundColor: surface, alignItems: 'center' as const, justifyContent: 'center' as const, marginTop: spacing.md },
  secondaryText: { ...typography.button, color: primary, textAlign: 'center' as const, flexShrink: 1 },
  primarySpacing: { marginTop: spacing.xl },
  reviewHeading: { ...typography.heading, color: textPrimary, textAlign: 'center' as const },
  reviewIntro: { ...typography.bodySmall, color: textSecondary, textAlign: 'center' as const, marginTop: spacing.sm, marginBottom: spacing.lg },
  successCard: { alignItems: 'center' as const, marginTop: spacing.lg, shadowOpacity: 0.05, elevation: 1 },
  successIcon: { width: 72, height: 72, borderRadius: 36, backgroundColor: successSoft, alignItems: 'center' as const, justifyContent: 'center' as const },
} as const
