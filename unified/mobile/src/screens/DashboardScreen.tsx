/**
 * OROCONNECT — resident Home dashboard: navy hero header, verification status,
 * quick services, overview, announcements, and recent notifications.
 *
 * All content is real API/auth data — no mock resident names, counts, or badges.
 */

import { Ionicons } from '@expo/vector-icons';
import type { BottomTabScreenProps } from '@react-navigation/bottom-tabs';
import type { CompositeScreenProps } from '@react-navigation/native';
import { useFocusEffect, useIsFocused } from '@react-navigation/native';
import { StatusBar } from 'expo-status-bar';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import type { ComponentProps } from 'react';
import { useCallback, useEffect, useState } from 'react';
import {
    ActivityIndicator,
    Alert,
    Pressable,
    RefreshControl,
    ScrollView,
    StyleSheet,
    Text,
    View,
    useWindowDimensions,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { VerificationStatusCard } from '@/src/components/VerificationStatusCard';
import { OroBotFloatingButton } from '@/src/features/orobot/OroBotFloatingButton';
import type { ResidentVerificationStatus } from '@/src/components/VerificationStatusCard';
import { ProfilePhotoImage } from '@/src/components/profile/ProfilePhotoImage';
import { ErrorState } from '@/src/components/ui/ErrorState';
import { OfflineBanner } from '@/src/components/ui/OfflineBanner';
import { SkeletonCard } from '@/src/components/ui/SkeletonCard';
import { useAuth } from '@/src/context/AuthContext';
import { useCachedApi } from '@/src/hooks/useCachedApi';
import { useRefreshVerification } from '@/src/hooks/useRefreshVerification';
import { useResidentNotifications } from '@/src/hooks/useResidentNotifications';
import { useVerificationAccess } from '@/src/hooks/useVerificationAccess';
import { homeLayout, TAB_BAR_SCROLL_PADDING } from '@/src/navigation/layout';
import type { AuthenticatedStackParamList, ResidentTabParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { background, border, danger, dangerSoft, gold, heroSecondary, navy, onNavy, primary, primarySoft, success, successSoft, textPrimary, textSecondary, warning, warningSoft } from '@/src/theme/colors';
import { radius, spacing, touchTarget } from '@/src/theme/spacing';
import { cardSurface } from '@/src/theme/surfaces';
import { typography } from '@/src/theme/typography';
import { loadDashboardStats, validateDashboardStats, type DashboardStats } from '@/src/utils/dashboardStats';
import { dashboardFeedState } from '@/src/utils/dashboardFeed';
import { notificationWhen } from '@/src/utils/residentNotifications';

type Props = CompositeScreenProps<
  BottomTabScreenProps<ResidentTabParamList, 'DashboardTab'>,
  NativeStackScreenProps<AuthenticatedStackParamList>
>;

type Announcement = { id: number; title: string; message: string; updated_at?: string };

const NAVY = navy;
const GOLD = gold;
const HERO_SUB = heroSecondary;

function greetingLabel(): string {
  const h = new Date().getHours();
  if (h < 12) return 'Good morning';
  if (h < 17) return 'Good afternoon';
  return 'Good evening';
}

/**
 * Display value derived from the authenticated account's stored full name
 * (backend `users.name`). Supports compound first names (e.g. "Mary Jane").
 */
function greetingFirstName(fullName: string): string {
  const parts = fullName.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return 'Resident';
  if (parts.length <= 2) return parts.join(' ');
  return `${parts[0]} ${parts[1]}`;
}

function initialsFromName(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return '?';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

function formatWhen(iso?: string): string | null {
  if (!iso) return null;
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return null;
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(d);
}

export function DashboardScreen({ navigation }: Props) {
  const isFocused = useIsFocused();
  const { user } = useAuth();
  const insets = useSafeAreaInsets();
  const { width, fontScale } = useWindowDimensions();
  const layout = homeLayout(width - insets.left - insets.right, fontScale);
  const userId = user?.id;
  const refreshVerification = useRefreshVerification(userId);
  const { canRequestDocuments, canRequestAppointments, canFileComplaints, gateMessage, isPending } = useVerificationAccess();
  const [announcements, setAnnouncements] = useState<Announcement[]>([]);
  const [announcementsLoading, setAnnouncementsLoading] = useState(true);
  const [announcementsFailed, setAnnouncementsFailed] = useState(false);
  const [announcementsReload, setAnnouncementsReload] = useState(0);
  const residentNotifications = useResidentNotifications();
  const notifications = residentNotifications.rows.slice(0, 3);
  const announcementFeed = dashboardFeedState(announcementsLoading, announcementsFailed, announcements);
  const notificationFeed = dashboardFeedState(residentNotifications.status === 'loading', residentNotifications.status === 'error', notifications);

  useEffect(() => {
    let active = true;
    setAnnouncementsLoading(true);
    setAnnouncementsFailed(false);
    api.get<{ success: boolean; data?: { announcements?: Announcement[] } }>('/announcements')
      .then((response) => {
        if (!response.data.success || !Array.isArray(response.data.data?.announcements)) throw new Error('Invalid announcement response.');
        if (active) setAnnouncements(response.data.data.announcements);
      })
      .catch(() => {
        if (active) { setAnnouncements([]); setAnnouncementsFailed(true); }
      })
      .finally(() => {
        if (active) setAnnouncementsLoading(false);
      });
    return () => { active = false; };
  }, [announcementsReload]);

  const loadStats = useCallback(async (signal?: AbortSignal): Promise<DashboardStats> => {
    if (!userId) throw new Error('Sign in to view dashboard statistics.');
    await refreshVerification();
    return loadDashboardStats(userId, (url, options) => api.get(url, options), signal);
  }, [userId, refreshVerification]);

  const cached = useCachedApi(`dashboard:${userId ?? 'anon'}`, loadStats, validateDashboardStats);
  const refreshStats = cached.refresh;
  const stats = cached.data;

  useFocusEffect(
    useCallback(() => {
      void refreshStats();
    }, [refreshStats])
  );

  const onRefresh = () => {
    void cached.refresh();
    residentNotifications.refresh();
  };

  const storedName = user?.name?.trim() || 'Resident';
  const firstName = greetingFirstName(storedName);
  const goVerificationCenter = () => navigation.navigate('ProfileTab', { screen: 'VerificationCenter' });
  const openNotifications = () => navigation.navigate('Notifications');

  return (
    <View style={styles.root}>
      {isFocused ? <StatusBar style="light" /> : null}
      <ScrollView
        style={[styles.scroll, { marginLeft: insets.left, marginRight: insets.right }]}
        contentContainerStyle={[styles.scrollContent, { paddingBottom: TAB_BAR_SCROLL_PADDING + insets.bottom }]}
        refreshControl={
          <RefreshControl refreshing={cached.refreshing} onRefresh={onRefresh} tintColor={primary} />
        }
        keyboardShouldPersistTaps="handled">
        {/* Navy civic hero. Top inset keeps content below the Android status bar. */}
        <View style={[styles.hero, { paddingTop: insets.top + 10 }]}>
          <View style={[styles.heroTopRow, layout.stackedHeader && styles.stackedHeader]}>
            <View style={styles.brand}>
              <Text style={styles.brandName}>
                <Text style={styles.brandGold}>Oro</Text>Connect
              </Text>
              <Text style={styles.brandSub}>BARANGAY 34 ORO SITE</Text>
            </View>
            <View style={styles.heroActions}>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel="Open notifications"
                onPress={openNotifications}
                style={({ pressed }) => [styles.bellHit, pressed && { opacity: 0.7 }]}>
                <Ionicons name="notifications-outline" size={23} color="#FFFFFF" />
              </Pressable>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel="Open profile"
                onPress={() => navigation.navigate('ProfileTab', { screen: 'Profile' })}
                style={({ pressed }) => [styles.avatar, pressed && { opacity: 0.85 }]}>
                <ProfilePhotoImage
                  userId={user?.id ?? 0}
                  photoPath={user?.profile_photo}
                  size={40}
                  fallback={<Text style={styles.avatarText}>{initialsFromName(storedName)}</Text>}
                />
              </Pressable>
            </View>
          </View>
          <View style={styles.greetingBlock}>
            <Text style={styles.greetingSmall}>{greetingLabel()},</Text>
            <Text style={styles.greetingName}>{firstName}!</Text>
            <Text style={styles.greetingSub}>Barangay resident services at your fingertips.</Text>
          </View>
        </View>

        <View style={styles.body}>
          <OfflineBanner visible={cached.offline} />
          <OroBotFloatingButton onPress={() => navigation.navigate('ServiceAssistant')}/>
          {cached.error ? <ErrorState message={cached.error} onRetry={() => void cached.refresh()} /> : null}

          <VerificationStatusCard
            status={(user?.verification_status ?? 'unverified') as ResidentVerificationStatus}
            identityAssurance={user?.service_capabilities?.identity_assurance}
            updatedAt={user?.verification_updated_at}
            notes={undefined}
            onPress={goVerificationCenter}
            onRetry={goVerificationCenter}
            compact
          />

          {gateMessage ? (
            <View style={styles.gateBanner}>
              <Text style={styles.gateText}>{gateMessage}</Text>
              {isPending ? null : (
                <Pressable
                  accessibilityRole="button"
                  onPress={goVerificationCenter}
                  style={({ pressed }) => [styles.gateBtn, pressed && { opacity: 0.9 }]}>
                  <Text style={styles.gateBtnText}>View verification details</Text>
                </Pressable>
              )}
            </View>
          ) : null}

          <SectionHeader title="Quick Services" actionLabel="View All" onAction={() => navigation.navigate('ServicesTab')} />
          <View style={styles.quickGrid}>
            <QuickServiceCard
              fullWidth={layout.singleColumn}
              icon="document-text"
              tint={primarySoft}
              iconColor={primary}
              title="Request a Document"
              onPress={() =>
                canRequestDocuments
                  ? navigation.navigate('DocumentsTab', { screen: 'RequestDocument' })
                  : Alert.alert('Verification required', gateMessage ?? 'Complete verification first.')
              }
            />
            <QuickServiceCard
              fullWidth={layout.singleColumn}
              icon="calendar"
              tint={successSoft}
              iconColor={success}
              title="Book an Appointment"
              onPress={() =>
                canRequestAppointments
                  ? navigation.navigate('AppointmentsTab', { screen: 'Appointment' })
                  : Alert.alert('Verification required', gateMessage ?? 'Complete verification first.')
              }
            />
            <QuickServiceCard
              fullWidth={layout.singleColumn}
              icon="warning"
              tint={dangerSoft}
              iconColor={danger}
              title="File a Complaint"
              onPress={() => canFileComplaints
                ? navigation.navigate('ComplaintsTab', { screen: 'Complaint' })
                : Alert.alert('Verification required', gateMessage ?? 'Refresh your account status to confirm complaint access.')}
            />
            <QuickServiceCard
              fullWidth={layout.singleColumn}
              icon="clipboard-outline"
              tint={warningSoft}
              iconColor={warning}
              title="Track Requests"
              onPress={() => navigation.navigate('RequestsTab')}
            />
          </View>

          <SectionHeader title="Overview" actionLabel="View All" onAction={() => navigation.navigate('RequestsTab')} />
          {cached.loading && !cached.data ? <SkeletonCard lines={4} /> : null}
          <View style={styles.overviewRow}>
            <OverviewCard
              fullWidth={layout.singleOverview}
              icon="document-text"
              iconColor={primary}
              value={stats?.requests ?? null}
              loading={cached.loading}
              label="Documents"
              onPress={() => navigation.navigate('DocumentsTab', { screen: 'MyRequests' })}
            />
            <OverviewCard
              fullWidth={layout.singleOverview}
              icon="calendar"
              iconColor={success}
              value={stats?.appointments ?? null}
              loading={cached.loading}
              label="Appointments"
              onPress={() => navigation.navigate('AppointmentsTab', { screen: 'MyAppointments' })}
            />
            <OverviewCard
              fullWidth={layout.singleOverview}
              icon="time-outline"
              iconColor={warning}
              value={stats?.pending ?? null}
              loading={cached.loading}
              label="Pending"
              onPress={() => navigation.navigate('RequestsTab')}
            />
            <OverviewCard
              fullWidth={layout.singleOverview}
              icon="checkmark-circle"
              iconColor={textSecondary}
              value={stats?.complaints ?? null}
              loading={cached.loading}
              label="Complaints"
              onPress={() => navigation.navigate('ComplaintsTab', { screen: 'MyComplaints' })}
            />
          </View>

          <SectionHeader title="Announcements" />
          <View style={styles.listCard}>
            {announcementFeed.kind === 'loading' ? (
              <ActivityIndicator color={primary} style={styles.listLoader} />
            ) : announcementFeed.kind === 'error' ? (
              <Pressable accessibilityRole="button" onPress={() => setAnnouncementsReload((value) => value + 1)} style={styles.emptyRow}>
                <View style={styles.emptyCopy}>
                  <Text accessibilityRole="alert" style={styles.emptyTitle}>Announcements could not be loaded</Text>
                  <Text style={styles.emptySub}>Tap to retry.</Text>
                </View>
              </Pressable>
            ) : announcementFeed.kind === 'empty' ? (
              <View style={styles.emptyRow}>
                <View style={[styles.emptyIcon, { backgroundColor: primarySoft }]}>
                  <Ionicons name="megaphone-outline" size={22} color={primary} />
                </View>
                <View style={styles.emptyCopy}>
                  <Text style={styles.emptyTitle}>No active announcements</Text>
                  <Text style={styles.emptySub}>New barangay updates will appear here.</Text>
                </View>
              </View>
            ) : (
              announcements.slice(0, 3).map((announcement, index) => (
                <View key={announcement.id} style={[styles.itemRow, index === Math.min(announcements.length, 3) - 1 && styles.itemRowLast]}>
                  <View style={[styles.emptyIcon, { backgroundColor: primarySoft }]}>
                    <Ionicons name="megaphone-outline" size={20} color={primary} />
                  </View>
                  <View style={styles.itemCopy}>
                    <Text style={styles.itemTitle} numberOfLines={2}>{announcement.title}</Text>
                    <Text style={styles.itemSub} numberOfLines={3}>{announcement.message}</Text>
                    {formatWhen(announcement.updated_at) ? (
                      <Text style={styles.itemDate}>{formatWhen(announcement.updated_at)}</Text>
                    ) : null}
                  </View>
                </View>
              ))
            )}
          </View>

          <SectionHeader title="Recent Notifications" actionLabel="View all" onAction={openNotifications} />
          <View style={styles.listCard}>
            {notificationFeed.kind === 'loading' ? (
              <ActivityIndicator color={primary} style={styles.listLoader} />
            ) : notificationFeed.kind === 'error' ? (
              <Pressable accessibilityRole="button" accessibilityLabel="Retry recent notifications" onPress={residentNotifications.refresh} style={styles.emptyRow}>
                <View style={styles.emptyCopy}>
                  <Text accessibilityRole="alert" style={styles.emptyTitle}>Notifications could not be loaded</Text>
                  <Text style={styles.emptySub}>Tap to retry.</Text>
                </View>
              </Pressable>
            ) : notificationFeed.kind === 'empty' ? (
              <View style={styles.emptyRow}>
                <View style={[styles.emptyIcon, { backgroundColor: warningSoft }]}>
                  <Ionicons name="notifications-outline" size={22} color={warning} />
                </View>
                <View style={styles.emptyCopy}>
                  <Text style={styles.emptyTitle}>No notifications yet</Text>
                  <Text style={styles.emptySub}>Barangay updates will appear here.</Text>
                </View>
              </View>
            ) : (
              notifications.map((notification, index) => (
                <View key={notification.id} style={[styles.itemRow, index === notifications.length - 1 && styles.itemRowLast]}>
                  <View style={[styles.emptyIcon, { backgroundColor: warningSoft }]}>
                    <Ionicons name="notifications-outline" size={20} color={warning} />
                  </View>
                  <View style={styles.itemCopy}>
                    <Text style={styles.itemTitle} numberOfLines={2}>{notification.title}</Text>
                    <Text style={styles.itemSub} numberOfLines={3}>{notification.message}</Text>
                    <Text style={styles.itemDate}>{notificationWhen(notification.created_at)}</Text>
                  </View>
                </View>
              ))
            )}
          </View>
        </View>
      </ScrollView>
    </View>
  );
}

type IonIconName = ComponentProps<typeof Ionicons>['name'];

function SectionHeader({ title, actionLabel, onAction }: { title: string; actionLabel?: string; onAction?: () => void }) {
  return (
    <View style={styles.sectionRow}>
      <Text accessibilityRole="header" style={styles.sectionTitle}>{title}</Text>
      {actionLabel && onAction ? (
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={`${actionLabel} ${title}`}
          onPress={onAction}
          hitSlop={8}
          style={({ pressed }) => [styles.sectionAction, pressed && { opacity: 0.7 }]}>
          <Text style={styles.sectionActionText}>{actionLabel}</Text>
          <Ionicons name="chevron-forward" size={16} color={primary} />
        </Pressable>
      ) : null}
    </View>
  );
}

function QuickServiceCard({
  icon,
  tint,
  iconColor,
  title,
  onPress,
  fullWidth,
}: {
  icon: IonIconName;
  tint: string;
  iconColor: string;
  title: string;
  onPress: () => void;
  fullWidth: boolean;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={title}
      onPress={onPress}
      style={({ pressed }) => [styles.quickCard, fullWidth && styles.fullWidthCard, fullWidth && styles.horizontalCard, pressed && { opacity: 0.9 }]}>
      <View style={[styles.quickIcon, { backgroundColor: tint }]}>
        <Ionicons name={icon} size={24} color={iconColor} />
      </View>
      <Text style={[styles.quickTitle, fullWidth && styles.horizontalTitle]}>{title}</Text>
    </Pressable>
  );
}

function OverviewCard({
  icon,
  iconColor,
  value,
  loading,
  label,
  onPress,
  fullWidth,
}: {
  icon: IonIconName;
  iconColor: string;
  value: number | null;
  loading: boolean;
  label: string;
  onPress: () => void;
  fullWidth: boolean;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${label}: ${value ?? (loading ? 'loading' : 'unavailable')}`}
      onPress={onPress}
      style={({ pressed }) => [styles.overviewCard, fullWidth && styles.fullWidthCard, pressed && { opacity: 0.9 }]}>
      <Ionicons name={icon} size={22} color={iconColor} />
      {value === null && loading ? (
        <ActivityIndicator color={primary} style={styles.overviewLoader} />
      ) : (
        <Text style={styles.overviewValue}>{value ?? '—'}</Text>
      )}
      <Text style={styles.overviewLabel}>{label}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: background },
  scroll: { flex: 1 },
  scrollContent: { paddingBottom: TAB_BAR_SCROLL_PADDING },
  hero: {
    backgroundColor: NAVY,
    paddingHorizontal: spacing.page,
    paddingBottom: spacing.xl,
    borderBottomLeftRadius: radius.xl,
    borderBottomRightRadius: radius.xl,
  },
  heroTopRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: spacing.sm },
  stackedHeader: { flexDirection: 'column', alignItems: 'flex-start' },
  brand: { flex: 1, minWidth: 0, marginRight: 12 },
  brandName: { ...typography.title, color: onNavy, letterSpacing: 0.2 },
  brandGold: { color: GOLD },
  brandSub: { ...typography.caption, color: HERO_SUB, letterSpacing: 1, marginTop: spacing.xs },
  heroActions: { flexDirection: 'row', alignItems: 'center', gap: 4 },
  bellHit: {
    width: touchTarget,
    height: touchTarget,
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatar: {
    width: touchTarget,
    height: touchTarget,
    borderRadius: radius.xl,
    backgroundColor: '#DCE7F5',
    borderWidth: 2,
    borderColor: onNavy,
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatarText: { fontSize: 16, fontWeight: '800', color: NAVY },
  greetingBlock: { marginTop: 14 },
  greetingSmall: { ...typography.body, color: onNavy },
  greetingName: { ...typography.display, color: onNavy, marginTop: spacing.xs },
  greetingSub: { ...typography.bodySmall, color: HERO_SUB, marginTop: spacing.sm },
  body: { paddingHorizontal: spacing.page, paddingTop: spacing.lg, width: '100%', maxWidth: 720, alignSelf: 'center' },
  gateBanner: {
    marginBottom: 16,
    padding: 14,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: '#F0D39A',
    backgroundColor: '#FFF7E9',
    gap: 10,
  },
  gateText: { ...typography.bodySmall, color: textSecondary },
  gateBtn: {
    alignSelf: 'flex-start',
    paddingVertical: 10,
    paddingHorizontal: 16,
    borderRadius: 10,
    backgroundColor: primary,
    minHeight: touchTarget,
    minWidth: touchTarget,
    justifyContent: 'center',
  },
  gateBtnText: { ...typography.label, color: onNavy },
  sectionRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginTop: 6,
    marginBottom: 10,
  },
  sectionTitle: { ...typography.heading, color: NAVY, flexShrink: 1 },
  sectionAction: { minWidth: touchTarget, minHeight: touchTarget, flexDirection: 'row', alignItems: 'center', gap: spacing.xs, paddingHorizontal: spacing.sm },
  sectionActionText: { ...typography.label, color: primary },
  quickGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.md, marginBottom: spacing.lg },
  quickCard: {
    ...cardSurface,
    flexGrow: 1,
    flexBasis: '47%',
    minHeight: 96,
    minWidth: touchTarget,
    padding: spacing.lg,
    alignItems: 'flex-start',
    gap: spacing.md,
  },
  fullWidthCard: { flexBasis: '100%' },
  horizontalCard: { flexDirection: 'row', alignItems: 'center' },
  horizontalTitle: { flex: 1 },
  quickIcon: { width: touchTarget, height: touchTarget, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
  quickTitle: { ...typography.button, alignSelf: 'stretch', minWidth: 0, flexShrink: 1, color: textPrimary },
  overviewRow: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.md, marginBottom: spacing.lg },
  overviewCard: {
    ...cardSurface,
    flexGrow: 1,
    flexBasis: '47%',
    minWidth: 0,
    minHeight: touchTarget,
    padding: spacing.md,
    alignItems: 'center',
    gap: 4,
  },
  overviewLoader: { height: 30, justifyContent: 'center' },
  overviewValue: { ...typography.title, color: NAVY },
  overviewLabel: { ...typography.label, color: textSecondary, textAlign: 'center' },
  listCard: {
    ...cardSurface,
    paddingHorizontal: spacing.lg,
    paddingVertical: 4,
    marginBottom: 12,
  },
  listLoader: { paddingVertical: 20 },
  emptyRow: { minHeight: touchTarget, flexDirection: 'row', alignItems: 'center', gap: spacing.md, paddingVertical: spacing.lg },
  emptyIcon: { width: 46, height: 46, borderRadius: 23, alignItems: 'center', justifyContent: 'center' },
  emptyCopy: { flex: 1, minWidth: 0 },
  emptyTitle: { ...typography.button, color: textPrimary },
  emptySub: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.xs },
  itemRow: {
    flexDirection: 'row',
    gap: 12,
    paddingVertical: 12,
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderBottomColor: border,
  },
  itemRowLast: { borderBottomWidth: 0 },
  itemCopy: { flex: 1, minWidth: 0 },
  itemTitle: { ...typography.button, color: textPrimary },
  itemSub: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.xs },
  itemDate: { ...typography.caption, color: textSecondary, marginTop: spacing.xs },
});
