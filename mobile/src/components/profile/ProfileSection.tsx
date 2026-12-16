import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps, ReactNode } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';

import { Card } from '@/src/components/Card';
import { border, primary, primarySoft, textPrimary, textSecondary } from '@/src/theme/colors';
import { radius, spacing, touchTarget } from '@/src/theme/spacing';
import { typography } from '@/src/theme/typography';

type Props = {
  title: string;
  subtitle: string;
  icon: ComponentProps<typeof Ionicons>['name'];
  expanded: boolean;
  onToggle: () => void;
  children: ReactNode;
};

/** Collapsed sections unmount their content, including personal information. */
export function ProfileSection({ title, subtitle, icon, expanded, onToggle, children }: Props) {
  return (
    <Card style={styles.card}>
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={title}
        accessibilityHint={expanded ? 'Hide this section.' : 'Show this section.'}
        accessibilityState={{ expanded }}
        onPress={onToggle}
        style={({ pressed }) => [styles.header, pressed && styles.pressed]}>
        <View style={styles.icon}><Ionicons name={icon} size={22} color={primary} /></View>
        <View style={styles.copy}>
          <Text style={styles.title}>{title}</Text>
          <Text style={styles.subtitle}>{subtitle}</Text>
        </View>
        <Ionicons name={expanded ? 'chevron-up' : 'chevron-down'} size={22} color={textSecondary} />
      </Pressable>
      {expanded ? <View style={styles.content}>{children}</View> : null}
    </Card>
  );
}

const styles = StyleSheet.create({
  card: { padding: 0, marginTop: spacing.md, shadowOpacity: 0.05, elevation: 1 },
  header: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.lg, minHeight: 80, minWidth: touchTarget },
  icon: { width: 40, height: 40, borderRadius: radius.md, backgroundColor: primarySoft, alignItems: 'center', justifyContent: 'center' },
  copy: { flex: 1, minWidth: 0 },
  title: { ...typography.button, color: textPrimary },
  subtitle: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.xs },
  content: { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: border, padding: spacing.lg },
  pressed: { opacity: 0.8 },
});
