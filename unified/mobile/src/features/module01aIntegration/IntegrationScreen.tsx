import React, { useEffect, useRef, useState } from 'react';
import { AppState, Button, Pressable, ScrollView, Text, TextInput, View, type ButtonProps } from 'react-native';
import type { CaptureImage } from '../registrationIntake/captureImagePolicy';
import { IntegrationClient } from './client';
import { registrationSubmissionOutcome } from './submissionOutcome';
import { changedIdentity, consent, DETAIL_FIELDS, editField, initialReview, REASONS, validateReview, type ReviewState, type Notices } from '../registrationIntake/review/reviewModel';

import { RegistrationFrame } from '../registrationIntake/original/RegistrationFrame';
import { styles } from '../registrationIntake/original/registrationStyles';
import { applyAccount, type RegistrationAccount } from '../registrationIntake/original/accountDraft';
import { Ionicons } from '@expo/vector-icons';
import { accent } from '../../theme/colors';
import { ManualFacePhoto } from '../registrationIntake/original/ManualFacePhoto';
function RegistrationAction({ title, disabled, onPress, accessibilityLabel }: ButtonProps) {
  return <Pressable accessibilityRole="button" accessibilityLabel={accessibilityLabel ?? title} accessibilityState={{ disabled: !!disabled }}
    disabled={disabled} onPress={onPress} style={[styles.continueBtn, disabled && { opacity: 0.5 }]}><Text style={styles.continueBtnText}>{title}</Text></Pressable>;
}
const LABELS: Record<typeof DETAIL_FIELDS[number], string> = { first_name: 'First Name', middle_name: 'Middle Name', last_name: 'Last Name', suffix: 'Suffix', email: 'Email Address', phone_number: 'Phone Number', birthdate: 'Birthdate (YYYY-MM-DD)', place_of_birth: 'Place of Birth', gender: 'Gender', house_no: 'House Number', address: 'Address', purok: 'Purok', id_number: 'ID Number' };
const PERSONAL_FIELDS = DETAIL_FIELDS.filter(field => field !== 'email');
const REASON_LABELS = { ocr_reading_error: 'The text was read incorrectly', information_changed: 'My information has changed', not_on_id: 'This information is not on my ID', other: 'Another correction' };

