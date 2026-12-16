/**
 * OROCONNECT — shared StyleSheet tokens for dark theme screens.
 */

import { Platform, StyleSheet } from 'react-native';
import { radius, spacing, touchTarget } from './spacing';
import { cardContent } from './surfaces';
import { typography } from './typography';

import {
  background,
  border,
  danger,
  info,
  muted,
  onPrimary,
  primary,
  primaryDark,
  success,
  surface,
  textPrimary,
  textSecondary,
  warning,
} from '@/src/theme/colors';

export const globalStyles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: background,
    paddingHorizontal: 16,
    paddingVertical: 12,
  },
  /** Use as ScrollView `contentContainerStyle` — no flex, so long forms scroll correctly. */
  scrollContent: {
    paddingHorizontal: 16,
    paddingVertical: 12,
    paddingBottom: 32,
  },
  containerCentered: {
    flex: 1,
    backgroundColor: background,
    justifyContent: 'center',
    alignItems: 'center',
    padding: 24,
  },
  card: {
    ...cardContent,
    marginBottom: spacing.md,
  },
  title: {
    ...typography.title,
    color: textPrimary,
  },
  subtitle: {
    ...typography.bodySmall,
    color: textSecondary,
    marginTop: 4,
    lineHeight: 20,
  },
  screenTitle: {
    fontSize: 18,
    fontWeight: '700',
    color: textPrimary,
  },
  label: {
    ...typography.label,
    color: textSecondary,
    marginBottom: 6,
    marginTop: 8,
  },
  hint: {
    fontSize: 12,
    color: muted,
    marginBottom: 8,
  },
  buttonPrimary: {
    minWidth: touchTarget,
    minHeight: touchTarget,
    backgroundColor: primary,
    borderRadius: radius.md,
    paddingVertical: Platform.select({ ios: 14, default: 12 }),
    paddingHorizontal: 20,
    alignItems: 'center',
    justifyContent: 'center',
  },
  buttonPrimaryText: {
    ...typography.button,
    color: onPrimary,
    fontSize: 16,
    fontWeight: '700',
  },
  buttonPrimaryDisabled: {
    opacity: 0.5,
  },
  buttonOutline: {
    minWidth: touchTarget,
    minHeight: touchTarget,
    backgroundColor: surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: primary,
    paddingVertical: Platform.select({ ios: 14, default: 12 }),
    paddingHorizontal: 20,
    alignItems: 'center',
    justifyContent: 'center',
  },
  buttonOutlineText: {
    color: primaryDark,
    fontSize: 16,
    fontWeight: '600',
  },
  input: {
    minHeight: touchTarget,
    backgroundColor: surface,
    borderWidth: 1,
    borderColor: border,
    borderRadius: radius.md,
    paddingHorizontal: 16,
    paddingVertical: Platform.select({ ios: 12, default: 10 }),
    fontSize: 16,
    color: textPrimary,
  },
  inputMultiline: {
    minHeight: 100,
    textAlignVertical: 'top',
  },
  loadingRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    marginTop: 10,
  },
  loadingText: {
    color: textSecondary,
    fontSize: 15,
  },
});

export type StatusBadgeVariant = 'default' | 'success' | 'warning' | 'info' | 'danger';

const statusBadgeVariantColors: Record<StatusBadgeVariant, { bg: string; text: string }> = {
  default: { bg: '#EEF2F6', text: textSecondary },
  success: { bg: '#E4F5EC', text: success },
  warning: { bg: '#FFF1DD', text: warning },
  info: { bg: '#E6F0FF', text: info },
  danger: { bg: '#FDE9E9', text: danger },
};

/**
 * Map API status string to badge colors (case-insensitive).
 */
export function getStatusBadgeVariant(status: string): StatusBadgeVariant {
  const s = String(status).toLowerCase().trim();
  if (s === 'pending' || s === 'received' || s === 'under_review') return 'warning';
  if (s === 'processing' || s === 'review' || s === 'in_progress') return 'info';
  if (s === 'ready' || s === 'approved' || s === 'resolved' || s === 'completed' || s === 'ready_for_pickup' || s === 'released') return 'success';
  if (s === 'open' || s === 'rejected' || s === 'cancelled' || s === 'failed') return 'danger';
  return 'default';
}

export function getStatusBadgeColors(variant: StatusBadgeVariant) {
  return statusBadgeVariantColors[variant];
}

export const statusBadgeBase = {
  paddingHorizontal: 10,
  paddingVertical: 4,
  borderRadius: 999,
  overflow: 'hidden' as const,
  alignSelf: 'flex-start' as const,
};
