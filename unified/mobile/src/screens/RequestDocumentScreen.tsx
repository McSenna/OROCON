import { formStyles } from '@/src/theme/forms';
import { typography } from '@/src/theme/typography';
/**
 * OROCONNECT — submit a new document request (POST document/create with user_id).
 *
 * Logic preserved: GET /documents/types, POST /document/create
 * { user_id, document_type, purpose }. Visual alignment only.
 */

import type { CompositeScreenProps } from '@react-navigation/native';
import { useFocusEffect } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { isAxiosError } from 'axios';
import { useCallback, useRef, useState } from 'react';
import {
  ActivityIndicator,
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
import { ServiceScreenShell } from '@/src/components/services/ServiceScreenShell';
import { useAuth } from '@/src/context/AuthContext';
import { useVerificationAccess } from '@/src/hooks/useVerificationAccess';
import type { AuthenticatedStackParamList, DocumentsStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { accent, border, muted, primary, success, surface, textPrimary, textSecondary } from '@/src/theme/colors';
import { globalStyles } from '@/src/theme/styles';
import type {
  CreateDocumentApiResponse,
  DocumentTypeOption,
  DocumentTypesApiResponse,
} from '@/src/types/document';
import type { ApiResponse } from '@/src/types/user';
import { documentRetry } from '@/src/utils/documentWorkflow';
import { isPurposeComplete, purposeRequestFields, resetPurposeOnTypeChange, resolvePurposeLabel } from '@/src/utils/documentPurposeWorkflow';
import { getSessionEpoch } from '@/src/utils/sessionBoundary';
import { documentAvailability } from '@/src/utils/documentAvailability';

type Props = CompositeScreenProps<
  NativeStackScreenProps<DocumentsStackParamList, 'RequestDocument'>,
  NativeStackScreenProps<AuthenticatedStackParamList>
>;

export function RequestDocumentScreen({ navigation }: Props) {
  const { user, signOut, sessionEpoch } = useAuth();
  const { canRequestDocuments, gateMessage } = useVerificationAccess();
  const submitLock = useRef(false);
  const active = useRef(false);
  const focusEpoch = useRef(0);
  const typesGeneration = useRef(0);
  const submitGeneration = useRef(0);
  const typesController = useRef<AbortController | null>(null);
  const submitController = useRef<AbortController | null>(null);
  const retry = useRef<ReturnType<typeof documentRetry> | null>(null);
  const [documentTypes, setDocumentTypes] = useState<DocumentTypeOption[]>([]);
  const [selectedType, setSelectedType] = useState<DocumentTypeOption | null>(null);
  const [purposeCode, setPurposeCode] = useState('');
  const [customPurpose, setCustomPurpose] = useState('');
  const [purposeMenuOpen, setPurposeMenuOpen] = useState(false);
  const [applicationType, setApplicationType] = useState<'new' | 'renewal'>('new');
  const [businessName, setBusinessName] = useState('');
  const [businessLocation, setBusinessLocation] = useState('');
  const [ownerManager, setOwnerManager] = useState('');
  const [postalAddress, setPostalAddress] = useState('');
  const [loadingTypes, setLoadingTypes] = useState(true);
  const [loading, setLoading] = useState(false);
  const [reviewing, setReviewing] = useState(false);
  const [submitted, setSubmitted] = useState<{ id?: number; status?: string } | null>(null);
  const isBusinessClearance = selectedType?.name?.toLowerCase() === 'barangay business clearance';
  const purposeText = resolvePurposeLabel(selectedType, purposeCode, customPurpose);
  const selectedPurpose = selectedType?.purpose_options?.find((option) => option.value === purposeCode);
  const purposeComplete = isPurposeComplete(selectedType, purposeCode, customPurpose);
  const serviceAvailability = documentAvailability(selectedType);

  const loadTypes = useCallback(async () => {
    if (!active.current || focusEpoch.current !== getSessionEpoch()) return;
    const token = ++typesGeneration.current;
    typesController.current?.abort();
    const controller = new AbortController();
    typesController.current = controller;
    const current = () => active.current && token === typesGeneration.current && focusEpoch.current === getSessionEpoch();
    setLoadingTypes(true);
    try {
      const res = await api.get<DocumentTypesApiResponse>('/documents/types', { signal: controller.signal });
      if (!current()) return;
      if (!res.data.success) throw new Error(res.data.message || 'Could not load document types.');
      const list = Array.isArray(res.data?.data?.document_types)
        ? res.data.data.document_types
        : [];
      setDocumentTypes(list);
      setSelectedType((prev) => {
        return list.find((type) => type.id === prev?.id) ?? list[0] ?? null;
      });
    } catch (error) {
      if (!current() || (isAxiosError(error) && (error.code === 'ERR_CANCELED' || error.response?.status === 401))) return;
      setDocumentTypes([]);
      setSelectedType(null);
      Alert.alert('Could not load types', 'Unable to load document types. Pull to retry later.');
    } finally {
      if (current()) setLoadingTypes(false);
    }
  }, []);

  useFocusEffect(useCallback(() => {
    if (sessionEpoch !== getSessionEpoch()) return;
    active.current = true;
    focusEpoch.current = getSessionEpoch();
    setLoading(false);
    void loadTypes();
    return () => {
      active.current = false;
      typesGeneration.current += 1;
      submitGeneration.current += 1;
      typesController.current?.abort();
      submitController.current?.abort();
      submitLock.current = false;
    };
  }, [loadTypes, sessionEpoch]));

  const handleSubmit = async () => {
    if (!active.current || focusEpoch.current !== getSessionEpoch() || submitLock.current) return;
    if (!user) {
      void signOut();
      return;
    }

    const purposeFields = purposeRequestFields(selectedType, purposeCode, customPurpose);
    if (!selectedType?.name || !purposeFields) {
      Alert.alert('Purpose required', 'Select a listed purpose and complete the custom field when requested.');
      return;
    }
    if (!serviceAvailability.ready || !selectedType.policy?.configured || !selectedType.fee?.id) {
      Alert.alert('Service not ready', 'Approved requirements and a current fee must be available. Reload the catalogue before requesting.');
      return;
    }
    if (isBusinessClearance && [businessName, businessLocation, ownerManager, postalAddress].some((value) => !value.trim())) {
      Alert.alert('Business information required', 'Complete all business information fields before submitting.');
      return;
    }

    if (!canRequestDocuments) {
      navigation.navigate('MainTabs', { screen: 'ProfileTab', params: { screen: 'VerificationCenter' } });
      return;
    }

    submitLock.current = true;
    const token = ++submitGeneration.current;
    const controller = new AbortController();
    submitController.current = controller;
    const current = () => active.current && token === submitGeneration.current && focusEpoch.current === getSessionEpoch();
    setLoading(true);
    try {
      // Send canonical name from /documents/types (backend also accepts id / case variants).
      const payload = {
        user_id: user.id,
        document_type: selectedType.name,
        expected_policy_sha256: selectedType.policy.sha256,
        ...(selectedType.fee?.id ? { expected_fee_version: selectedType.fee.id } : {}),
        ...purposeFields,
        ...(isBusinessClearance ? {
          application_type: applicationType,
          business_name: businessName.trim(),
          business_location: businessLocation.trim(),
          owner_manager: ownerManager.trim(),
          postal_address: postalAddress.trim(),
        } : {}),
      };
      retry.current = documentRetry(retry.current, payload);
      const res = await api.post<CreateDocumentApiResponse>('/document/create', { ...payload, request_key: retry.current.key }, { signal: controller.signal });
      if (!current()) return;
      const data = res.data;

      if (data.success) {
        retry.current = null;
        setPurposeCode('');
        setCustomPurpose('');
        setPurposeMenuOpen(false);
        setApplicationType('new');
        setBusinessName('');
        setBusinessLocation('');
        setOwnerManager('');
        setPostalAddress('');
        setReviewing(false);
        setSubmitted({ id: data.data?.request?.id, status: data.data?.request?.status ?? 'pending' });
      } else {
        setReviewing(false);
        Alert.alert('Request not submitted', data.message || 'Could not submit your request. Please try again.');
      }
    } catch (err) {
      if (!current() || (isAxiosError(err) && (err.code === 'ERR_CANCELED' || err.response?.status === 401))) return;
      let message = 'Network error. Check API URL and server.';
      if (isAxiosError(err)) {
        const body = err.response?.data as
          | (ApiResponse & { data?: { errors?: string[]; allowed_document_types?: string[] } })
          | CreateDocumentApiResponse
          | undefined;
        if (body && typeof body.message === 'string') {
          message = body.message;
          const errors = body.data && Array.isArray((body.data as { errors?: string[] }).errors)
            ? (body.data as { errors: string[] }).errors
            : [];
          if (__DEV__ && errors.length > 0) {
            message = `${message}\n${errors.join('\n')}`;
          }
        } else if (err.message) {
          message = err.message;
        }
      } else if (err instanceof Error && err.message) {
        message = err.message;
      }
      setReviewing(false);
      Alert.alert('Request not submitted', message);
    } finally {
      if (current()) { submitLock.current = false; setLoading(false); }
    }
  };

  return (
    <ServiceScreenShell hideTabBar>
      <AppHeader title="Request a Document" subtitle="Choose a document and tell us what it is for." onBack={() => navigation.goBack()} />
      {!canRequestDocuments ? <FormNotice error message={gateMessage ?? 'Complete the required identity review before requesting documents.'} /> : null}

      {submitted ? (
        <Card style={styles.successCard}>
          <View style={styles.successIcon}><Text style={styles.successIconText}>✓</Text></View>
          <Text style={styles.successTitle}>Request Submitted</Text>
          <Text style={styles.successText}>{submitted.status === 'approved' ? 'Automatically approved for document preparation. This is not issuance or release. Wait for your pickup notice.' : 'Your request is pending required information or eligibility review. Approval has not been granted.'}</Text>
          {submitted.id ? <Text style={styles.reference}>Reference #{submitted.id}</Text> : null}
          <PrimaryButton label="View My Requests" onPress={() => navigation.navigate('MyRequests')} style={styles.successButton} />
        </Card>
      ) : null}

      {!submitted ? <StepIndicator current={reviewing ? 2 : 1} total={3} labels={['Details', 'Review', 'Complete']} /> : null}

      {!submitted && !reviewing && <>
      <Text accessibilityRole="header" style={styles.sectionTitle}>Request Details</Text>
      {selectedType && !loadingTypes && !serviceAvailability.ready ? <Card><Text accessibilityRole="header" style={styles.sectionTitle}>Service configuration pending</Text><Text style={styles.purposeNote}>{serviceAvailability.message} The barangay must configure the approved policy before accepting this request.</Text><Pressable accessibilityRole="button" accessibilityLabel="Refresh document availability" onPress={() => void loadTypes()} style={styles.editButton}><Text style={styles.editButtonText}>Refresh availability</Text></Pressable></Card> : null}
      {selectedType && <Card><Text>Requirements: {selectedType.policy?.configured ? selectedType.policy.version : 'Awaiting approved policy'}</Text>
        <Text>Fee: {selectedType.fee ? `PHP ${(selectedType.fee.amount_centavos / 100).toFixed(2)}` : 'Not configured'}</Text>
        <Text>Total amount due: {selectedType.fee ? `PHP ${(selectedType.fee.amount_centavos / 100).toFixed(2)}` : 'Not configured'}</Text>
        <Text>Payment method: Pay upon pickup</Text>
        <Text>Payment location: Barangay Hall</Text>
        {selectedType.fee?.amount_centavos === 0 && <Text>Free document. No payment confirmation is required.</Text>}
        {(selectedType.policy?.supporting_requirements ?? []).map(item => <Text key={item.id}>{item.label}</Text>)}
        <Text>Registered applicant information (read only)</Text>
        {selectedType.applicant ? <>
          {Object.entries(selectedType.applicant.fields).filter(([key]) => !['masterlist_status', 'verification_status'].includes(key)).map(([key, value]) => <Text key={key}>{key.replace(/_/g, ' ')}: {value || 'Not recorded'}</Text>)}
          <Text>{selectedType.applicant.correction_instructions}</Text>
        </> : <Text>Your verified profile will be checked by the server. Missing required details require an authorized profile correction.</Text>}
        <Text>Representative collection: {selectedType.policy?.representatives_allowed ? 'Subject to approved checks' : 'Not authorized'}</Text></Card>}
      <Text style={globalStyles.label}>Document type</Text>
      {loadingTypes ? (
        <View style={globalStyles.loadingRow}>
          <ActivityIndicator color={accent} />
          <Text style={globalStyles.loadingText}>Loading types…</Text>
        </View>
      ) : documentTypes.length === 0 ? (
        <Pressable accessibilityRole="button" accessibilityLabel="Retry loading document types" onPress={() => void loadTypes()} style={styles.editButton}>
          <Text style={globalStyles.buttonOutlineText}>Retry loading types</Text>
        </Pressable>
      ) : (
        <View style={{ gap: 8, marginBottom: 4 }}>
          {documentTypes.map((t) => {
            const selected = selectedType?.id === t.id;
            return (
              <Pressable
                key={t.id}
                accessibilityRole="button"
              accessibilityLabel={t.name}
                accessibilityState={{ selected, disabled: loading }}
                onPress={() => {
                  const reset = resetPurposeOnTypeChange(t);
                  setSelectedType(reset.selectedType);
                  setPurposeCode(reset.purposeCode);
                  setCustomPurpose(reset.customPurpose);
                  setPurposeMenuOpen(reset.purposeMenuOpen);
                }}
                disabled={loading}
                style={({ pressed }) => [
                  styles.typeOption,
                  {
                    borderColor: selected ? accent : border,
                    backgroundColor: selected ? '#EAF2FF' : surface,
                  },
                  pressed && !loading && { opacity: 0.9 },
                ]}>
                <Text style={[styles.typeName, selected && styles.typeNameSelected]}>
                  {t.name}
                </Text>
                <Text style={styles.typeDescription}>{documentAvailability(t).ready ? 'Available' : 'Configuration pending'} · {documentAvailability(t).message}</Text>
                {t.description ? (
                  <Text style={styles.typeDescription}>{t.description}</Text>
                ) : null}
              </Pressable>
            );
          })}
        </View>
      )}
      </>}

      {!submitted && !reviewing && selectedType ? (
        <View style={styles.purposeField}>
          <Text style={globalStyles.label} accessibilityRole="text">Purpose (required)</Text>
          {documentTypes.some((type) => type.purposes_provisional) ? (
            <Text style={styles.purposeNote}>Suggested purposes are provisional and pending barangay confirmation.</Text>
          ) : null}
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={`Purpose, ${purposeText || 'not selected'}`}
            accessibilityState={{ expanded: purposeMenuOpen, disabled: loading || !selectedType.purpose_options?.length }}
            onPress={() => setPurposeMenuOpen((open) => !open)}
            disabled={loading || !selectedType.purpose_options?.length}
            style={styles.purposeSelect}>
            <Text style={purposeText ? styles.purposeSelectText : styles.purposePlaceholder}>
              {selectedPurpose?.label ?? 'Select a purpose'}
            </Text>
            <Text style={styles.purposeChevron}>{purposeMenuOpen ? '^' : 'v'}</Text>
          </Pressable>
          {purposeMenuOpen ? (
            <View accessibilityRole="radiogroup" accessibilityLabel="Available purposes" style={styles.purposeOptions}>
              {(selectedType.purpose_options ?? []).map((option) => (
                <Pressable
                  key={option.value}
                  accessibilityRole="radio"
                  accessibilityLabel={option.label}
                  accessibilityState={{ selected: purposeCode === option.value }}
                  onPress={() => {
                    setPurposeCode(option.value);
                    setCustomPurpose('');
                    setPurposeMenuOpen(false);
                  }}
                  disabled={loading}
                  style={styles.purposeOption}>
                  <Text style={styles.purposeOptionText}>{option.label}</Text>
                </Pressable>
              ))}
            </View>
          ) : null}
          {selectedPurpose?.custom ? (
            <FormField label="Specify purpose" maxLength={2000} multiline style={[globalStyles.inputMultiline, { minHeight: 88 }]} placeholder="Enter your purpose" value={customPurpose} onChangeText={setCustomPurpose} editable={!loading} />
          ) : null}
        </View>
      ) : null}
      {!submitted && !reviewing && isBusinessClearance ? (
        <Card style={styles.businessCard}>
          <Text style={styles.reviewLabel}>Business Information</Text>
          <Text style={globalStyles.label}>Application Type</Text>
          <View style={styles.applicationRow}>
            {(['new', 'renewal'] as const).map((type) => (
              <Pressable key={type} accessibilityRole="radio" accessibilityLabel={type === 'new' ? 'New business application' : 'Business renewal'} accessibilityState={{ checked: applicationType === type }} onPress={() => setApplicationType(type)} style={[styles.applicationOption, applicationType === type && styles.applicationOptionSelected]}>
                <Text style={styles.applicationOptionText}>{type === 'new' ? 'New' : 'Renewal'}</Text>
              </Pressable>
            ))}
          </View>
          <FormField label="Business Name" hint="Required for business clearance." value={businessName} onChangeText={setBusinessName} editable={!loading} />
          <FormField label="Business Location" hint="Required for business clearance." value={businessLocation} onChangeText={setBusinessLocation} editable={!loading} />
          <FormField label="Owner / Manager" hint="Required for business clearance." value={ownerManager} onChangeText={setOwnerManager} editable={!loading} />
          <FormField label="Postal Address" hint="Required for business clearance." value={postalAddress} onChangeText={setPostalAddress} editable={!loading} />
        </Card>
      ) : null}

      {!submitted && reviewing ? (
        <Card style={styles.reviewCard}>
          <Text style={styles.reviewLabel}>Review request</Text>
          <Text style={styles.reviewTitle}>{selectedType?.name}</Text>
          <ReviewRow label="Current configured fee" value={selectedType?.fee ? `PHP ${(selectedType.fee.amount_centavos / 100).toFixed(2)}` : 'Not configured — staff review required'} />
          <ReviewRow label="Total amount due" value={selectedType?.fee ? `PHP ${(selectedType.fee.amount_centavos / 100).toFixed(2)}` : 'Not configured'} />
          <ReviewRow label="Payment method" value="Pay upon pickup" />
          <ReviewRow label="Payment location" value="Barangay Hall" />
          <Text style={styles.reviewCaption}>Purpose</Text>
          <Text style={styles.reviewValue}>{purposeText}</Text>
          {isBusinessClearance ? <>
            <ReviewRow label="Application type" value={applicationType === 'new' ? 'New' : 'Renewal'} />
            <ReviewRow label="Business name" value={businessName.trim() || 'Not provided'} />
            <ReviewRow label="Business location" value={businessLocation.trim() || 'Not provided'} />
            <ReviewRow label="Owner / manager" value={ownerManager.trim() || 'Not provided'} />
            <ReviewRow label="Postal address" value={postalAddress.trim() || 'Not provided'} />
          </> : null}
          <Text style={styles.reviewNote}>Please confirm these details before submitting your request.</Text>
        </Card>
      ) : null}

      {loading ? (
        <View style={globalStyles.loadingRow}>
          <ActivityIndicator color={accent} />
          <Text style={globalStyles.loadingText}>Submitting…</Text>
        </View>
      ) : null}

      {!submitted && !reviewing && !purposeComplete ? <FormNotice message="Choose a listed purpose. If it asks for details, complete the purpose field before continuing." /> : null}
      {!submitted ? <PrimaryButton
        label={reviewing ? 'Submit Request' : 'Continue'}
        onPress={() => {
          if (reviewing) void handleSubmit();
          else if (selectedType?.name && purposeComplete && serviceAvailability.ready) setReviewing(true);
        }}
        disabled={!canRequestDocuments || loading || loadingTypes || !selectedType || !purposeComplete || !serviceAvailability.ready}
        loading={loading}
        style={styles.primaryButton}
      /> : null}
      {!submitted && reviewing ? <Pressable
        accessibilityRole="button"
        onPress={() => setReviewing(false)}
        disabled={loading}
        style={({ pressed }) => [styles.editButton, pressed && { opacity: 0.9 }]}>
        <Text style={styles.editButtonText}>Edit</Text>
      </Pressable> : null}
    </ServiceScreenShell>
  );
}

const styles = StyleSheet.create({
  primaryButton: { ...formStyles.primarySpacing, marginTop: 22, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  sectionTitle: { ...formStyles.heading, color: textPrimary, marginBottom: 4 },
  typeOption: { justifyContent: 'center', borderRadius: 12, borderWidth: 1, paddingVertical: 12, paddingHorizontal: 14, minHeight: 48, minWidth: 48 },
  typeName: { ...typography.bodySmall, color: textPrimary, flex: undefined, flexShrink: 1 },
  typeNameSelected: { fontWeight: '700' },
  typeDescription: { ...typography.bodySmall, color: muted, marginTop: 4 },
  purposeField: { gap: 8, marginTop: 14 },
  purposeNote: { ...typography.bodySmall, color: muted },
  purposeSelect: { minHeight: 52, borderWidth: 1, borderColor: border, borderRadius: 12, paddingHorizontal: 14, backgroundColor: surface, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 12, gap: 8 },
  purposeSelectText: { ...typography.bodySmall, color: textPrimary, flex: 1 },
  purposePlaceholder: { ...typography.bodySmall, color: muted, flex: 1 },
  purposeChevron: { ...typography.bodySmall, color: muted, marginLeft: 12 },
  purposeOptions: { borderWidth: 1, borderColor: border, borderRadius: 12, overflow: 'hidden', backgroundColor: surface, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  purposeOption: { justifyContent: 'center', paddingHorizontal: 14, paddingVertical: 10, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: border, minHeight: 48, minWidth: 48 },
  purposeOptionText: { ...typography.bodySmall, color: textPrimary, flexShrink: 1, textAlign: 'center' },
  successCard: { ...formStyles.successCard, alignItems: 'center', marginTop: 16 },
  successIcon: { ...formStyles.successIcon, width: 72, height: 72, borderRadius: 36, backgroundColor: '#DFF3E7', alignItems: 'center', justifyContent: 'center', marginBottom: 12 },
  successIconText: { color: success, fontSize: 36, fontWeight: '800' },
  successTitle: { ...typography.heading, color: textPrimary, textAlign: 'center' },
  successText: { ...typography.bodySmall, color: textSecondary, textAlign: 'center', marginTop: 8 },
  reference: { ...typography.label, color: primary, marginTop: 12 },
  successButton: { width: '100%', marginTop: 20, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  reviewCard: { marginTop: 16 },
  reviewLabel: { ...formStyles.reviewLabel, color: textSecondary, textTransform: 'uppercase' },
  reviewTitle: { ...typography.button, color: textPrimary, marginTop: 8 },
  reviewCaption: { ...formStyles.reviewLabel, color: textSecondary, marginTop: 18 },
  reviewValue: { ...formStyles.value, color: textPrimary, marginTop: 4 },
  reviewNote: { ...typography.bodySmall, color: textSecondary, marginTop: 18 },
  businessCard: { marginTop: 16 },
  applicationRow: { flexDirection: 'row', gap: 8, marginBottom: 12, flexWrap: 'wrap' },
  applicationOption: { flex: 1, borderWidth: 1, borderColor: border, borderRadius: 10, paddingVertical: 10, alignItems: 'center', backgroundColor: surface, minHeight: 52, minWidth: 48, paddingHorizontal: 12 },
  applicationOptionSelected: { borderColor: accent, backgroundColor: '#EAF2FF' },
  applicationOptionText: { color: textPrimary, fontWeight: '700', flexShrink: 1, textAlign: 'center' },
  editButton: { ...formStyles.secondaryButton, marginTop: 10, borderRadius: 12, borderWidth: 1, borderColor: primary, backgroundColor: surface, alignItems: 'center', justifyContent: 'center', minHeight: 48, minWidth: 48, paddingVertical: 12 },
  editButtonText: { ...formStyles.secondaryText, color: primary, flexShrink: 1, textAlign: 'center' },
})
