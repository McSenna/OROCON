import type { ReactNode } from 'react';
import { StyleSheet, Text, View } from 'react-native';

import { border, primary, surface } from '@/src/theme/colors';
import { globalStyles } from '@/src/theme/styles';

type Props = {
  title: string;
  subtitle?: string;
  right?: ReactNode;
};

export function ScreenHeader({ title, subtitle, right }: Props) {
  return (
    <View style={styles.hero}>
      <View style={styles.row}>
        <View style={styles.textBlock}>
          <Text style={globalStyles.title}>{title}</Text>
          {subtitle ? <Text style={globalStyles.subtitle}>{subtitle}</Text> : null}
        </View>
        {right ? <View style={styles.right}>{right}</View> : null}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  hero: {
    backgroundColor: surface,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: border,
    paddingVertical: 18,
    paddingHorizontal: 16,
    marginBottom: 14,
    borderLeftWidth: 4,
    borderLeftColor: primary,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: 12,
  },
  textBlock: {
    flex: 1,
    minWidth: 0,
  },
  right: {
    justifyContent: 'center',
    paddingTop: 2,
  },
});
