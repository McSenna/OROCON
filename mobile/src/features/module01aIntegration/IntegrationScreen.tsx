import React, { useEffect, useRef, useState } from 'react';
import { AppState, Button, ScrollView, Text, TextInput, View } from 'react-native';
import { IntegrationClient } from './client';
import { changedIdentity, consent, DETAIL_FIELDS, editField, initialReview, REASONS, validateReview, type ReviewState } from '../registrationIntake/review/reviewModel';

/** Separate synthetic screen; never mounts production AuthProvider. */
export function IntegrationScreen({ enabled, onContinueKyc }: { enabled: boolean; onContinueKyc?: () => void }) {
  const client = useRef<IntegrationClient | null>(null); const epoch = useRef(0);
  const [state, setState] = useState<ReviewState>(initialReview);
  const [password, setPassword] = useState(''); const [confirmation, setConfirmation] = useState(''); const [otp, setOtp] = useState('');
  const [message, setMessage] = useState('Synthetic only. No real IDs. No activation.'); const [busy, setBusy] = useState(false);
  const [kycReady, setKycReady] = useState(false);
  useEffect(() => {
    if (enabled) client.current = new IntegrationClient(true);
    const retire = () => { epoch.current++; client.current?.reset(); };
    const subscription = AppState.addEventListener('change', value => { if (value !== 'active') {
      retire(); setKycReady(false); setState(initialReview()); setPassword(''); setConfirmation(''); setOtp(''); setBusy(false); setMessage('Interrupted. Memory cleared; reconcile pending requests before restarting.');
    } });
    return () => { subscription.remove(); retire(); };
  }, [enabled]);
  const act = async (work: (c: IntegrationClient) => Promise<string>) => {
    if (!client.current || busy) return; const current = epoch.current; setBusy(true);
    try { const value = await work(client.current); if (current === epoch.current) setMessage(value); }
    catch (error) { if (current === epoch.current) setMessage(error instanceof Error ? error.message : 'Operation denied.'); }
    finally { if (current === epoch.current) setBusy(false); }
  };
  if (!enabled) return <View><Text>Synthetic integration disabled. No network requests.</Text></View>;
  const errors = validateReview(state, password, confirmation, new Date().toISOString().slice(0, 10));
  return <ScrollView contentContainerStyle={{ padding: 24, gap: 12 }} keyboardShouldPersistTaps="handled">
    <Text accessibilityRole="header">Module 01A — synthetic integration only</Text>
    <Text>Loopback laptop service. No genuine IDs. B1 physical capture is a separate device gate.</Text>
    <Text accessibilityLiveRegion="polite">{message}</Text>
    <Button disabled={busy} title="Load development notices" onPress={() => { setKycReady(false); void act(async c => { const notices = await c.policy(); setState(s => ({ ...s, notices, uploadAccepted: false, finalAccepted: false })); return 'Read both synthetic notices.'; }); }} />
    <Text>{state.notices?.upload_ocr.body}</Text>
    <Button disabled={busy || !state.notices} title={`${state.uploadAccepted ? '[x]' : '[ ]'} Permit synthetic upload/OCR`} onPress={() => setState(s => consent(s, 'upload_ocr', !s.uploadAccepted))} />
    {(['national_id', 'drivers_license'] as const).map(type => <Button key={type} disabled={busy || !state.uploadAccepted || !!state.source} title={`Fictional ${type} → real OCR`} onPress={() => { setKycReady(false); void act(async c => { await c.start(type, state.uploadAccepted); const next = await c.uploadAndExtract(); setState(next); return 'Review original values and complete fields.'; }); }} />)}
    <Text>Postal ID layout/sides unapproved: processing disabled.</Text>
    {DETAIL_FIELDS.map(field => <View key={field}>
      <Text>{field}{state.source?.suggested_values[field] ? ` — OCR: ${state.source.suggested_values[field]}` : ' — resident entry'}</Text>
      <TextInput accessibilityLabel={field} editable={!busy} value={state.details[field]} autoCapitalize="none" onChangeText={value => setState(s => editField(s, field, value))} style={{ borderWidth: 1, padding: 8 }} />
      {changedIdentity(state, field) && <View><Text>Correction/manual-entry reason:</Text>{REASONS.map(reason => <Button key={reason} disabled={busy} title={`${state.reasons[field] === reason ? '[x]' : '[ ]'} ${reason}`} onPress={() => setState(s => ({ ...s, reasons: { ...s.reasons, [field]: reason }, informationConfirmed: false, finalAccepted: false }))} />)}</View>}
      {!!errors[field] && <Text>{errors[field]}</Text>}
    </View>)}
    <TextInput accessibilityLabel="Password" placeholder="Synthetic password" secureTextEntry value={password} editable={!busy} onChangeText={setPassword} />
    <TextInput accessibilityLabel="Confirm password" placeholder="Confirm password" secureTextEntry value={confirmation} editable={!busy} onChangeText={setConfirmation} />
    <Text>{state.notices?.registration_submission.body}</Text>
    <Button disabled={busy || !state.notices} title={`${state.finalAccepted ? '[x]' : '[ ]'} Accept synthetic submission notice`} onPress={() => setState(s => consent(s, 'registration_submission', !s.finalAccepted))} />
    <Button disabled={busy} title={`${state.informationConfirmed ? '[x]' : '[ ]'} I reviewed the current details`} onPress={() => setState(s => ({ ...s, informationConfirmed: !s.informationConfirmed }))} />
    <Text>{Object.entries(errors).map(([key, value]) => `${key}: ${value}`).join('\n')}</Text>
    <Button disabled={busy || Object.keys(errors).length > 0} title="Record confirmed review" onPress={() => { void act(async c => { await c.confirm(state, password, confirmation); return 'Review recorded, not submitted.'; }); }} />
    <Button disabled={busy} title="Issue fake local email OTP" onPress={() => { void act(async c => { await c.requestOtp(state); return 'Read private synthetic inbox on laptop. No email sent.'; }); }} />
    <TextInput accessibilityLabel="Synthetic OTP" placeholder="Six-digit test code" secureTextEntry keyboardType="number-pad" value={otp} editable={!busy} onChangeText={setOtp} />
    <Button disabled={busy} title="Verify current test OTP" onPress={() => { const code = otp; setOtp(''); void act(async c => { await c.verify(state, code); return 'Proof verified for this review.'; }); }} />
    <Button disabled={busy} title="Submit exactly one PENDING synthetic account" onPress={() => { const submissionEpoch = epoch.current; setKycReady(false); void act(async c => {
      const receipt = await c.submit(state, password); if (submissionEpoch !== epoch.current) throw Error('Interrupted submission; reconcile before continuing.'); setPassword(''); setConfirmation(''); setOtp(''); setState(initialReview());
      if (receipt.registration_status !== 'pending' || receipt.automatic_activation !== false || receipt.workflow_state !== 'awaiting_biometrics'
        || receipt.submission_recorded !== true || receipt.requires_fresh_login !== true || typeof receipt.intake_id !== 'string' || !/^[a-f0-9]{32}$/.test(receipt.intake_id))
        throw Error('Submission receipt unconfirmed. Reconcile account state; do not resubmit.');
      setKycReady(true); return 'PENDING. Fresh applicant login required. No activation.';
    }); }} />
    {kycReady && onContinueKyc && <Button disabled={busy} title="Continue pending applicant KYC — fresh login" onPress={onContinueKyc} />}
  </ScrollView>;
}
