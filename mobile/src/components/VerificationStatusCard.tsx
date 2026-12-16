/**
 * OROCONNECT — resident verification lifecycle status (governance workflow).
 */

import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';

import { Card } from '@/src/components/Card';
import { accent, background, border, danger, dangerSoft, primarySoft, success, successSoft, surface, textPrimary, textSecondary, warning, warningSoft } from '@/src/theme/colors';
import { radius, spacing, touchTarget } from '@/src/theme/spacing';
import { cardSurface } from '@/src/theme/surfaces';
import { typography } from '@/src/theme/typography';
import type { VerificationStatus } from '@/src/types/user';
import { verificationPresentation } from '@/src/utils/verificationPresentation';

export type ResidentVerificationStatus = VerificationStatus;

type Props = {
  status: ResidentVerificationStatus;
  identityAssurance?: string;
  updatedAt?: string | null;
  notes?: string | null;
  onRetry?: () => void;
  compact?: boolean;
  /** Optional Home-dashboard tap target (e.g. open VerificationCenter). */
  onPress?: () => void;
};

type IonIconName = ComponentProps<typeof Ionicons>['name'];

const tones: Record<'success' | 'warning' | 'danger' | 'info', { color: string; tint: string; icon: IonIconName }> = {
  success: { color: success, tint: successSoft, icon: 'shield-checkmark' },
  warning: { color: warning, tint: warningSoft, icon: 'time-outline' },
  danger: { color: danger, tint: dangerSoft, icon: 'alert-circle-outline' },
  info: { color: accent, tint: primarySoft, icon: 'person-outline' },
};

function formatWhen(iso?: string | null): string | null {
  if (!iso) return null;
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return null;
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(d);
}

export function VerificationStatusCard({ status, identityAssurance, updatedAt, notes, onRetry, compact, onPress }: Props) {
  const presentation = verificationPresentation(status, identityAssurance);
  const meta = { ...presentation, ...tones[presentation.tone] };
  const when = formatWhen(updatedAt);

  if (compact) {
    const home = meta;
    return (
      <Pressable
        accessibilityRole={onPress || onRetry ? 'button' : undefined}
        accessibilityLabel={`${home.label}. ${home.subtitle}${onPress || onRetry ? ' Open verification center.' : ''}`}
        disabled={!onPress && !onRetry}
        onPress={onPress ?? onRetry}
        style={({ pressed }) => [styles.homeCard, pressed && { opacity: 0.92 }]}>
        <View style={[styles.homeIcon, { backgroundColor: home.tint }]}>
          <Ionicons name={home.icon} size={24} color={home.color} />
        </View>
        <View style={styles.homeBody}>
          <Text style={styles.homeLabel}>{home.label}</Text>
          <Text style={styles.homeSubtitle}>{home.subtitle}</Text>
          {when ? (
            <Text style={styles.homeWhen}>Last updated: {when}</Text>
          ) : null}
        </View>
        {onPress || onRetry ? <Ionicons name="chevron-forward" size={20} color={textSecondary} /> : null}
      </Pressable>
    );
  }

  const cardStyle = styles.card;

  return (
    <Card style={cardStyle}>
      <View style={styles.row}>
        <View style={[styles.iconWrap, { borderColor: meta.color }]}>
          <Ionicons name={meta.icon} size={22} color={meta.color} />
        </View>
        <View style={styles.body}>
          <Text style={[styles.label, { color: meta.color }]}>{meta.label}</Text>
          {!compact ? <Text style={styles.subtitle}>{meta.subtitle}</Text> : null}
        </View>
      </View>

      {when ? (
        <Text style={styles.metaLine}>
          <Text style={styles.metaKey}>Last updated: </Text>
          {when}
        </Text>
      ) : null}

      {notes ? (
        <View style={styles.notesBox}>
          <Text style={styles.notesTitle}>Review notes</Text>
          <Text style={styles.notesText}>{notes}</Text>
        </View>
      ) : null}

      {status === 'rejected' && onRetry ? (
        <Pressable
          accessibilityRole="button"
          onPress={onRetry}
          style={({ pressed }) => [styles.retryBtn, pressed && { opacity: 0.88 }]}>
          <Text style={styles.retryText}>Retry verification</Text>
        </Pressable>
      ) : null}

      {status === 'unverified' && onRetry ? (
        <Pressable
          accessibilityRole="button"
          onPress={onRetry}
          style={({ pressed }) => [styles.retryBtn, pressed && { opacity: 0.88 }]}>
          <Text style={styles.retryText}>Start verification</Text>
        </Pressable>
      ) : null}
    </Card>
  );
}

const styles = StyleSheet.create({
  homeCard: {
    ...cardSurface,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: spacing.lg,
    marginBottom: spacing.lg,
    minHeight: 88,
  },
  homeIcon: {
    width: 48,
    height: 48,
    borderRadius: 24,
    alignItems: 'center',
    justifyContent: 'center',
  },
  homeBody: { flex: 1, minWidth: 0 },
  homeLabel: { ...typography.button, color: textPrimary },
  homeSubtitle: { ...typography.bodySmall, marginTop: spacing.xs, color: textSecondary },
  homeWhen: { ...typography.caption, marginTop: spacing.xs, color: textSecondary },
  card: {
    marginBottom: 16,
    borderLeftWidth: 4,
    borderLeftColor: accent,
  },
  cardCompact: {
    marginBottom: 12,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 12,
  },
  iconWrap: {
    width: 44,
    height: 44,
    borderRadius: 22,
    borderWidth: 2,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: surface,
  },
  body: {
    flex: 1,
    minWidth: 0,
  },
  label: {
    ...typography.button,
  },
  subtitle: {
    marginTop: 6,
    fontSize: 13,
    lineHeight: 18,
    color: textSecondary,
  },
  metaLine: {
    marginTop: 12,
    fontSize: 12,
    color: textSecondary,
  },
  metaKey: {
    fontWeight: '700',
    color: textPrimary,
  },
  notesBox: {
    marginTop: 12,
    padding: 10,
    borderRadius: 10,
    borderWidth: 1,
    borderColor: border,
    backgroundColor: background,
  },
  notesTitle: {
    fontSize: 11,
    fontWeight: '700',
    color: textSecondary,
    textTransform: 'uppercase',
    letterSpacing: 0.5,
    marginBottom: 4,
  },
  notesText: {
    fontSize: 13,
    color: textPrimary,
    lineHeight: 18,
  },
  retryBtn: {
    minWidth: touchTarget,
    minHeight: touchTarget,
    justifyContent: 'center',
    marginTop: 14,
    alignSelf: 'flex-start',
    paddingVertical: 10,
    paddingHorizontal: 16,
    borderRadius: radius.md,
    backgroundColor: accent,
  },
  retryText: {
    fontSize: 14,
    fontWeight: '800',
    color: '#FFFFFF',
  },
});