/** Shared evidence-bound controller; original branding is enabled for admitted registration. */
export function IntegrationScreen({ enabled, onContinueKyc, captured, configuredClient, initialNotices, resumedReview, restored = false, accountMemory, onBack, onNativePermissionActivity }: { enabled: boolean; onContinueKyc?: (mode?: 'manual' | 'enhanced') => void;
  onNativePermissionActivity?: (active: boolean) => void;
  restored?: boolean; accountMemory?: { current: RegistrationAccount | null }; onBack?: () => void;
  configuredClient?: IntegrationClient; initialNotices?: Notices; resumedReview?: ReviewState;
  captured?: { idType: 'national_id' | 'postal_id' | 'drivers_license'; image: CaptureImage; images?: readonly CaptureImage[]; profileId?: string; confirmed: boolean;
    owns: (image: CaptureImage) => boolean; clear: () => void } }) {
  const genuine = !!configuredClient && !configuredClient.syntheticOnly;
  const account = useRef(accountMemory?.current ?? undefined);
  const [step, setStep] = useState(resumedReview ? 3 : 1);
  useEffect(() => { if (accountMemory) accountMemory.current = null; }, [accountMemory]);
  const client = useRef<IntegrationClient | null>(null); const epoch = useRef(0);
  const [state, setState] = useState<ReviewState>(() => resumedReview ?? applyAccount({ ...initialReview(), ...(initialNotices ? { notices: initialNotices } : {}) }, account.current));
  const [password, setPassword] = useState(account.current?.password ?? ''); const [confirmation, setConfirmation] = useState(account.current?.confirmPassword ?? ''); const [otp, setOtp] = useState('');
  const [message, setMessage] = useState(genuine ? 'Capture and OTP do not approve identity; trusted server verification is required.' : 'Synthetic only. No real IDs. No activation.'); const [busy, setBusy] = useState(false);
  const [kycReady, setKycReady] = useState(false);
  const [submissionMode, setSubmissionMode] = useState<'approved' | 'manual' | 'enhanced'>('enhanced');
  const [photoPolicy, setPhotoPolicy] = useState<{ notice_version: string; notice_body: string; notice_sha256: string } | null | undefined>();
  const [photoConsent, setPhotoConsent] = useState(false), [photoRecorded, setPhotoRecorded] = useState(false);
  const nativePermissionUntil = useRef(0);
  const permissionTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const retireForPrivacy = useRef<() => void>(() => {});
  // Presentation state only. The client and server independently enforce the
  // sealed review, challenge expiry, single use and pending-only commit.
  const stamp = JSON.stringify([state.binding, state.details, state.reasons, state.notices, state.uploadAccepted, state.finalAccepted, state.informationConfirmed]);
  const [confirmedStamp, setConfirmedStamp] = useState<string | null>(null);
  // Step 2 Gmail proof is bound to the normalized email (and, on the server, to
  // the draft). Editing other fields keeps it; changing the email retires it.
  const emailKey = (state.details.email ?? '').trim().toLowerCase();
  const [issuedEmail, setIssuedEmail] = useState<string | null>(null);
  const [verifiedEmail, setVerifiedEmail] = useState<string | null>(null);
  useEffect(() => { setConfirmedStamp(null); }, [stamp]);
  useEffect(() => { setOtp(''); }, [emailKey]);
  useEffect(() => {
    if (enabled) client.current = configuredClient ?? new IntegrationClient(true);
    const retire = () => { epoch.current++; account.current = undefined; if (accountMemory) accountMemory.current = null; client.current?.reset(); };
    retireForPrivacy.current = () => {
      retire(); setKycReady(false); setState(initialReview()); setPhotoPolicy(undefined); setPhotoConsent(false); setPhotoRecorded(false); setPassword(''); setConfirmation(''); setOtp(''); setBusy(false); setMessage('Interrupted. Memory cleared; reconcile pending requests before restarting.');
    };
    const subscription = AppState.addEventListener('change', value => { if (value !== 'active') {
      if (Date.now() < nativePermissionUntil.current) return;
      retireForPrivacy.current();
    } });
    return () => { subscription.remove(); if (permissionTimer.current) clearTimeout(permissionTimer.current); retire(); };
  }, [enabled, configuredClient, accountMemory]);
  useEffect(() => {
    if (!restored || step !== 3 || !client.current || photoPolicy !== undefined) return;
    let active = true; const current = epoch.current;
    const c = client.current;
    void c.manualPhotoPolicy().then(async p => {
      const recorded = p ? await c.manualPhotoStatus() : false;
      if (active && current === epoch.current) { setPhotoRecorded(recorded); setPhotoPolicy(p); }
    })
      .catch(() => { if (active && current === epoch.current) setMessage('Manual photo policy unavailable. No photo collection has started.'); });
    return () => { active = false; };
  }, [restored, step, photoPolicy]);
  const act = async (work: (c: IntegrationClient) => Promise<string>) => {
    if (!client.current || busy) return; const current = epoch.current; setBusy(true);
    try { const value = await work(client.current); if (current === epoch.current) setMessage(value); }
    catch (error) { if (current === epoch.current) setMessage(error instanceof Error ? error.message : 'Operation denied.'); }
    finally { if (current === epoch.current) setBusy(false); }
  };
  if (!enabled) return <View><Text>Synthetic integration disabled. No network requests.</Text></View>;
  const correcting = (configuredClient ?? client.current)?.isCorrection === true;
  const errors = validateReview(state, password, confirmation, new Date().toISOString().slice(0, 10), !correcting);
  const Action = restored ? RegistrationAction : Button;
  const emailVerified = verifiedEmail === emailKey && client.current?.isEmailVerified?.(state.details.email ?? '') === true;
  const otpControls = <>
    <Action disabled={busy || !!errors.email || emailVerified} title={genuine ? (issuedEmail === emailKey ? 'Resend Gmail code' : 'Send Gmail code') : 'Issue fake local email OTP'} onPress={() => { const target = emailKey; void act(async c => {
      const operationEpoch = epoch.current; await c.requestOtp(state);
      if (operationEpoch !== epoch.current) throw Error('Interrupted email request; reconcile before continuing.');
      setIssuedEmail(target); setVerifiedEmail(null); return genuine ? 'A six-digit code was sent to this Gmail address. Enter it below.' : 'Read private synthetic inbox on laptop. No email sent.';
    }); }} />
    <TextInput accessibilityLabel={genuine ? 'Email verification code' : 'Synthetic OTP'} placeholder={genuine ? 'Six-digit Gmail code' : 'Six-digit test code'} secureTextEntry keyboardType="number-pad" value={otp} editable={!busy && !emailVerified} onChangeText={value => setOtp(value.replace(/\D/g, '').slice(0, 6))} style={restored ? [styles.fieldBox, styles.fieldInput] : undefined} />
    <Action disabled={busy || emailVerified || (restored && (issuedEmail !== emailKey || !/^[0-9]{6}$/.test(otp)))} title={genuine ? 'Verify Gmail code' : 'Verify current test OTP'} onPress={() => { const code = otp, target = emailKey; setOtp(''); void act(async c => {
      const operationEpoch = epoch.current; await c.verify(state, code);
      if (operationEpoch !== epoch.current) throw Error('Interrupted verification; reconcile before continuing.');
      setVerifiedEmail(target); return 'Gmail verified. This address is your login username.';
    }); }} />
  </>;
  const renderField = (field: typeof DETAIL_FIELDS[number]) => <View key={field}>
    <Text style={styles.fieldLabel}>{field === 'email' ? 'Gmail Address' : LABELS[field]}</Text>
    {!!state.source?.suggested_values[field] && <Text style={styles.stepNote}>{`Read from ID: ${state.source.suggested_values[field]}`}</Text>}
    <TextInput accessibilityLabel={field} editable={!busy} value={state.details[field]} autoCapitalize={field === 'email' ? 'none' : 'words'} keyboardType={field === 'email' ? 'email-address' : field === 'phone_number' ? 'phone-pad' : 'default'}
      onChangeText={value => setState(s => editField(s, field, value))} style={[styles.fieldBox, styles.fieldInput]} />
    {changedIdentity(state, field) && <View><Text>Why did you enter or correct this information?</Text>{REASONS.map(reason => <Action key={reason} disabled={busy} title={`${state.reasons[field] === reason ? '[x]' : '[ ]'} ${REASON_LABELS[reason]}`} onPress={() => setState(s => ({ ...s, reasons: { ...s.reasons, [field]: reason }, informationConfirmed: false, finalAccepted: false }))} />)}</View>}
    {!!errors[field] && <Text>{errors[field]}</Text>}
  </View>;
  const content = <View style={{ gap: 12 }}>
    {restored && <Text accessibilityLiveRegion="polite" style={styles.stepNote}>{message}</Text>}
    {(!restored || step === 1) && <>
    <Text accessibilityRole="header" style={restored ? styles.cardTitle : undefined}>{genuine ? 'Government ID & OCR' : 'Module 01A — synthetic integration only'}</Text>
    <Text>{genuine ? 'Only approved participants and document profiles. Verification and approval are decided by the server.' : 'Loopback laptop service. No genuine IDs. B1 physical capture is a separate device gate.'}</Text>
    {!restored && <Text accessibilityLiveRegion="polite">{message}</Text>}
    <Action disabled={busy} title={genuine ? "Load current registration notices" : "Load development notices"} onPress={() => { setKycReady(false); void act(async c => { const notices = await c.policy(); setState(s => ({ ...s, notices, uploadAccepted: false, finalAccepted: false })); return genuine ? 'Read both current registration purposes.' : 'Read both synthetic notices.'; }); }} />
    <Text>{state.notices?.upload_ocr.body}</Text>
    <Action disabled={busy || !state.notices} title={`${state.uploadAccepted ? '[x]' : '[ ]'} Permit ${genuine ? '' : 'synthetic '}upload/OCR`} onPress={() => setState(s => consent(s, 'upload_ocr', !s.uploadAccepted))} />
    {captured ? <Action disabled={busy || !state.uploadAccepted || !!state.source} title={genuine ? "Upload reviewed capture and extract" : "Upload reviewed synthetic capture and extract"}
      onPress={() => { setKycReady(false); void act(async c => {
        const operationEpoch = epoch.current;
        await c.start(captured.idType, state.uploadAccepted, captured.profileId);
        if (operationEpoch !== epoch.current) throw Error('Interrupted capture; reconcile before continuing.');
        const next = await c.uploadCaptures(captured.images ?? [captured.image], captured.confirmed, captured.owns);
        if (operationEpoch !== epoch.current) throw Error('Interrupted extraction; reconcile before continuing.');
        captured.clear(); setState(applyAccount(next, account.current)); account.current = undefined; return ['Captured evidence stored. Review original OCR values and complete fields.', ...c.imageQualityMessages].join(' ');
      }); }} /> : !genuine && (client.current?.availableProfiles ?? []).map(({ id_type: type }) => <Action key={type} disabled={busy || !state.uploadAccepted || !!state.source} title={`Fictional ${type} - real OCR`} onPress={() => { setKycReady(false); void act(async c => { const operationEpoch = epoch.current;
        await c.start(type, state.uploadAccepted); const next = await c.uploadAndExtract();
        if (operationEpoch !== epoch.current) throw Error('Interrupted extraction; reconcile before continuing.');
        setState(applyAccount(next, account.current)); account.current = undefined;
        return 'Review original values and complete fields.'; }); }} />)}
    {!genuine && !client.current?.availableProfiles?.some(p => p.id_type === 'postal_id') && <Text>Postal ID processing requires a configured development profile.</Text>}
    {restored && !!state.source && <>
      <Text style={styles.cardTitle}>Personal information</Text>
      <Text style={styles.infoNoticeText}>Fields were filled from your ID where readable. Correct anything inaccurate or missing. Corrected identity details are reviewed by authorized staff.</Text>
      {PERSONAL_FIELDS.map(renderField)}
      <Action title="Continue to Gmail & Account" disabled={busy || PERSONAL_FIELDS.some(f => errors[f] || errors[`corrections.${f}`])} onPress={() => setStep(2)} />
    </>}
    </>}
    {restored && step === 2 && <>
      <View style={styles.cardHeadRow}><View style={styles.cardHeadIcon}><Ionicons name="mail-outline" size={26} color={accent} /></View>
        <View style={styles.cardHeadText}><Text style={styles.cardTitle}>Gmail &amp; Account</Text><Text style={styles.cardSubtitle}>Your verified Gmail address becomes your username.</Text></View></View>
      {renderField('email')}
      <Text style={styles.stepNote} accessibilityLiveRegion="polite">{emailVerified ? 'Gmail verified. This address is your login username.' : issuedEmail === emailKey ? 'Code sent. Enter the six-digit code from your Gmail inbox.' : 'Verify this Gmail address before continuing.'}</Text>
      {otpControls}
      {correcting ? <Text>Correcting your existing account. Your password remains unchanged.</Text> : <>
        <TextInput accessibilityLabel="Password" placeholder="Create password" secureTextEntry value={password} editable={!busy} onChangeText={setPassword} style={[styles.fieldBox, styles.fieldInput]} />
        {!!errors.password && <Text>{errors.password}</Text>}
        <TextInput accessibilityLabel="Confirm password" placeholder="Confirm password" secureTextEntry value={confirmation} editable={!busy} onChangeText={setConfirmation} style={[styles.fieldBox, styles.fieldInput]} />
        {!!errors.confirmPassword && <Text>{errors.confirmPassword}</Text>}
      </>}
      <Text style={styles.infoNoticeText}>The code expires after 10 minutes and can be used once; resends are limited. Changing the Gmail address requires verifying the new address.</Text>
      <Action title="Continue to Review & Submit" disabled={busy || !emailVerified || !!errors.email || (!correcting && (!!errors.password || !!errors.confirmPassword))} onPress={() => setStep(3)} />
      <Action title="Back to ID & Details" disabled={busy} onPress={() => setStep(1)} />
    </>}
    {restored && step === 3 && <>
      <View style={styles.cardHeadRow}><View style={styles.cardHeadIcon}><Ionicons name="checkmark-circle-outline" size={26} color={accent} /></View>
        <View style={styles.cardHeadText}><Text style={styles.cardTitle}>Review &amp; Submit</Text><Text style={styles.cardSubtitle}>Check everything, accept the privacy notice and submit.</Text></View></View>
      {DETAIL_FIELDS.map(field => <View key={`summary-${field}`} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 8 }}>
        <Text style={styles.fieldLabel}>{`${LABELS[field]}${changedIdentity(state, field) ? ' (corrected)' : ''}`}</Text>
        <Text style={{ flexShrink: 1, textAlign: 'right' }}>{state.details[field] || '—'}</Text>
      </View>)}
      <Action title="Edit ID & Details" disabled={busy} onPress={() => setStep(1)} />
      <Action title="Edit Gmail & Account" disabled={busy} onPress={() => setStep(2)} />
      <Text style={styles.infoNoticeText}>The server checks your details against the official barangay Masterlist. An exact, unique, uncorrected match with verified Gmail may be approved automatically; anything else goes to authorized administrator review. No automated facial comparison, liveness test or biometric score is used.</Text>
      {photoPolicy === undefined ? <Text>Checking the current manual photo policy.</Text> : photoPolicy && !photoRecorded ? <>
        <Text>{photoPolicy.notice_body}</Text>
        <Action title={`${photoConsent ? '[x]' : '[ ]'} Permit this photo for manual staff review`} disabled={busy} onPress={() => setPhotoConsent(v => !v)} />
        {photoConsent && <ManualFacePhoto busy={busy} onNativeActivity={active => {
          onNativePermissionActivity?.(active);
          if (permissionTimer.current) clearTimeout(permissionTimer.current);
          const allowance = active ? 60000 : 1000; nativePermissionUntil.current = Date.now() + allowance;
          permissionTimer.current = setTimeout(() => { nativePermissionUntil.current = 0; if (AppState.currentState !== 'active') retireForPrivacy.current(); }, allowance);
        }}
          onUse={async (image, owns, clear) => { await act(async c => {
            await c.uploadManualPhoto(image, owns, photoPolicy); clear(); setPhotoRecorded(true);
            return 'Photo stored for manual staff review. No automated face analysis was performed.';
          }); }} />}
      </> : photoRecorded ? <Text>Face photo submitted for manual staff review.</Text> : <Text>The current authorized pathway requires manual ID and residency review without a face photo.</Text>}
    </>}
    {(!restored || (step === 3 && photoPolicy !== undefined && (!photoPolicy || photoRecorded))) && (!restored || !kycReady) && <>
    {!restored && DETAIL_FIELDS.map(field => <View key={field}>
      <Text style={restored ? styles.fieldLabel : undefined}>{restored ? LABELS[field] : field}</Text>
      {!!state.source?.suggested_values[field] && <Text style={restored ? styles.stepNote : undefined}>Original OCR: {state.source.suggested_values[field]}</Text>}
      <TextInput accessibilityLabel={field} editable={!busy} value={state.details[field]} autoCapitalize="none" onChangeText={value => setState(s => editField(s, field, value))} style={restored ? [styles.fieldBox, styles.fieldInput] : { borderWidth: 1, padding: 8 }} />
      {changedIdentity(state, field) && <View><Text>Why did you enter or correct this information?</Text>{REASONS.map(reason => <Action key={reason} disabled={busy} title={`${state.reasons[field] === reason ? '[x]' : '[ ]'} ${restored ? REASON_LABELS[reason] : reason}`} onPress={() => setState(s => ({ ...s, reasons: { ...s.reasons, [field]: reason }, informationConfirmed: false, finalAccepted: false }))} />)}</View>}
      {!!errors[field] && <Text>{errors[field]}</Text>}
    </View>)}
    {!restored && (correcting ? <Text>Correcting your existing account. Your password remains unchanged.</Text> : <>
      <TextInput accessibilityLabel="Password" placeholder={genuine ? 'Password' : 'Synthetic password'} secureTextEntry value={password} editable={!busy} onChangeText={setPassword} style={restored ? [styles.fieldBox, styles.fieldInput] : undefined} />
      <TextInput accessibilityLabel="Confirm password" placeholder="Confirm password" secureTextEntry value={confirmation} editable={!busy} onChangeText={setConfirmation} style={restored ? [styles.fieldBox, styles.fieldInput] : undefined} />
    </>)}
    <Text>{state.notices?.registration_submission.body}</Text>
    <Action disabled={busy || !state.notices} title={`${state.finalAccepted ? '[x]' : '[ ]'} Accept ${genuine ? '' : 'synthetic '}submission notice`} onPress={() => setState(s => consent(s, 'registration_submission', !s.finalAccepted))} />
    <Action disabled={busy} title={`${state.informationConfirmed ? '[x]' : '[ ]'} I reviewed the current details`} onPress={() => setState(s => ({ ...s, informationConfirmed: !s.informationConfirmed }))} />
    <Text accessibilityRole={Object.keys(errors).length ? 'alert' : undefined}>{Object.entries(errors).map(([key, value]) => restored
      ? `${LABELS[key as keyof typeof LABELS] ?? (key.startsWith('corrections.') ? LABELS[key.slice(12) as keyof typeof LABELS] : 'Review')}: ${key === 'consent' ? 'Read and accept both current notices.' : value}`
      : `${key}: ${value}`).join('\n')}</Text>
    <Action disabled={busy || Object.keys(errors).length > 0} title={restored ? 'Confirm reviewed information' : 'Record confirmed review'} onPress={() => { void act(async c => {
      const operationEpoch = epoch.current; await c.confirm(state, password, confirmation);
      if (operationEpoch !== epoch.current) throw Error('Interrupted review; reconcile before continuing.');
      setConfirmedStamp(stamp); return restored ? 'Information confirmed. You can now submit your registration.' : 'Information confirmed. Verify your email before submitting.';
    }); }} />
    {restored && <Text style={styles.stepNote} accessibilityLiveRegion="polite">{!emailVerified ? 'Gmail verification expired or the address changed. Return to Gmail & Account to verify it again.' : confirmedStamp === stamp ? 'Information confirmed. Ready to submit.' : 'Confirm the current information before submitting.'}</Text>}
    {!restored && otpControls}
    <Action disabled={busy || kycReady || (restored && (confirmedStamp !== stamp || !emailVerified || Object.keys(errors).length > 0))} title={restored ? 'Submit registration' : `Submit exactly one PENDING ${genuine ? '' : 'synthetic '}account`} onPress={() => { if (kycReady) return; const submissionEpoch = epoch.current; setKycReady(false); void act(async c => {
      const receipt = await c.submit(state, password); if (submissionEpoch !== epoch.current) throw Error('Interrupted submission; reconcile before continuing.'); account.current = undefined; setPassword(''); setConfirmation(''); setOtp(''); setState(initialReview());
      const mode = registrationSubmissionOutcome(receipt);
      if (!mode) throw Error('Submission receipt unconfirmed. Reconcile account state; do not resubmit.');
      setSubmissionMode(mode); setKycReady(true); return mode === 'approved'
        ? 'APPROVED. Your registration was automatically approved by the trusted server policy. Sign in again to access resident services.'
        : mode === 'manual'
        ? 'PENDING authorized manual review. Sign in to check your registration status. No facial comparison or automatic activation is required for this basic pathway.'
        : 'PENDING. Fresh applicant login required. No activation.';
    }); }} />
    </>}
    {kycReady && <View style={styles.statusCard}><Ionicons name={submissionMode === 'approved' ? 'checkmark-circle-outline' : 'time-outline'} size={26} color={accent} /><View style={styles.statusTextWrap}><Text style={styles.statusTitle}>{submissionMode === 'approved' ? 'Registration approved' : 'Application submitted'}</Text><Text style={styles.statusSub}>{submissionMode === 'approved' ? 'Your account is approved. Sign in again to access resident services.' : 'Pending authorized administrator review. Your account is not automatically activated.'}</Text></View></View>}
    {kycReady && onContinueKyc && <Action disabled={busy} title={submissionMode === 'approved' ? 'Sign in to resident services' : submissionMode === 'manual' ? 'View manual-review status — sign in' : 'Continue pending applicant KYC — fresh login'} onPress={() => onContinueKyc(submissionMode === 'approved' ? 'manual' : submissionMode)} />}
    {!kycReady && <Action disabled={busy} title="Cancel my unsubmitted draft" onPress={() => { void act(async c => {
      await c.cancelDraft(); captured?.clear(); account.current = undefined; setPassword(''); setConfirmation(''); setOtp(''); setState(initialReview());
      return 'Draft retired and its OTP proofs cancelled. Evidence preserved under the applicable policy. Submitted accounts are unchanged.';
    }); }} />}
  </View>;
  return restored ? <RegistrationFrame step={step} onBack={onBack}>{content}</RegistrationFrame>
    : <ScrollView contentContainerStyle={{ padding: 24, gap: 12 }} keyboardShouldPersistTaps="handled">{content}</ScrollView>;
}
