import { useEffect, useRef, useState, type ReactNode } from 'react';
import { AppState, Button, Text, TextInput, View } from 'react-native';
import ExpoConstants from 'expo-constants';
import { PROFILES, type CaptureProfileMap } from '../registrationIntake/captureProfiles';
import type { Notices, ReviewState } from '../registrationIntake/review/reviewModel';
import { IntegrationClient } from './client';
import { unifiedApiBase } from '../../config/unifiedApi';
import { officialRegistrationEnabled, OFFICIAL_REGISTRATION_API } from '../../config/registrationRelease';
import { RegistrationFrame } from '../registrationIntake/original/RegistrationFrame';

export type RegistrationCaptureSession = { client: IntegrationClient; notices: Notices; profiles: CaptureProfileMap; review?: ReviewState };
/** No account or biometric approval from this gate. It admits only the authorized
 * development participant before camera use; the server independently verifies it.
 */
export function AuthorizedTrialCapture({ children, onPrivacyRetire, restored = false, onBack }: { children: (session: RegistrationCaptureSession) => ReactNode; onPrivacyRetire?: () => void; restored?: boolean; onBack?: () => void }) {
  const [grant, setGrant] = useState(''); const [busy, setBusy] = useState(false);
  const [session, setSession] = useState<RegistrationCaptureSession | null>(null);
  const [captureConsent, setCaptureConsent] = useState(false), [captureStarted, setCaptureStarted] = useState(false);
  const captureActive = useRef(false); captureActive.current = captureStarted;
  const [message, setMessage] = useState('Use only an institution-authorized trial grant. Do not share it in chat or logs.');
  const current = useRef<IntegrationClient | null>(null); const generation = useRef(0);
  const retireRef = useRef(onPrivacyRetire); retireRef.current = onPrivacyRetire;
  useEffect(() => {
    const stop = () => { generation.current++; current.current?.reset(); current.current = null; };
    const listener = AppState.addEventListener('change', value => { if (value !== 'active') {
      // The child capture owner handles its bounded native picker/permission
      // handoff; the sensitive-screen lease hides content. Do not unmount it.
      // Review/OTP screens retain their own stricter interruption handling.
      if (captureActive.current) { setGrant(''); return; }
      retireRef.current?.(); stop(); setGrant(''); setSession(null); setCaptureConsent(false); setCaptureStarted(false); setBusy(false); setMessage('Interrupted. Reconcile existing server requests before a new capture.');
    } });
    return () => { listener.remove(); stop(); };
  }, []);
  const official = officialRegistrationEnabled();
  const wrap = (content: ReactNode) => restored ? <RegistrationFrame step={2} onBack={onBack}>{content}</RegistrationFrame> : content;
  const extra = ExpoConstants.expoConfig?.extra; const base = official ? OFFICIAL_REGISTRATION_API : unifiedApiBase('1', extra?.apiBase, '1');
  if (!base || (!official && (extra?.genuineBiometricCallsAuthorized !== true || extra?.trustedBackendBound !== true))) return <Text>Approved trusted registration configuration is unavailable. No requests sent.</Text>;
  if (session && captureStarted) return children(session);
  if (session) return wrap(<View><Text>Approved upload and OCR notice</Text><Text>{session.notices.upload_ocr.body}</Text>
    {session.client.ownedRegistration && <Text>Existing registration revision {session.client.ownedRegistration.revision}. Saved evidence is never uploaded again automatically.</Text>}
    {session.client.ownedRegistration?.review_available && <Button disabled={busy} title="Resume saved OCR review" onPress={() => {
      const epoch = generation.current; setBusy(true);
      void session.client.resumeReview().then(review => { if (epoch === generation.current) { setSession({ ...session, review }); setCaptureStarted(true); } })
        .catch(() => { if (epoch === generation.current) setMessage('Saved review unavailable. Stop and reconcile; no request was repeated.'); })
        .finally(() => { if (epoch === generation.current) setBusy(false); });
    }} />}
    <Text accessibilityLiveRegion="polite">{message}</Text>
    <Button title={`${captureConsent ? '[x]' : '[ ]'} I permit the described local ID capture`} onPress={() => setCaptureConsent(v => !v)} />
    <Button title={session.client.ownedRegistration ? 'Capture a fresh replacement revision' : 'Continue to approved ID capture'} disabled={busy || !captureConsent} onPress={() => {
      try { if (session.client.ownedRegistration && session.client.ownedRegistration.workflow_state !== 'correction_requested') session.client.chooseFreshRetake(); setCaptureStarted(true); }
      catch { setMessage('Existing registration state changed. Reconcile before capturing.'); }
    }} />
    <Text>Upload and submission require their separate current confirmations. Gallery evidence is not live KYC.</Text></View>);
  return wrap(<View><Text>{official ? 'Resident registration' : 'Authorized registration development trial'}</Text><Text>{official ? 'Read the current registration purposes before capture.' : message}</Text>
    {!official && <TextInput accessibilityLabel="Private trial access grant" secureTextEntry autoCapitalize="none" autoCorrect={false} value={grant} editable={!busy} onChangeText={setGrant} />}
    <Button disabled={busy || (!official && !grant)} title="Load authorized registration profiles and notices" onPress={() => {
      const epoch = generation.current; setBusy(true);
      void (async () => {
        try {
          const client = new IntegrationClient(true, undefined, { apiBase: base, genuineDevelopmentApproved: !official, trialGrant: official ? '' : grant, officialRelease: official }); current.current = client;
          const notices = await client.policy(); if (epoch !== generation.current) return;
          const profiles: CaptureProfileMap = { national_id: { ...PROFILES.national_id, available: false }, postal_id: { ...PROFILES.postal_id, available: false }, drivers_license: { ...PROFILES.drivers_license, available: false } };
          for (const p of client.availableProfiles) profiles[p.id_type] = { label: PROFILES[p.id_type].label, key: p.profile_id, sides: p.required_sides, available: true,
            instruction: `Configured trial variant: ${p.profile_id}. Required sides: ${p.required_sides.join(', ')}. Keep every corner and all text visible.` };
          setGrant(''); setSession({ client, notices, profiles });
        } catch { if (epoch === generation.current) { current.current?.reset(); setMessage('Trial access or approved policy unavailable. No document was uploaded.'); } }
        finally { if (epoch === generation.current) setBusy(false); }
      })();
    }} />
  </View>);
}
