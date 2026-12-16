import { formStyles } from '@/src/theme/forms';
import { typography } from '@/src/theme/typography';
/**
 * OROCONNECT — Book an appointment: reason + preferred date (time assigned by server).
 *
 * Contract: POST /appointment/create { user_id, official_id, reason, date: YYYY-MM-DD }.
 * The calendar only changes the DISPLAY (human-readable); the API value stays YYYY-MM-DD.
 */

import { Ionicons } from '@expo/vector-icons';
import type { CompositeScreenProps } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { isAxiosError } from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    Alert,
    Pressable,
    StyleSheet,
    Text,
    View,
} from 'react-native';

import { AppHeader } from '@/src/components/AppHeader';
import { Card } from '@/src/components/Card';
import { FormField } from '@/src/components/FormField';
import { FormNotice } from '@/src/components/forms/FormNotice';
import { ReviewRow } from '@/src/components/forms/ReviewRow';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import { StepIndicator } from '@/src/components/StepIndicator';
import { DatePickerModal, formatHumanDate } from '@/src/components/services/DatePickerModal';
import { ServiceScreenShell } from '@/src/components/services/ServiceScreenShell';
import { useAuth } from '@/src/context/AuthContext';
import { useVerificationAccess } from '@/src/hooks/useVerificationAccess';
import type { AppointmentsStackParamList, AuthenticatedStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { border, primary, success, textPrimary, textSecondary } from '@/src/theme/colors';
import type { AppointmentAvailability, AppointmentOfficial, CreateAppointmentApiResponse } from '@/src/types/appointment';
import type { ApiResponse } from '@/src/types/user';
import { showAxiosFailure } from '@/src/utils/axiosAlert';
import { appointmentAvailability, appointmentOfficials, createAppointmentRequestScope, ownedAppointments, validAppointmentOfficial } from '@/src/utils/appointmentWorkflow';
import { documentRetry } from '@/src/utils/documentWorkflow';

type Props = CompositeScreenProps<
  NativeStackScreenProps<AppointmentsStackParamList, 'Appointment'>,
  NativeStackScreenProps<AuthenticatedStackParamList>
>;

function displayTime(value: string) {
  const [hour, minute] = value.split(':').map(Number);
  return `${hour % 12 || 12}:${String(minute).padStart(2, '0')} ${hour < 12 ? 'AM' : 'PM'}`;
}

export function AppointmentScreen({ navigation }: Props) {
  const { user, signOut } = useAuth();
  const { canRequestAppointments, gateMessage } = useVerificationAccess();
  const [reason, setReason] = useState('');
  const [officials, setOfficials] = useState<AppointmentOfficial[]>([]);
  const [officialId, setOfficialId] = useState<number | null>(null);
  const [officialPickerOpen, setOfficialPickerOpen] = useState(false);
  const [officialsLoading, setOfficialsLoading] = useState(true);
  const [officialsError, setOfficialsError] = useState('');
  const [date, setDate] = useState(''); // YYYY-MM-DD (backend contract)
  const [datePickerVisible, setDatePickerVisible] = useState(false);
  const [loading, setLoading] = useState(false);
  const [reviewing, setReviewing] = useState(false);
  const [confirmation, setConfirmation] = useState<CreateAppointmentApiResponse['data']['appointment'] | null>(null);
  const submittingRef = useRef(false);
  const [submissionScope] = useState(() => createAppointmentRequestScope(user?.id));
  const [draftAccount, setDraftAccount] = useState(user?.id);
  const retry = useRef<ReturnType<typeof documentRetry> | null>(null);
  const [availabilityScope] = useState(() => createAppointmentRequestScope(user?.id));
  const [availability, setAvailability] = useState<AppointmentAvailability | null>(null);
  const [availabilityFor, setAvailabilityFor] = useState<number | null>(null);
  const [availabilityError, setAvailabilityError] = useState('');
  const [checking, setChecking] = useState(false);
  useEffect(() => {
    submissionScope.select(user?.id); availabilityScope.select(user?.id);
    setDraftAccount(user?.id); setReason(''); setDate(''); setOfficialId(null); setOfficialPickerOpen(false); setOfficials([]); setOfficialsError(''); setOfficialsLoading(true); setReviewing(false); setConfirmation(null); setLoading(false);
    retry.current = null; submittingRef.current = false;
    return () => { submissionScope.cancel(); availabilityScope.cancel(); };
  }, [user?.id, submissionScope, availabilityScope]);
  const loadOfficials = useCallback(async () => {
    if (!user?.id || !canRequestAppointments) { setOfficials([]); setOfficialsLoading(false); setOfficialsError(''); return; }
    setOfficialsLoading(true); setOfficialsError('');
    try {
      const { data } = await api.get<ApiResponse<{ officials: AppointmentOfficial[] }>>('/appointment/officials');
      const rows=data.success?appointmentOfficials(data.data?.officials):null;
      if (!rows) throw new Error(data.message || 'Could not load appointment officials.');
      setOfficials(rows);
      setOfficialId((current)=>current!==null && rows.some((official)=>official.id===current)?current:null);
    } catch (error) {
      setOfficials([]);
      setOfficialsError(isAxiosError(error)?error.response?.data?.message||'Could not load appointment officials.':error instanceof Error?error.message:'Could not load appointment officials.');
    } finally { setOfficialsLoading(false); }
  },[user?.id,canRequestAppointments]);
  useEffect(() => { void loadOfficials(); },[loadOfficials]);
  const loadAvailability = useCallback(async () => {
    const token = availabilityScope.begin();
    setAvailability(null); setAvailabilityError('');
    if (!date || !user?.id) { setChecking(false); return; }
    setChecking(true);
    try {
      const { data } = await api.get<ApiResponse<AppointmentAvailability>>('/appointment/availability', { params: { date, ...(officialId ? {official_id:officialId} : {}) } });
      const next = data.success ? appointmentAvailability(data.data, date) : null;
      if (!next) throw new Error(data.message || 'Could not load availability.');
      if (availabilityScope.isCurrent(token, user?.id)) { setAvailability(next); setAvailabilityFor(officialId); }
    } catch (error) {
      if (isAxiosError(error) && error.response?.status === 401) return;
      if (availabilityScope.isCurrent(token, user?.id)) setAvailabilityError(isAxiosError(error) ? error.response?.data?.message || 'Could not check availability. Tap to retry.' : error instanceof Error ? error.message : 'Could not check availability.');
    } finally { if (availabilityScope.isCurrent(token, user?.id)) setChecking(false); }
  }, [date, user?.id, officialId, availabilityScope]);
  useEffect(() => { void loadAvailability(); return () => availabilityScope.cancel(); }, [loadAvailability, availabilityScope]);
  const currentAvailability = availability?.date === date && availabilityFor === officialId ? availability : null;

  const handleSubmit = async () => {
    if (submittingRef.current || loading) return;
    if (!user) {
      void signOut();
      return;
    }

    const r = reason.trim();
    const d = date.trim();
    if (!r || !d || !validAppointmentOfficial(officialId,officials)) {
      if (!validAppointmentOfficial(officialId,officials)) Alert.alert('Choose an official','Select an active appointment-eligible official before continuing.');
      return;
    }

    if (!/^\d{4}-\d{2}-\d{2}$/.test(d)) {
      return;
    }

    if (checking || !currentAvailability || currentAvailability.settings.is_unavailable || currentAvailability.available_count === 0) {
      Alert.alert('Check availability', currentAvailability?.settings.unavailable_note || 'Load an available date before submitting.');
      return;
    }

    if (!canRequestAppointments) {
      navigation.navigate('MainTabs', { screen: 'ProfileTab', params: { screen: 'VerificationCenter' } });
      return;
    }

    submittingRef.current = true;
    const token = submissionScope.begin();
    setLoading(true);
    try {
      const payload = {
        user_id: user.id,
        official_id: officialId,
        reason: r,
        date: d,
      };
      retry.current = documentRetry(retry.current, payload);
      const res = await api.post<CreateAppointmentApiResponse>('/appointment/create', { ...payload, request_key: retry.current.key });
      const data = res.data;
      if (!submissionScope.isCurrent(token, user.id)) return;

      if (data.success && data.data?.appointment) {
        const a = data.data.appointment;
        if (!ownedAppointments([a], user.id) || a.status !== 'approved' || a.appointment_date !== d) throw new Error('Could not confirm an approved appointment on your selected date. Refresh My Appointments.');
        setConfirmation(a);
        retry.current = null;
        await loadAvailability();
        if (!submissionScope.isCurrent(token, user.id)) return;
        setReason('');
        setDate('');
        setReviewing(false);
      } else {
        Alert.alert('Could not book', data.message || 'Unknown error.');
      }
    } catch (err) {
      if (!submissionScope.isCurrent(token, user.id)) return;
      if (isAxiosError(err) && err.response?.status === 401) return;
      void loadAvailability();
      if (isAxiosError(err)) {
        const body = err.response?.data as ApiResponse | CreateAppointmentApiResponse | undefined;
        if (body && typeof body.message === 'string' && err.response) {
          Alert.alert('Could not book', body.message);
        } else {
          showAxiosFailure(err, 'Could not book');
        }
      } else {
        showAxiosFailure(err, 'Could not book');
      }
    } finally {
      if (submissionScope.isCurrent(token, user.id)) { submittingRef.current = false; setLoading(false); }
    }
  };

  const canContinue = canRequestAppointments && reason.trim().length > 0 && date.trim().length > 0 && validAppointmentOfficial(officialId,officials) && !!currentAvailability && !currentAvailability.settings.is_unavailable && currentAvailability.available_count > 0 && !checking && !officialsLoading;
  const currentConfirmation = confirmation && Number(confirmation.user_id) === user?.id ? confirmation : null;

  if (draftAccount !== user?.id) return <ServiceScreenShell hideTabBar><Text>Loading appointment form...</Text></ServiceScreenShell>;

  return (
    <ServiceScreenShell hideTabBar>
      <AppHeader title="Book Appointment" subtitle="Schedule a visit to the barangay office." onBack={() => navigation.goBack()} />
      {!canRequestAppointments ? <Text accessibilityRole="alert">{gateMessage}</Text> : null}
      {currentConfirmation ? (
        <Card style={styles.confirmation}>
          <View style={styles.confirmIcon}><Ionicons name="checkmark-circle" size={44} color={success}/></View>
          <Text style={styles.confirmTitle}>Appointment Confirmed</Text>
          <Text style={styles.confirmText}>Your appointment is automatically confirmed. Attend at Barangay Hall at the assigned time.</Text>
          <Text style={styles.referenceLabel}>APPOINTMENT REFERENCE</Text>
          <Text selectable style={styles.referenceValue}>{currentConfirmation.reference || `APT-${String(currentConfirmation.id).padStart(8, '0')}`}</Text>
          <Text accessibilityLabel="Appointment status: Approved" style={styles.approvedBadge}>Approved</Text>
          <View style={{width:'100%'}}>
            <ReviewRow label="Appointment date (Asia/Manila)" value={formatHumanDate(currentConfirmation.appointment_date)}/>
            <ReviewRow label="Assigned time" value={`${displayTime(currentConfirmation.start_time)} – ${displayTime(currentConfirmation.end_time)}`}/>
            {currentConfirmation.official_name_snapshot ? <ReviewRow label="Barangay official" value={[currentConfirmation.official_name_snapshot,currentConfirmation.official_position_snapshot].filter(Boolean).join(' · ')}/> : null}
          </View>
          <PrimaryButton label="View My Appointments" onPress={() => navigation.navigate('MyAppointments')} style={styles.confirmButton} />
          <Pressable
            accessibilityRole="button"
            onPress={() => navigation.navigate('MainTabs', { screen: 'DashboardTab' })}
            style={({ pressed }) => [styles.homeButton, pressed && { opacity: 0.9 }]}>
            <Text style={styles.homeButtonText}>Back to Home</Text>
          </Pressable>
        </Card>
      ) : (
        <>
          <StepIndicator
            current={reviewing ? 2 : 1}
            total={3}
            labels={['Details', 'Review', 'Complete']}
          />
          {reviewing && (checking || availabilityError || currentAvailability?.settings.is_unavailable || currentAvailability?.available_count === 0) ?
            <Pressable accessibilityRole="button" style={styles.retryControl} accessibilityLabel="Retry appointment availability" accessibilityState={{ disabled: checking || loading, busy: checking }} disabled={checking || loading} onPress={() => void loadAvailability()}>
              <Text style={styles.infoText}>{checking ? 'Checking availability...' : availabilityError || currentAvailability?.settings.unavailable_note} Tap to retry availability.</Text>
            </Pressable> : null}
          {!reviewing ? (
            <>
              <Text style={styles.sectionTitle}>Appointment Details</Text>
              <Text style={styles.infoText}>Booking for: {user?.name}. Your linked resident profile is used automatically.</Text>
              <Text style={styles.fieldLabel}>Appointment official</Text>
              {officialsLoading ? <Text accessibilityLiveRegion="polite" style={styles.infoText}>Loading eligible officials...</Text> : null}
              {officialsError ? <Pressable accessibilityRole="button" style={styles.retryControl} accessibilityLabel="Retry appointment officials" onPress={()=>void loadOfficials()}><Text accessibilityRole="alert" style={styles.infoText}>{officialsError} Tap to retry.</Text></Pressable> : null}
              {!officialsLoading && !officialsError && officials.length===0 ? <Text style={styles.infoText}>No appointment-eligible officials are currently available.</Text> : null}
              {officials.length>0 ? <>
                <Pressable accessibilityRole="button" accessibilityLabel="Choose appointment official" accessibilityState={{expanded:officialPickerOpen}} disabled={officialsLoading||loading||!!officialsError} onPress={()=>setOfficialPickerOpen((open)=>!open)} style={styles.officialDropdown}>
                  <View style={styles.officialDropdownCopy}><Text style={styles.officialName}>{officials.find((official)=>official.id===officialId)?.full_name ?? 'Choose an official'}</Text><Text style={styles.officialPosition}>{officials.find((official)=>official.id===officialId)?.position ?? 'Select from the eligible directory'}</Text></View>
                  <Ionicons name={officialPickerOpen?'chevron-up':'chevron-down'} size={20} color={textSecondary}/>
                </Pressable>
                {officialPickerOpen ? officials.map((official)=>(
                  <Pressable key={official.id} accessibilityRole="radio" accessibilityLabel={official.full_name + ', ' + official.position} accessibilityState={{checked:officialId===official.id,disabled:loading}} disabled={loading} onPress={()=>{setOfficialId(official.id);setOfficialPickerOpen(false)}} style={[styles.officialChoice,officialId===official.id&&styles.officialChoiceSelected]}>
                    <Text style={styles.officialName}>{official.full_name}</Text><Text style={styles.officialPosition}>{official.position}</Text>
                  </Pressable>
                )) : null}
              </> : null}
              <FormField label="Reason for visit" hint="Describe what you need help with. Your appointment time is assigned by the barangay." maxLength={2000} multiline style={styles.reasonInput} placeholder="e.g. Certificate pickup or consultation" value={reason} onChangeText={setReason} editable={!loading} />
              <Text style={styles.fieldLabel}>Preferred date</Text>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel={date ? `Preferred date: ${formatHumanDate(date)}. Change date.` : 'Select a preferred date'}
                disabled={loading}
                onPress={() => setDatePickerVisible(true)}
                style={({ pressed }) => [styles.dateButton, pressed && !loading && { opacity: 0.9 }]}>
                <Ionicons name="calendar-outline" size={22} color={primary} />
                <Text style={[styles.dateButtonText, !date && styles.dateButtonPlaceholder]}>
                  {date ? formatHumanDate(date) : 'Select a date'}
                </Text>
                <Ionicons name="chevron-forward" size={20} color={textSecondary} />
              </Pressable>
              {date ? <Pressable accessibilityRole="button" style={styles.retryControl} accessibilityLabel="Refresh appointment availability" accessibilityState={{ disabled: checking || loading, busy: checking }} onPress={() => void loadAvailability()} disabled={checking || loading}>
                <Text style={styles.infoText}>{checking ? 'Checking availability...' : availabilityError || (currentAvailability?.settings.is_unavailable ? currentAvailability.settings.unavailable_note : currentAvailability ? `${currentAvailability.available_count} remaining slots on this date (Asia/Manila). ${currentAvailability.available_count === 0 ? 'Choose another available date. Your selected date will not be changed automatically.' : 'Time is assigned automatically.'}` : 'Tap to check availability.')}</Text>
              </Pressable> : null}
              {currentAvailability?.announcements.map((notice) => <Text key={notice.id} style={styles.infoText}>{notice.message}</Text>)}
              {currentAvailability && !currentAvailability.settings.is_unavailable ? <>
                <Text style={styles.fieldLabel}>Office slots · {currentAvailability.duration_minutes} minutes</Text>
                <Text style={styles.infoText}>Availability preview. The server assigns your time when you book.</Text>
                <View style={styles.slotGrid}>{currentAvailability.slots.map(slot => <View key={slot.start} accessibilityLabel={`${displayTime(slot.start)} to ${displayTime(slot.end)}, ${slot.available ? 'available' : 'unavailable'}`} style={[styles.slot, !slot.available && styles.slotUnavailable]}><Text style={styles.slotText}>{displayTime(slot.start)} – {displayTime(slot.end)}</Text><Text style={styles.infoText}>{slot.available ? 'Available' : 'Unavailable'}</Text></View>)}</View>
              </> : null}
              <Card style={styles.infoCard}>
                <View style={styles.infoRow}>
                  <View style={styles.infoIcon}>
                    <Ionicons name="time-outline" size={22} color="#FFFFFF" />
                  </View>
                  <View style={styles.infoCopy}>
                    <Text style={styles.infoTitle}>Automatic time assignment</Text>
                    <Text style={styles.infoText}>Your appointment time will be assigned automatically based on available barangay slots.</Text>
                  </View>
                </View>
              </Card>
            </>
          ) : (
            <>
              <Text style={styles.reviewHeading}>Review Appointment</Text>
              <Text style={styles.reviewSub}>Please check the details before submitting.</Text>
              <Card style={styles.summaryCard}>
                <Text style={styles.summaryTitle}>Appointment Summary</Text>
                {officials.find((official)=>official.id===officialId) ? <View style={styles.summaryRow}><Ionicons name="person-outline" size={22} color={textSecondary} /><View style={styles.summaryCopy}><Text style={styles.summaryLabel}>Official</Text><Text style={styles.summaryValue}>{officials.find((official)=>official.id===officialId)?.full_name} · {officials.find((official)=>official.id===officialId)?.position}</Text></View></View> : null}
                <View style={styles.summaryRow}>
                  <Ionicons name="calendar-outline" size={22} color={textSecondary} />
                  <View style={styles.summaryCopy}>
                    <Text style={styles.summaryLabel}>Date</Text>
                    <Text style={styles.summaryValue}>{formatHumanDate(date)}</Text>
                  </View>
                </View>
                <View style={styles.summaryDivider} />
                <View style={styles.summaryRow}>
                  <Ionicons name="time-outline" size={22} color={textSecondary} />
                  <View style={styles.summaryCopy}>
                    <Text style={styles.summaryLabel}>Time</Text>
                    <Text style={styles.summaryValue}>To be assigned automatically</Text>
                  </View>
                </View>
                <View style={styles.summaryDivider} />
                <View style={styles.summaryRow}>
                  <Ionicons name="document-text-outline" size={22} color={textSecondary} />
                  <View style={styles.summaryCopy}>
                    <Text style={styles.summaryLabel}>Reason</Text>
                    <Text style={styles.summaryValue}>{reason.trim()}</Text>
                  </View>
                </View>
              </Card>
            </>
          )}
          {!reviewing && !canContinue ? <FormNotice message="Choose an eligible official, describe your visit, and select a preferred date. Availability must finish loading before you continue." /> : null}
          <PrimaryButton
            label={reviewing ? 'Submit Appointment' : 'Continue'}
            onPress={() => { if (reviewing) void handleSubmit(); else if (canContinue) setReviewing(true) }}
            disabled={loading || !canContinue}
            loading={loading}
            style={styles.primaryButton}
          />
          {reviewing ? (
            <Pressable
              accessibilityRole="button"
              onPress={() => setReviewing(false)}
              disabled={loading}
              style={({ pressed }) => [styles.editButton, pressed && { opacity: 0.9 }]}>
              <Text style={styles.editText}>Edit</Text>
            </Pressable>
          ) : null}
        </>
      )}
      <DatePickerModal
        visible={datePickerVisible}
        selectedYmd={date}
        officialId={officialId}
        onSelect={setDate}
        onClose={() => setDatePickerVisible(false)}
      />
    </ServiceScreenShell>
  );
}

const styles = StyleSheet.create({
  referenceLabel: {...typography.caption,color:textSecondary,marginTop:16},
  referenceValue: {...typography.heading,color:primary,marginTop:4,textAlign:'center'},
  approvedBadge: {...typography.label,color:'#17663B',backgroundColor:'#DFF3E7',paddingHorizontal:16,paddingVertical:6,borderRadius:20,marginTop:12},
  slotGrid: {flexDirection:'row',flexWrap:'wrap',gap:8,marginTop:8},
  slot: {flexGrow:1,flexBasis:140,borderWidth:1,borderColor:'#BBDAC8',backgroundColor:'#F0FAF4',borderRadius:12,padding:10},
  slotUnavailable: {borderColor:border,backgroundColor:'#F0F2F5'},
  slotText: {...typography.label,color:textPrimary},
  retryControl: { ...formStyles.secondaryButton, alignItems: 'flex-start' },
  primaryButton: { ...formStyles.primarySpacing, marginTop: 22, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  sectionTitle: { ...formStyles.heading, color: textPrimary, marginBottom: 4 },
  fieldLabel: { ...formStyles.label, color: textSecondary, marginBottom: 6, marginTop: 8 },
  officialChoice: { borderWidth: 1, borderColor: border, borderRadius: 12, padding: 12, marginBottom: 8, backgroundColor: '#FFFFFF', minHeight: 52, minWidth: 48, paddingVertical: 12 },
  officialDropdown: { minHeight: 58, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', borderWidth: 1, borderColor: border, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 8, marginBottom: 8, backgroundColor: '#FFFFFF' },
  officialDropdownCopy: { flex: 1, minWidth: 0 },
  officialChoiceSelected: { borderColor: primary, backgroundColor: '#EEF4FF' },
  officialName: { ...typography.label, color: textPrimary },
  officialPosition: { ...typography.bodySmall, color: textSecondary, marginTop: 3 },
  reasonInput: { minHeight: 100, textAlignVertical: 'top' },
  dateButton: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: border, borderRadius: 12, paddingHorizontal: 16, paddingVertical: 12, minHeight: 48, minWidth: 48 },
  dateButtonText: { ...typography.button, flex: 1, color: textPrimary, flexShrink: 1, textAlign: 'center' },
  dateButtonPlaceholder: { color: textSecondary, fontWeight: '500' },
  infoCard: { marginTop: 16, backgroundColor: '#EAF2FF' },
  infoRow: { flexDirection: 'row', gap: 12, alignItems: 'flex-start' },
  infoIcon: { width: 40, height: 40, borderRadius: 20, backgroundColor: primary, alignItems: 'center', justifyContent: 'center' },
  infoCopy: { flex: 1, minWidth: 0 },
  infoTitle: { ...typography.label, color: primary },
  infoText: { ...formStyles.helper, color: textSecondary, marginTop: 4 },
  reviewHeading: { ...formStyles.reviewHeading, color: textPrimary, textAlign: 'center' },
  reviewSub: { ...formStyles.reviewIntro, color: textSecondary, textAlign: 'center', marginTop: 4, marginBottom: 14 },
  summaryCard: { gap: 2 },
  summaryTitle: { ...typography.button, color: textPrimary, marginBottom: 10 },
  summaryRow: { gap: 12, alignItems: 'flex-start', paddingVertical: 10, flexDirection: 'column' },
  summaryCopy: { minWidth: 0, flex: 0, width: '100%' },
  summaryLabel: { ...formStyles.reviewLabel, color: textSecondary },
  summaryValue: { ...formStyles.value, color: textPrimary, marginTop: 3 },
  summaryDivider: { height: 1, backgroundColor: border },
  editButton: { ...formStyles.secondaryButton, marginTop: 10, borderRadius: 12, borderWidth: 1, borderColor: primary, backgroundColor: '#FFFFFF', alignItems: 'center', justifyContent: 'center', minHeight: 48, minWidth: 48, paddingVertical: 12 },
  editText: { ...formStyles.secondaryText, color: primary },
  confirmation: { alignItems: 'center', marginTop: 18 },
  confirmIcon: { width: 72, height: 72, borderRadius: 36, backgroundColor: '#DFF3E7', alignItems: 'center', justifyContent: 'center' },
  confirmIconText: { color: success, fontSize: 36, fontWeight: '800' },
  confirmTitle: { ...typography.heading, color: textPrimary, textAlign: 'center', marginTop: 16 },
  confirmText: { ...typography.bodySmall, color: textSecondary, textAlign: 'center', marginTop: 8 },
  confirmData: { ...typography.label, color: textPrimary, marginTop: 10 },
  confirmButton: { width: '100%', marginTop: 22, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  homeButton: { ...formStyles.secondaryButton, width: '100%', marginTop: 10, borderRadius: 12, borderWidth: 1, borderColor: primary, backgroundColor: '#FFFFFF', alignItems: 'center', justifyContent: 'center', minHeight: 48, minWidth: 48, paddingVertical: 12 },
  homeButtonText: { ...formStyles.secondaryText, color: primary, flexShrink: 1, textAlign: 'center' },
})
