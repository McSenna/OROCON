import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps } from 'react';
import { Pressable, StyleSheet, Text, View, type ViewStyle } from 'react-native';

import { border, primary, surface, textPrimary } from '@/src/theme/colors';

type IconName = ComponentProps<typeof Ionicons>['name'];

type Props = {
  icon: IconName;
  label: string;
  onPress: () => void;
  /** Soft background tint (rgba string) */
  tint?: string;
  style?: ViewStyle;
};

export function ActionCard({ icon, label, onPress, tint = '#EAF2FF', style }: Props) {
  return (
    <Pressable
      onPress={onPress}
      style={({ pressed }) => [styles.wrap, { backgroundColor: tint }, pressed && styles.pressed, style]}>
      <View style={[styles.iconCircle, { borderColor: border }]}>
        <Ionicons name={icon} size={26} color={primary} />
      </View>
      <Text style={styles.label} numberOfLines={2}>
        {label}
      </Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  wrap: {
    flexGrow: 1,
    flexBasis: 0,
    minWidth: 96,
    borderRadius: 14,
    paddingVertical: 14,
    paddingHorizontal: 10,
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
  pressed: {
    opacity: 0.88,
  },
  iconCircle: {
    width: 52,
    height: 52,
    borderRadius: 26,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: surface,
  },
  label: {
    fontSize: 12,
    fontWeight: '600',
    color: textPrimary,
    textAlign: 'center',
    lineHeight: 16,
  },
});
