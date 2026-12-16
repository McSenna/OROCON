import { StyleSheet, Text, View } from 'react-native';

import {
  getStatusBadgeColors,
  getStatusBadgeVariant,
  statusBadgeBase,
} from '@/src/theme/styles';
import { typography } from '@/src/theme/typography';
import { radius, spacing } from '@/src/theme/spacing';

type Props = {
  status: string;
  /** Request layouts let long statuses and enlarged text wrap without truncation. */
  wrap?: boolean;
};

export function StatusBadge({ status, wrap = false }: Props) {
  const variant = getStatusBadgeVariant(status);
  const { bg, text } = getStatusBadgeColors(variant);
  const normalized = String(status).toLowerCase().trim();
  const labels: Record<string, string> = {
    ready_for_release: 'Ready for Release',
    ready_for_pickup: 'Ready for Pickup',
    released: 'Released',
  };
  const label = labels[normalized] ?? String(status).replace(/_/g, ' ');

  return (
    <View style={[statusBadgeBase, wrap && styles.wrapping, { backgroundColor: bg }]}>
      <Text style={[styles.text, wrap && typography.label, { color: text }]} numberOfLines={wrap ? undefined : 1}>
        {label}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  wrapping: { maxWidth: '100%', flexShrink: 1, borderRadius: radius.sm, paddingHorizontal: spacing.md, paddingVertical: spacing.sm },
  text: {
    fontSize: 11,
    fontWeight: '700',
    textTransform: 'capitalize',
  },
});
