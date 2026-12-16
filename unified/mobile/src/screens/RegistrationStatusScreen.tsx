import { typography } from '@/src/theme/typography';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { isAxiosError } from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { PrimaryButton } from '@/src/components/PrimaryButton';
import { useAuth } from '@/src/context/AuthContext';
import type { GuestStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { background, danger, primary, surface, textPrimary, textSecondary } from '@/src/theme/colors';
import { parseRegistrationStatus, type RegistrationStatusData } from '@/src/utils/registrationStatus';

type Props = NativeStackScreenProps<GuestStackParamList, 'RegistrationStatus'>;
const titles = {
  pending: 'Verification pending',
  rejected: 'Registration needs attention',
  suspended: 'Account suspended',
  verified: 'Registration approved',
  unverified: 'Review needs assistance',
};

/** Read-only applicant view. It never authenticates or opens resident services. */
export function RegistrationStatusScreen({ navigation }: Props) {
  const { signOut } = useAuth();
  const [status, setStatus] = useState<RegistrationStatusData | null>(null);
  const [loading, setLoading] = useState(false);
  const [leaving, setLeaving] = useState(false);
  const [expired, setExpired] = useState(false);
  const [error, setError] = useState('');
  const [refreshedAt, setRefreshedAt] = useState('');
  const active = useRef(true);
  const request = useRef<AbortController | null>(null);

  const refresh = useCallback(async () => {
    if (request.current) return;
    const controller = new AbortController();
    request.current = controller;
    setLoading(true);
    setError('');
    try {
      const response = await api.get('/registration/status', { signal: controller.signal });
      const next = response.data?.success ? parseRegistrationStatus(response.data.data) : null;
      if (!active.current) return;
      if (!next) {
        setError('Could not read your registration status. Please refresh or sign in again.');
        return;
      }
      setStatus(next);
      setExpired(false);
      setRefreshedAt(new Date().toLocaleTimeString());
    } catch (err) {
      if (!active.current || controller.signal.aborted) return;
      if (isAxiosError(err) && [401, 403].includes(err.response?.status ?? 0)) {
        setStatus(null);
        setExpired(true);
        setError('Your status session ended. Sign in again to check your registration.');
      } else {
        setError('Could not refresh your status. Check your connection and try again.');
      }
    } finally {
      request.current = null;
      if (active.current) setLoading(false);
    }
  }, []);

  useEffect(() => {
    active.current = true;
    void refresh();
    return () => { active.current = false; request.current?.abort(); };
  }, [refresh]);

  const leave = async () => {
    setLeaving(true);
    setError('');
    try {
      await signOut();
      navigation.replace('Login');
    } catch {
      setError('Could not close your session. Check your connection and try again.');
    } finally {
      if (active.current) setLeaving(false);
    }
  };

  return (
    <SafeAreaView style={styles.screen} edges={['bottom', 'left', 'right']}>
      <ScrollView contentContainerStyle={styles.content}>
        <View style={styles.body}>
          <Text accessibilityRole="header" style={styles.title}>{status ? titles[status.registration_status] : 'Registration status'}</Text>
          {loading && !status && <ActivityIndicator color={primary} accessibilityLabel="Loading registration status" />}
          {status && <>
            <Text style={styles.message}>{status.message}</Text>
            {status.registration_status !== 'verified' && <Text style={styles.note}>Resident services unlock after your registration is approved. Corrections and resubmission require guidance from the barangay office.</Text>}
            {!!refreshedAt && <Text style={styles.note}>Last checked at {refreshedAt}</Text>}
          </>}
          {!!error && <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={styles.error}>{error}</Text>}
          {!!error && !!status && <Text style={styles.note}>The status above is from your last successful refresh.</Text>}
        </View>
        <View style={styles.actions}>
          {!expired && status?.next_action === 'continue_kyc' && <PrimaryButton label="Continue or reconcile facial verification"
            disabled={loading || leaving} onPress={() => navigation.navigate('PendingKyc')} />}
          {status?.next_action === 'resume_corrections' && !expired && <PrimaryButton label="Correct existing registration"
            disabled={loading || leaving} onPress={() => navigation.navigate('RegistrationIntake')} />}
          {!expired && <PrimaryButton label="Refresh status" onPress={refresh} loading={loading} disabled={leaving} />}
          <PrimaryButton
            label={expired || status?.requires_fresh_login ? 'Return to sign in' : 'Sign out'}
            onPress={leave} loading={leaving} disabled={loading}
          />
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: background },
  content: { flexGrow: 1, padding: 24, gap: 32, maxWidth: 640, width: '100%', alignSelf: 'center' },
  body: { backgroundColor: surface, padding: 24, borderRadius: 14, gap: 20 },
  title: { ...typography.title, color: textPrimary },
  message: { ...typography.body, color: textPrimary },
  note: { ...typography.bodySmall, color: textSecondary },
  error: { ...typography.body, color: danger },
  actions: { gap: 14 },
});
