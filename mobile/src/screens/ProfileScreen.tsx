/**
 * OROCONNECT — resident profile: identity card, account status, personal
 * information display, account & security, cosmetic profile photo, logout.
 *
 * The cosmetic profile photo (users.profile_photo) is fully separate from
 * identity-verification assets (registration selfie, government ID, OCR) —
 * those live in Verification Center and are never touched here.
 */
import { Ionicons } from '@expo/vector-icons';
import type { CompositeScreenProps } from '@react-navigation/native';
import { useFocusEffect } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { useCallback, useMemo, useRef, useState, type ComponentProps } from 'react';
import {
  Alert,
  Modal,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
  useWindowDimensions,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { isAxiosError } from 'axios';

import { AppHeader } from '@/src/components/AppHeader';
import { Card } from '@/src/components/Card';
import { ServiceScreenShell } from '@/src/components/services/ServiceScreenShell';
import { ErrorState } from '@/src/components/ui/ErrorState';
import { OfflineBanner } from '@/src/components/ui/OfflineBanner';
import { VerificationStatusCard } from '@/src/components/VerificationStatusCard';
import type { ResidentVerificationStatus } from '@/src/components/VerificationStatusCard';
import { ProfilePhotoImage } from '@/src/components/profile/ProfilePhotoImage';
import { ProfilePhotoSheet } from '@/src/components/profile/ProfilePhotoSheet';
import { ProfileSection } from '@/src/components/profile/ProfileSection';
import { useAuth } from '@/src/context/AuthContext';
import { useCachedApi } from '@/src/hooks/useCachedApi';
import { useRefreshVerification } from '@/src/hooks/useRefreshVerification';
import type { AuthenticatedStackParamList, ProfileStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { accent, background, border, danger, dangerSoft, gold, primary, primarySoft, success, successSoft, surface, textPrimary, textSecondary, warning, warningSoft } from '@/src/theme/colors';
import { radius, spacing, touchTarget } from '@/src/theme/spacing';
import { typography } from '@/src/theme/typography';
import type { ApiResponse } from '@/src/types/user';
import { showAxiosFailure } from '@/src/utils/axiosAlert';
import { ownedProfileBundle, type ResidentProfileBundle as ProfileBundle } from '@/src/utils/profileWorkflow';
import { getSessionEpoch } from '@/src/utils/sessionBoundary';
import { verificationPresentation } from '@/src/utils/verificationPresentation';
import { profileAppInfo } from '@/src/utils/profileAppInfo';

type Props = CompositeScreenProps<
  NativeStackScreenProps<ProfileStackParamList, 'Profile'>,
  NativeStackScreenProps<AuthenticatedStackParamList>
>;

type IonIconName = ComponentProps<typeof Ionicons>['name'];

const MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

function initialsFromName(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return '?';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

function formatBirthdate(value: unknown): string {
  if (typeof value !== 'string' || value.trim() === '') return 'Not provided';
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value.trim());
  if (match) {
    const m = parseInt(match[2], 10);
    const d = parseInt(match[3], 10);
    if (m >= 1 && m <= 12 && d >= 1 && d <= 31) return `${MONTHS_SHORT[m - 1]} ${d}, ${match[1]}`;
  }
  const d = new Date(value);
  if (!Number.isNaN(d.getTime())) return `${MONTHS_SHORT[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}`;
  return 'Not provided';
}

function display(value: unknown): string {
  if (value === null || value === undefined || String(value).trim() === '') return 'Not provided';
  return String(value);
}

function statusPill(status: string, identityAssurance?: string): { label: string; color: string; tint: string } {
  const meta = verificationPresentation(status, identityAssurance);
  const tones = {
    success: { color: success, tint: successSoft },
    warning: { color: warning, tint: warningSoft },
    danger: { color: danger, tint: dangerSoft },
    info: { color: primary, tint: primarySoft },
  };
  return { label: meta.label, ...tones[meta.tone] };
}

export function ProfileScreen({ navigation }: Props) {
  const { user, signOut, setUser, sessionEpoch } = useAuth();
  const { width, fontScale } = useWindowDimensions();
  const insets = useSafeAreaInsets();
  const stacked = width - insets.left - insets.right < 380 || fontScale > 1.3;
  const appInfo = useMemo(profileAppInfo, []);
  const userId = user?.id;
  const [sections, setSections] = useState<{ userId?: number; epoch: number; open: string[] }>({ userId, epoch: sessionEpoch, open: [] });
  const refreshVerification = useRefreshVerification(userId);
  const [photoSheetVisible, setPhotoSheetVisible] = useState(false);
  const [photoBusy, setPhotoBusy] = useState(false);
  const [logoutVisible, setLogoutVisible] = useState(false);
  const signingOutRef = useRef(false);
  const photoGeneration = useRef(0);
  const photoActive = useRef(false);
  const photoLock = useRef(false);
  const [photoScope, setPhotoScope] = useState<{ epoch: number; generation: number } | null>(null);

  useFocusEffect(useCallback(() => {
    if (!userId || sessionEpoch !== getSessionEpoch()) return;
    photoActive.current = true;
    setPhotoScope({ epoch: sessionEpoch, generation: ++photoGeneration.current });
    photoLock.current = false;
    setPhotoBusy(false);
    setPhotoSheetVisible(false);
    setLogoutVisible(false);
    setSections({ userId, epoch: sessionEpoch, open: [] });
    return () => { photoActive.current = false; photoGeneration.current++; };
  }, [userId, sessionEpoch]));

  const ownsPhotoScope = () => photoActive.current && photoScope !== null
    && photoScope.generation === photoGeneration.current && photoScope.epoch === getSessionEpoch();

  const loadProfile = useCallback(async (signal?: AbortSignal): Promise<ProfileBundle> => {
    if (!userId) throw new Error('No authenticated profile.');
    await refreshVerification();
    const res = await api.get<ApiResponse<ProfileBundle>>(`/resident/profile/${userId}`, { signal });
    const profile = res.data?.success === true ? ownedProfileBundle(res.data.data, userId) : null;
    if (!profile) throw new Error('Could not load this account\u2019s profile.');
    return profile;
  }, [userId, refreshVerification]);
  const cached = useCachedApi<ProfileBundle>(`profile:${userId ?? 'anon'}`, loadProfile,
    (value) => userId ? ownedProfileBundle(value, userId) : null);
  const bundle = cached.data;
  const refreshProfile = cached.refresh;

  useFocusEffect(
    useCallback(() => {
      void refreshProfile();
    }, [refreshProfile])
  );

  if (!user) {
    return (
      <View style={styles.centered}>
        <Text style={{ color: textSecondary, fontSize: 16 }}>Not signed in.</Text>
      </View>
    );
  }

  const resident = bundle?.resident;
  const ocr = bundle?.latest_ocr;
  const pill = statusPill(
    user.verification_status ?? 'unverified',
    bundle?.identity_assurance ?? user.service_capabilities?.identity_assurance
  );
  const accountStatus = verificationPresentation(user.verification_status ?? 'unverified', bundle?.identity_assurance ?? user.service_capabilities?.identity_assurance);
  const sectionExpanded = (id: string) => sections.userId === userId && sections.epoch === sessionEpoch && sections.open.includes(id);
  const toggleSection = (id: string) => setSections(previous => {
    const open = previous.userId === userId && previous.epoch === sessionEpoch ? previous.open : [];
    return { userId, epoch: sessionEpoch, open: open.includes(id) ? open.filter(value => value !== id) : [...open, id] };
  });

  const addressRaw = resident?.address ?? ocr?.extracted_address;
  const phoneRaw = user.phone_number ?? resident?.contact_number;

  const uploadPhoto = async (localUri: string) => {
    const current = ownsPhotoScope;
    if (!current() || photoLock.current) return;
    photoLock.current = true;
    setPhotoBusy(true);
    try {
      const form = new FormData();
      form.append('photo', {
        uri: localUri,
        name: 'profile.jpg',
        type: 'image/jpeg',
      } as unknown as Blob);
      const res = await api.post<ApiResponse<{ profile_photo?: string | null }>>('/profile/photo', form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      if (!current()) return;
      if (res.data?.success) {
        const path = typeof res.data.data?.profile_photo === 'string' ? res.data.data.profile_photo : null;
        setUser((prev) => (prev && prev.id === user.id ? { ...prev, profile_photo: path } : prev));
        setPhotoSheetVisible(false);
        void cached.refresh();
        Alert.alert('Profile photo updated', 'Your profile photo has been saved. Your identity-verification photos have not changed.');
      } else {
        Alert.alert('Photo upload', res.data?.message || 'Could not update profile photo.');
      }
    } catch (err) {
      if (!current()) return;
      if (isAxiosError(err)) {
        const body = err.response?.data as ApiResponse | undefined;
        if (body && typeof body.message === 'string' && err.response) {
          Alert.alert('Photo upload', body.message);
        } else {
          showAxiosFailure(err, 'Photo upload');
        }
      } else {
        showAxiosFailure(err, 'Photo upload');
      }
    } finally {
      if (current()) { photoLock.current = false; setPhotoBusy(false); }
    }
  };

  const removePhoto = () => {
    const current = ownsPhotoScope;
    if (!current() || photoLock.current) return;
    Alert.alert('Remove profile photo?', 'Your initials will be shown instead.', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Remove',
        style: 'destructive',
        onPress: () => {
          if (!current() || photoLock.current) return;
          photoLock.current = true;
          setPhotoBusy(true);
          void (async () => {
            try {
              const res = await api.post<ApiResponse>('/profile/photo/remove');
              if (!current()) return;
              if (res.data?.success) {
                setUser((prev) => (prev && prev.id === user.id ? { ...prev, profile_photo: null } : prev));
                setPhotoSheetVisible(false);
                void cached.refresh();
                Alert.alert('Profile photo removed', 'Your initials will be shown instead. Your identity-verification photos have not changed.');
              } else {
                Alert.alert('Photo', res.data?.message || 'Could not remove profile photo.');
              }
            } catch (err) {
              if (!current()) return;
              showAxiosFailure(err, 'Photo');
            } finally {
              if (current()) { photoLock.current = false; setPhotoBusy(false); }
            }
          })();
        },
      },
    ]);
  };

  const confirmLogout = () => {
    if (sessionEpoch !== getSessionEpoch() || signingOutRef.current) return;
    signingOutRef.current = true;
    setLogoutVisible(false);
    void (async () => {
      try {
        await signOut();
      } finally {
        signingOutRef.current = false;
      }
    })();
  };

  return (
    <ServiceScreenShell
      refreshControl={
        <RefreshControl refreshing={cached.refreshing} onRefresh={() => void cached.refresh()} tintColor={accent} />
      }>
      <View style={styles.content}>
      <OfflineBanner visible={cached.offline} />
      {cached.error ? <ErrorState message={cached.error} onRetry={() => void cached.refresh()} /> : null}
      <AppHeader title="My Profile" subtitle="Manage your resident account and information." />

      <Card style={styles.identityCard}>
        <View style={[styles.identityRow, stacked && styles.identityStacked]}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Change profile photo"
            accessibilityHint="Take, choose, or remove your profile photo."
            accessibilityState={{ busy: photoBusy, disabled: photoBusy }}
            disabled={photoBusy}
            onPress={() => setPhotoSheetVisible(true)}
            style={styles.avatarPress}>
            <ProfilePhotoImage
              userId={user.id}
              photoPath={user.profile_photo}
              size={88}
              fallback={
                <View style={styles.avatarFallback}>
                  <Text style={styles.avatarText} maxFontSizeMultiplier={1.5}>{initialsFromName(user.name)}</Text>
                </View>
              }
            />
            <View style={styles.avatarBadge}>
              <Ionicons name="camera" size={16} color={surface} />
            </View>
          </Pressable>
          <View style={[styles.identityCopy, stacked && styles.identityCopyStacked]}>
            <Text accessibilityRole="header" style={styles.displayName}>{user.name}</Text>
            <Text style={styles.roleLine}>Resident</Text>
            <Text style={styles.barangayLine}>Barangay 34 Oro Site</Text>
            <View style={[styles.pill, { backgroundColor: pill.tint }]}>
              <Text style={[styles.pillText, { color: pill.color }]}>{pill.label}</Text>
            </View>
            <Text style={styles.assuranceText}>{accountStatus.subtitle}</Text>
          </View>
        </View>
      </Card>

      <ProfileSection
        title="Personal Information"
        subtitle="Contact and resident details"
        icon="person-outline"
        expanded={sectionExpanded('personal')}
        onToggle={() => toggleSection('personal')}>
        <View style={styles.profileNotice}>
          <Text style={styles.infoLabel}>Personal details are read-only</Text>
          <Text style={styles.helpText}>To correct your name, contact information or resident details, visit the barangay office. You can change your profile photo by tapping your avatar.</Text>
        </View>
        <InfoRow icon="person-outline" label="Full Name" value={user.name} />
        <View style={styles.divider} />
        <InfoRow icon="mail-outline" label="Email Address" value={user.email} />
        <View style={styles.divider} />
        <InfoRow icon="call-outline" label="Mobile Number" value={display(phoneRaw)} />
        <View style={styles.divider} />
        <InfoRow icon="home-outline" label="Address" value={display(addressRaw)} />
        <View style={styles.divider} />
        <InfoRow icon="location-outline" label="Purok" value={display(resident?.purok)} />
        <View style={styles.divider} />
        <InfoRow icon="calendar-outline" label="Birthdate" value={formatBirthdate(ocr?.extracted_birthdate)} last />
        <Text accessibilityRole="header" style={styles.detailHeading}>Verification details</Text>
        <VerificationStatusCard
          status={(user.verification_status ?? 'unverified') as ResidentVerificationStatus}
          identityAssurance={bundle?.identity_assurance ?? user.service_capabilities?.identity_assurance}
          updatedAt={user.verification_updated_at}
          onPress={() => navigation.navigate('VerificationCenter')}
          compact
        />
      </ProfileSection>

      <ProfileSection
        title="Account & Security"
        subtitle="Password and account verification"
        icon="shield-checkmark-outline"
        expanded={sectionExpanded('security')}
        onToggle={() => toggleSection('security')}>
        <ActionRow
          icon="shield-checkmark-outline"
          title="Verification Center"
          subtitle="View your verification details"
          onPress={() => navigation.navigate('VerificationCenter')}
        />
        <View style={styles.divider} />
        <ActionRow
          icon="lock-closed-outline"
          title="Change Password"
          subtitle="Update your account password"
          onPress={() => navigation.navigate('ChangePassword')}
        />
      </ProfileSection>

      <ProfileSection
        title="Help & Support"
        subtitle="Barangay assistance"
        icon="help-circle-outline"
        expanded={sectionExpanded('help')}
        onToggle={() => toggleSection('help')}>
        <Text style={styles.helpText}>Visit the barangay office or check announcements for updated schedules.</Text>
        <Text style={styles.helpText}>For account review details, open Verification Center.</Text>
        <ActionRow
          icon="shield-checkmark-outline"
          title="Verification Center"
          subtitle="Review your submission and available next steps"
          onPress={() => navigation.navigate('VerificationCenter')}
        />
      </ProfileSection>

      <ProfileSection
        title="Legal & About"
        subtitle="Application information"
        icon="information-circle-outline"
        expanded={sectionExpanded('about')}
        onToggle={() => toggleSection('about')}>
        <Text style={styles.appName}>OroConnect</Text>
        <Text style={styles.helpText}>Barangay 34 Oro Site, Legazpi City</Text>
        <InfoRow icon="phone-portrait-outline" label="Installed app version" value={appInfo.installedVersion ?? 'Unavailable in this build'} />
        {appInfo.buildVersion ? <InfoRow icon="layers-outline" label="Installed build" value={appInfo.buildVersion} /> : null}
        {!appInfo.installedVersion && appInfo.configurationVersion ? (
          <InfoRow icon="code-outline" label="Configuration version" value={appInfo.configurationVersion} last />
        ) : null}
      </ProfileSection>

      <Pressable
        accessibilityRole="button"
        accessibilityLabel="Log out of OroConnect"
        onPress={() => setLogoutVisible(true)}
        style={({ pressed }) => [styles.logoutButton, pressed && styles.pressed]}>
        <Ionicons name="log-out-outline" size={22} color={surface} />
        <Text style={styles.logoutButtonText}>Log Out</Text>
      </Pressable>
      </View>

      <ProfilePhotoSheet
        key={`${photoScope?.epoch}:${photoScope?.generation}`}
        visible={photoSheetVisible}
        hasPhoto={!!user.profile_photo}
        busy={photoBusy}
        onConfirmPhoto={(uri) => void uploadPhoto(uri)}
        onRemovePhoto={removePhoto}
        onClose={() => setPhotoSheetVisible(false)}
      />

      <Modal visible={logoutVisible} transparent animationType="fade" onRequestClose={() => setLogoutVisible(false)}>
        <View style={styles.logoutBackdrop}>
          <ScrollView style={styles.modalScroll} contentContainerStyle={[styles.modalContent, { paddingTop: spacing.xl + insets.top, paddingBottom: spacing.xl + insets.bottom }]}>
          <View accessibilityViewIsModal style={styles.logoutCard}>
            <View style={styles.logoutIcon}>
              <Ionicons name="log-out-outline" size={32} color={danger} />
            </View>
            <Text style={styles.logoutTitle}>Log Out?</Text>
            <Text style={styles.logoutMessage}>You&apos;ll need to sign in again to access your resident account.</Text>
            <View style={[styles.logoutRow, stacked && styles.logoutRowStacked]}>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel="Cancel logout"
                onPress={() => setLogoutVisible(false)}
                style={({ pressed }) => [styles.logoutCancel, stacked && styles.logoutStackedButton, pressed && styles.pressed]}>
                <Text style={styles.logoutCancelText}>Cancel</Text>
              </Pressable>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel="Log out"
                onPress={confirmLogout}
                style={({ pressed }) => [styles.logoutConfirm, stacked && styles.logoutStackedButton, pressed && styles.pressed]}>
                <Text style={styles.logoutConfirmText}>Log Out</Text>
              </Pressable>
            </View>
          </View>
          </ScrollView>
        </View>
      </Modal>
    </ServiceScreenShell>
  );
}

function InfoRow({ icon, label, value, last }: { icon: IonIconName; label: string; value: string; last?: boolean }) {
  return (
    <View style={[styles.infoRow, last && styles.infoRowLast]}>
      <View style={styles.infoIcon}>
        <Ionicons name={icon} size={22} color={primary} />
      </View>
      <View style={styles.infoCopy}>
        <Text style={styles.infoLabel}>{label}</Text>
        <Text style={styles.infoValue}>{value}</Text>
      </View>
    </View>
  );
}

function ActionRow({
  icon,
  title,
  subtitle,
  onPress,
}: {
  icon: IonIconName;
  title: string;
  subtitle: string;
  onPress: () => void;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={title}
      onPress={onPress}
      style={({ pressed }) => [styles.actionRow, pressed && { opacity: 0.9 }]}>
      <View style={styles.infoIcon}>
        <Ionicons name={icon} size={22} color={primary} />
      </View>
      <View style={styles.infoCopy}>
        <Text style={styles.actionTitle}>{title}</Text>
        <Text style={styles.actionSubtitle}>{subtitle}</Text>
      </View>
      <Ionicons name="chevron-forward" size={20} color={textSecondary} />
    </Pressable>
  );
}

const styles = StyleSheet.create({
  profileNotice: { padding: spacing.md, backgroundColor: primarySoft, borderRadius: radius.md, marginBottom: spacing.md, gap: spacing.sm },
  centered: { flex: 1, alignItems: 'center', justifyContent: 'center', backgroundColor: background },
  content: { width: '100%', maxWidth: 640, alignSelf: 'center' },
  identityCard: { marginTop: spacing.md, borderTopWidth: 4, borderTopColor: gold, shadowOpacity: 0.05, elevation: 1 },
  identityRow: { flexDirection: 'row', gap: spacing.lg, alignItems: 'flex-start' },
  identityStacked: { flexDirection: 'column' },
  avatarPress: { width: 96, height: 96, alignItems: 'center', justifyContent: 'center' },
  avatarFallback: {
    width: 88,
    height: 88,
    borderRadius: 44,
    backgroundColor: primarySoft,
    borderWidth: 2,
    borderColor: border,
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatarText: { ...typography.display, color: textPrimary },
  avatarBadge: {
    position: 'absolute',
    right: 2,
    bottom: 2,
    width: 28,
    height: 28,
    borderRadius: 14,
    backgroundColor: primary,
    borderWidth: 2,
    borderColor: surface,
    alignItems: 'center',
    justifyContent: 'center',
  },
  identityCopy: { flex: 1, minWidth: 0 },
  identityCopyStacked: { flex: 0, width: '100%' },
  displayName: { ...typography.title, color: textPrimary },
  roleLine: { ...typography.label, marginTop: spacing.xs, color: primary },
  barangayLine: { ...typography.bodySmall, marginTop: spacing.xs, color: textSecondary },
  pill: { alignSelf: 'flex-start', borderRadius: radius.pill, paddingHorizontal: spacing.md, paddingVertical: spacing.xs, marginTop: spacing.sm },
  pillText: { ...typography.label },
  assuranceText: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.sm },
  detailHeading: { ...typography.button, color: textPrimary, marginVertical: spacing.md },
  infoRow: { flexDirection: 'row', gap: spacing.md, paddingVertical: spacing.md, alignItems: 'flex-start' },
  infoRowLast: { paddingBottom: spacing.sm },
  infoIcon: { width: 40, height: 40, alignItems: 'center', justifyContent: 'center' },
  infoCopy: { flex: 1, minWidth: 0 },
  infoLabel: { ...typography.label, color: textSecondary },
  infoValue: { ...typography.body, color: textPrimary, marginTop: spacing.xs },
  divider: { height: StyleSheet.hairlineWidth, backgroundColor: border, marginLeft: 52 },
  actionRow: { minHeight: touchTarget, flexDirection: 'row', gap: spacing.md, alignItems: 'center', paddingVertical: spacing.md },
  actionTitle: { ...typography.button, color: textPrimary },
  actionSubtitle: { ...typography.bodySmall, color: textSecondary, marginTop: spacing.xs },
  helpText: { ...typography.bodySmall, color: textSecondary, marginBottom: spacing.sm },
  appName: { ...typography.heading, color: textPrimary, marginBottom: spacing.xs },
  logoutButton: { minHeight: 56, minWidth: touchTarget, flexDirection: 'row', gap: spacing.sm, alignItems: 'center', justifyContent: 'center', backgroundColor: danger, borderRadius: radius.md, padding: spacing.lg, marginTop: spacing.xl },
  logoutButtonText: { ...typography.button, color: surface, flexShrink: 1, textAlign: 'center' },
  pressed: { opacity: 0.85 },
  logoutBackdrop: { flex: 1, backgroundColor: 'rgba(12, 32, 57, 0.55)' },
  modalScroll: { flex: 1, width: '100%' },
  modalContent: { flexGrow: 1, alignItems: 'center', justifyContent: 'center', paddingHorizontal: spacing.xl },
  logoutCard: { width: '100%', maxWidth: 480, backgroundColor: surface, borderRadius: radius.xl, padding: spacing.xl, alignItems: 'center' },
  logoutIcon: { width: 72, height: 72, borderRadius: 36, backgroundColor: dangerSoft, alignItems: 'center', justifyContent: 'center' },
  logoutTitle: { ...typography.title, color: textPrimary, marginTop: spacing.lg },
  logoutMessage: { ...typography.body, color: textSecondary, textAlign: 'center', marginTop: spacing.sm },
  logoutRow: { flexDirection: 'row', gap: spacing.md, marginTop: spacing.xl, width: '100%' },
  logoutRowStacked: { flexDirection: 'column' },
  logoutStackedButton: { flex: 0, width: '100%' },
  logoutCancel: {
    flex: 1,
    minHeight: touchTarget + spacing.xs,
    minWidth: touchTarget,
    padding: spacing.md,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: primary,
    backgroundColor: surface,
    alignItems: 'center',
    justifyContent: 'center',
  },
  logoutCancelText: { ...typography.button, color: primary, textAlign: 'center' },
  logoutConfirm: { flex: 1, minHeight: touchTarget + spacing.xs, minWidth: touchTarget, padding: spacing.md, borderRadius: radius.md, backgroundColor: danger, alignItems: 'center', justifyContent: 'center' },
  logoutConfirmText: { ...typography.button, color: surface, textAlign: 'center' },
});
