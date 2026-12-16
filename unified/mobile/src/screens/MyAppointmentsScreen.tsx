/**
 * OROCONNECT — Resident’s appointments (GET /appointment/user/{id}).
 */

import { useFocusEffect } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { isAxiosError } from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    ActivityIndicator,
    Alert,
    FlatList,
    Pressable,
    RefreshControl,
    StyleSheet,
    Text,
    View,
} from 'react-native';

import { AppHeader } from '@/src/components/AppHeader';
import { AppointmentReschedule } from '@/src/components/services/AppointmentReschedule';
import { EmptyState } from '@/src/components/EmptyState';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import { RequestCard } from '@/src/components/RequestCard';
import { useAuth } from '@/src/context/AuthContext';
import { TAB_BAR_SCROLL_PADDING } from '@/src/navigation/layout';
import type { AppointmentsStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { accent, backgroundPrimary, border, textPrimary, textSecondary } from '@/src/theme/colors';
import { globalStyles } from '@/src/theme/styles';
import type { Appointment, ListAppointmentsApiResponse } from '@/src/types/appointment';
import { ownedAppointments } from '@/src/utils/appointmentWorkflow';
import { canResidentCancel, submitAppointmentCancellation } from '@/src/utils/appointmentCancellation';
import { getSessionEpoch } from '@/src/utils/sessionBoundary';

type Props = NativeStackScreenProps<AppointmentsStackParamList, 'MyAppointments'>;

export function MyAppointmentsScreen({ navigation }: Props) {
  const { user, signOut } = useAuth();
  const userId = user?.id;
  const [result, setResult] = useState<{ owner?: number; rows: Appointment[] }>({ rows: [] });
  const items = result.owner === userId ? result.rows : [];
  const [error, setError] = useState('');
  const [actionError, setActionError] = useState('');
  const [cancellingId, setCancellingId] = useState<number | null>(null);
  const generation = useRef(0);
  const focusGeneration = useRef(0);
  const focused = useRef(false);
  const cancelLock = useRef(false);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const hasFocusedOnce = useRef(false);

  useEffect(() => {
    hasFocusedOnce.current = false;
  }, [user?.id]);

  const load = useCallback(async (): Promise<void> => {
    const token = ++generation.current;
    const current = () => token === generation.current;
    setError('');
    if (!userId) { setResult({ rows: [] }); setLoading(false); setRefreshing(false); return; }
    try {
      const { data } = await api.get<ListAppointmentsApiResponse>(`/appointment/user/${userId}`);
      if (!current()) return;
      const rows = data.success ? ownedAppointments(data.data?.appointments, userId) : null;
      if (!rows) throw new Error(data.message || 'Could not load appointments.');
      setResult({ owner: userId, rows });
    } catch (failure) {
      if (!current()) return;
      setResult({ owner: userId, rows: [] });
      if (isAxiosError(failure) && failure.response?.status === 401) return;
      setError(isAxiosError(failure) ? failure.response?.data?.message || 'Could not load appointments. Tap to retry.' : failure instanceof Error ? failure.message : 'Could not load appointments.');
    } finally { if (current()) { setLoading(false); setRefreshing(false); } }
  }, [userId]);

  useFocusEffect(
    useCallback(() => {
      focused.current = true;
      focusGeneration.current++;
      cancelLock.current = false;
      setCancellingId(null);
      setActionError('');
      if (!userId) {
        setLoading(false);
        return () => { focused.current = false; focusGeneration.current++; generation.current++; };
      }
      if (!hasFocusedOnce.current) {
        setLoading(true);
      } else {
        setRefreshing(true);
      }
      void load().finally(() => {
        hasFocusedOnce.current = true;
      });
      return () => { focused.current = false; focusGeneration.current++; generation.current++; };
    }, [userId, load])
  );

  const onRefresh = () => {
    if (!userId) return;
    setRefreshing(true);
    void load();
  };

  const cancel = async (item: Appointment, focus: number, epoch: number): Promise<void> => {
    const current = () => focused.current && focus === focusGeneration.current && epoch === getSessionEpoch();
    if (!current() || cancelLock.current || Number(item.user_id) !== userId) return;
    cancelLock.current = true;
    setCancellingId(item.id);
    setActionError('');
    try {
      await submitAppointmentCancellation(api, item.id);
      if (!current()) return;
      await load();
      if (!current()) return;
      Alert.alert('Appointment cancelled', 'Your appointment has been cancelled.');
    } catch (failure) {
      if (!current() || (isAxiosError(failure) && (failure.code === 'ERR_CANCELED' || failure.response?.status === 401))) return;
      const message = isAxiosError(failure)
        ? failure.response?.data?.message || 'Could not cancel this appointment. Refresh and try again.'
        : failure instanceof Error ? failure.message : 'Could not cancel this appointment.';
      setActionError(message);
      Alert.alert('Could not cancel appointment', message);
    } finally {
      if (current()) { cancelLock.current = false; setCancellingId(null); }
    }
  };

  const confirmCancellation = (item: Appointment): void => {
    const focus = focusGeneration.current;
    const epoch = getSessionEpoch();
    Alert.alert(
      'Cancel appointment?',
      `Cancel your appointment on ${item.appointment_date} at ${String(item.start_time).slice(0, 5)}?`,
      [
        { text: 'Keep appointment', style: 'cancel' },
        { text: 'Cancel appointment', style: 'destructive', onPress: () => { void cancel(item, focus, epoch); } },
      ],
    );
  };

  if (!user) {
    return (
      <View style={globalStyles.containerCentered}>
        <Text style={[globalStyles.hint, { color: textSecondary, marginBottom: 12, textAlign: 'center' }]}>
          Your session is missing.
        </Text>
        <Pressable
          onPress={() => void signOut()}
          style={({ pressed }) => [globalStyles.buttonPrimary, pressed && { opacity: 0.9 }]}>
          <Text style={globalStyles.buttonPrimaryText}>Back to login</Text>
        </Pressable>
      </View>
    );
  }

  if (loading) {
    return (
      <View style={globalStyles.containerCentered}>
        <ActivityIndicator size="large" color={accent} />
        <Text style={[globalStyles.loadingText, { marginTop: 12 }]}>Loading…</Text>
      </View>
    );
  }

  return (
    <View style={styles.wrap}>
      <FlatList
        data={items}
        keyExtractor={(item, index) => String(item.id ?? index)}
        contentContainerStyle={items.length === 0 ? styles.emptyGrow : styles.listPad}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={accent} />
        }
        ListHeaderComponent={
            <View><AppHeader title="My appointments" subtitle="Track your scheduled visits." />
              {error ? <Pressable accessibilityRole="button" onPress={onRefresh}><Text style={globalStyles.hint}>{error}</Text></Pressable> : null}
              {actionError ? <Text accessibilityRole="alert" style={[globalStyles.hint, { color: '#9F3029' }]}>{actionError}</Text> : null}</View>
        }
        ListEmptyComponent={<EmptyState icon="calendar-outline" message={error ? 'Appointments could not be loaded' : 'No records yet'} />}
        renderItem={({ item }) => (
          <View style={styles.cardMargin}>
            <RequestCard
              title={`${item.appointment_date} · ${String(item.start_time).slice(0, 5)} – ${String(item.end_time).slice(0, 5)}`}
              subtitle={item.reason}
              status={item.status}
              icon="calendar-outline"
            />
            <Text style={styles.officialLine}>Reference: {item.reference || `APT-${String(item.id).padStart(8,'0')}`} · {item.location || 'Barangay Hall'}</Text>
            {canResidentCancel(item.status) ? <AppointmentReschedule key={`${item.id}:${item.appointment_date}:${item.start_time}`} row={item} onSaved={load}/> : null}
            {item.official_name_snapshot ? <Text style={styles.officialLine}>Official: {item.official_name_snapshot} · {item.official_position_snapshot || 'Position unavailable'}</Text> : null}
            {item.rejection_reason ? <Text accessibilityRole="alert" style={styles.rejectionReason}>Rejection reason: {item.rejection_reason}</Text> : null}
            {canResidentCancel(item.status) ? (
              <Pressable
                accessibilityRole="button"
                accessibilityLabel={`Cancel appointment ${item.id}`}
                disabled={cancellingId !== null}
                onPress={() => confirmCancellation(item)}
                style={({ pressed }) => [styles.cancelButton, pressed && cancellingId === null && { opacity: 0.8 }, cancellingId !== null && styles.cancelButtonDisabled]}>
                {cancellingId === item.id ? <ActivityIndicator size="small" color="#9F3029" /> : <Text style={styles.cancelText}>Cancel appointment</Text>}
              </Pressable>
            ) : null}
          </View>
        )}
        ListFooterComponent={
          <PrimaryButton label="New appointment" onPress={() => navigation.navigate('Appointment')} style={{ marginTop: 8, marginBottom: 24 }} />
        }
      />
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: {
    flex: 1,
    backgroundColor: backgroundPrimary,
    paddingHorizontal: 14,
    paddingTop: 8,
  },
  listPad: {
    paddingBottom: TAB_BAR_SCROLL_PADDING,
  },
  emptyGrow: {
    flexGrow: 1,
    paddingBottom: TAB_BAR_SCROLL_PADDING,
  },
  cardMargin: {
    marginBottom: 10,
  },
  officialLine: { color: textSecondary, fontSize: 12, marginHorizontal: 8, marginBottom: 6 },
  rejectionReason: { color: '#9F3029', fontSize: 12, marginHorizontal: 8, marginBottom: 6 },
  cardRow: {
    flexDirection: 'row',
    alignItems: 'stretch',
    gap: 12,
  },
  dateBox: {
    width: 56,
    borderRadius: 12,
    backgroundColor: backgroundPrimary,
    borderWidth: 1,
    borderColor: border,
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 8,
  },
  dateDay: {
    fontSize: 22,
    fontWeight: '800',
    color: textPrimary,
  },
  dateMonth: {
    fontSize: 11,
    fontWeight: '700',
    color: textSecondary,
    marginTop: 2,
    textTransform: 'uppercase',
  },
  cancelButton: {
    alignSelf: 'flex-end',
    minHeight: 42,
    paddingHorizontal: 14,
    marginTop: 8,
    borderRadius: 10,
    borderWidth: 1,
    borderColor: '#B54840',
    alignItems: 'center',
    justifyContent: 'center',
  },
  cancelButtonDisabled: { opacity: 0.55 },
  cancelText: { color: '#9F3029', fontSize: 14, fontWeight: '700' },
  cardMain: {
    flex: 1,
    minWidth: 0,
  },
  topRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: 10,
    marginBottom: 8,
  },
  timeText: {
    flex: 1,
    fontSize: 15,
    fontWeight: '700',
    color: accent,
  },
  reason: {
    fontSize: 14,
    color: textSecondary,
    lineHeight: 20,
  },
});
