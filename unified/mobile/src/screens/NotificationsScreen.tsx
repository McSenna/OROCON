import { Ionicons } from '@expo/vector-icons';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { ActivityIndicator, RefreshControl, StyleSheet, Text, View } from 'react-native';

import { AppHeader } from '@/src/components/AppHeader';
import { Card } from '@/src/components/Card';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import { ServiceScreenShell } from '@/src/components/services/ServiceScreenShell';
import { useResidentNotifications } from '@/src/hooks/useResidentNotifications';
import type { AuthenticatedStackParamList } from '@/src/navigation/types';
import { primary, textPrimary, textSecondary } from '@/src/theme/colors';
import { spacing } from '@/src/theme/spacing';
import { typography } from '@/src/theme/typography';
import { notificationWhen, RESIDENT_NOTIFICATION_LIMIT } from '@/src/utils/residentNotifications';

type Props = NativeStackScreenProps<AuthenticatedStackParamList, 'Notifications'>;

export function NotificationsScreen({ navigation }: Props) {
  const { rows, status, refresh } = useResidentNotifications();
  return (
    <ServiceScreenShell hideTabBar refreshControl={
      <RefreshControl refreshing={status === 'loading'} onRefresh={refresh} tintColor={primary} />
    }>
      <AppHeader title="Notifications" subtitle="Your latest barangay updates." onBack={() => navigation.goBack()} />
      {status === 'loading' ? (
        <Card style={styles.state}>
          <ActivityIndicator color={primary} accessibilityLabel="Loading notifications" />
          <Text style={styles.description}>Loading notifications…</Text>
        </Card>
      ) : status === 'error' ? (
        <Card style={styles.state}>
          <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={styles.title}>Notifications could not be loaded</Text>
          <Text style={styles.description}>Check your connection and try again.</Text>
          <PrimaryButton label="Retry notifications" onPress={refresh} />
        </Card>
      ) : rows.length === 0 ? (
        <Card style={styles.state}>
          <Ionicons name="notifications-outline" size={28} color={primary} accessible={false} />
          <Text style={styles.title}>No notifications yet</Text>
          <Text style={styles.description}>Updates sent to your account will appear here.</Text>
        </Card>
      ) : (
        <View style={styles.list}>
          {rows.map(row => (
            <Card key={row.id}>
              <View style={styles.cardHeading}>
                <Ionicons name="notifications-outline" size={22} color={primary} accessible={false} />
                <Text accessibilityRole="header" style={[styles.title, styles.headingCopy]}>{row.title}</Text>
              </View>
              <Text style={styles.description}>{row.message}</Text>
              <Text style={styles.date}>{notificationWhen(row.created_at)}</Text>
            </Card>
          ))}
        </View>
      )}
      <Text style={styles.caption}>Shows up to {RESIDENT_NOTIFICATION_LIMIT} recent notifications, newest first. Read status is not available.</Text>
    </ServiceScreenShell>
  );
}

const styles = StyleSheet.create({
  list: { gap: spacing.md, marginTop: spacing.lg },
  state: { marginTop: spacing.lg, gap: spacing.md },
  cardHeading: { flexDirection: 'row', alignItems: 'flex-start', gap: spacing.sm },
  headingCopy: { flex: 1, minWidth: 0 },
  title: { ...typography.heading, color: textPrimary },
  description: { ...typography.body, color: textSecondary, marginTop: spacing.sm },
  date: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.md },
  caption: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.lg },
});
