import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps } from 'react';
import { StyleSheet, Text, View } from 'react-native';

import { muted, textSecondary } from '@/src/theme/colors';

type IconName = ComponentProps<typeof Ionicons>['name'];

type Props = {
  icon?: IconName;
  message?: string;
};

export function EmptyState({ icon = 'folder-open-outline', message = 'No records yet' }: Props) {
  return (
    <View style={styles.wrap}>
      <Ionicons name={icon} size={48} color={muted} />
      <Text style={styles.text}>{message}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: {
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 40,
    paddingHorizontal: 24,
  },
  text: {
    marginTop: 12,
    fontSize: 15,
    color: textSecondary,
    textAlign: 'center',
  },
});
