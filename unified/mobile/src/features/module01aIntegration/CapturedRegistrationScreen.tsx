import { registrationRuntimeAllowed, officialRegistrationEnabled } from '../../config/registrationRelease';
import React, { useEffect, useRef, useState } from 'react';
import { Button, Text, View } from 'react-native';
import ExpoConstants from 'expo-constants';
import { NavigationContainer } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import type { GuestStackParamList } from '../../navigation/types';
import { CaptureDraftProvider, useCaptureDraft } from '../registrationIntake/CaptureDraftProvider';
import { IdSelectionScreen } from '../registrationIntake/IdSelectionScreen';
import { IdCaptureScreen } from '../registrationIntake/IdCaptureScreen';
import { IntegrationScreen } from './IntegrationScreen';
import { AuthorizedTrialCapture, type RegistrationCaptureSession } from './AuthorizedTrialCapture';
import type { CaptureImage } from '../registrationIntake/captureImagePolicy';
import type { CaptureSide } from '../registrationIntake/captureProfiles';
import type { RegistrationAccount } from '../registrationIntake/original/accountDraft';

type AccountMemory = { current: RegistrationAccount | null };

const Stack = createNativeStackNavigator<GuestStackParamList>();
export function CapturedReview({ onContinueKyc, session, kept, back, account, onBack }: { onContinueKyc?: (mode?: 'manual' | 'enhanced') => void; session?: RegistrationCaptureSession;
  kept: { current: { type: string | null; images: Partial<Record<CaptureSide, CaptureImage>> } }; back: () => void; account?: AccountMemory; onBack?: () => void }) {
  const flow = useCaptureDraft();
  // Keep the immutable upload reference while successful extraction clears only owned image files.
  const [snapshot] = useState(() => flow.state.confirmed && flow.canReview()
    && flow.state.idType && flow.state.image
    ? { idType: flow.state.idType, image: flow.state.image, confirmed: true } : null);
  const upload = useRef<{ images: CaptureImage[]; profileId?: string; cleared: boolean } | null>(null);
  // Keep this controller only through its explicit, bounded camera-permission
  // activity after ID cleanup. Upload ownership still requires AppState active.
  if (!snapshot || (!flow.active && !(upload.current?.cleared && flow.allowsPermissionHandoff?.()))) return <Text>Capture unavailable. Reconcile interrupted requests before starting another draft.</Text>;
  if (!upload.current) {
    if (kept.current.type !== snapshot.idType) kept.current = { type: snapshot.idType, images: {} };
    kept.current.images[snapshot.image.side] = snapshot.image;
    const profile = flow.profiles[snapshot.idType];
    const next = profile.sides.find(side => !kept.current.images[side]);
    if (next) return <View><Text>Reviewed {snapshot.image.side}. This profile also requires {next}.</Text>
      <Button title={`Capture required ${next}`} onPress={() => { flow.advance(next); back(); }} /></View>;
    const images = profile.sides.map(side => kept.current.images[side]!);
    if (images.some(image => !flow.ownsForUpload(image))) return <Text>Owned capture changed. Stop and reconcile before restarting.</Text>;
    upload.current = { images, profileId: session ? profile.key ?? undefined : undefined, cleared: false };
  }
  // Cleanup follows successful extraction. Keep the same controller mounted,
  // without requiring the now-deleted local files to remain owned. The client
  // independently checks live ownership before every actual upload attempt.
  if (!upload.current.cleared && upload.current.images.some(image => !flow.ownsForUpload(image))) return <Text>Owned capture changed. Stop and reconcile before restarting.</Text>;
  const reviewedUpload = upload.current;
  return <IntegrationScreen enabled={registrationRuntimeAllowed()} configuredClient={session?.client} initialNotices={session?.notices}
    onNativePermissionActivity={flow.permissionActivity}
    restored={!!account} accountMemory={account} onBack={onBack}
    captured={{ ...snapshot, images: reviewedUpload.images, profileId: reviewedUpload.profileId, owns: flow.ownsForUpload,
      clear: () => { reviewedUpload.cleared = true; kept.current = { type: null, images: {} }; flow.reset(); } }} onContinueKyc={onContinueKyc} />;
}

/** Reuses B1 camera, gallery, permission, preview and private-file ownership code.
 * Synthetic documents and the existing disabled-by-default development transport only.
 * No real-ID authorization, new API route or production AuthProvider is mounted here.
 */
function CaptureFlow({ onContinueKyc, embedded, session, account, onBack, onPrivacyRetire }: { onContinueKyc?: (mode?: 'manual' | 'enhanced') => void; embedded: boolean; session?: RegistrationCaptureSession; account?: AccountMemory; onBack?: () => void; onPrivacyRetire?: () => void }) {
  const kept = useRef<{ type: string | null; images: Partial<Record<CaptureSide, CaptureImage>> }>({ type: null, images: {} });
  if (session?.review) return <IntegrationScreen enabled={registrationRuntimeAllowed()} configuredClient={session.client} initialNotices={session.notices} resumedReview={session.review} onContinueKyc={onContinueKyc} restored={!!account} accountMemory={account} onBack={onBack} />;
  const content = <Stack.Navigator initialRouteName="RegistrationIdSelect" screenOptions={{ headerShown: !account }}>
    <Stack.Screen name="RegistrationIdSelect">{props => <IdSelectionScreen {...props} originalLayout={!!account} onBack={onBack} />}</Stack.Screen>
    <Stack.Screen name="RegistrationIdCapture">{props => <IdCaptureScreen {...props} originalLayout={!!account} />}</Stack.Screen>
    <Stack.Screen name="RegistrationIdReview">{({ navigation }) => <CapturedReview session={session} kept={kept} back={() => navigation.goBack()} onContinueKyc={onContinueKyc} account={account} onBack={onBack} />}</Stack.Screen>
  </Stack.Navigator>;
  return <CaptureDraftProvider profiles={session?.profiles} onPrivacyRetire={() => { if (account) account.current = null; onPrivacyRetire?.(); }}>{embedded ? content : <NavigationContainer>{content}</NavigationContainer>}</CaptureDraftProvider>;
}
export function CapturedRegistrationScreen({ enabled, onContinueKyc, embedded = false, onBack, onPresentationChange }: { enabled: boolean; onContinueKyc?: (mode?: 'manual' | 'enhanced') => void; embedded?: boolean; onBack?: () => void; onPresentationChange?: (shown: boolean) => void }) {
  const account = useRef<RegistrationAccount | null>(null);
  // Privacy retirement remounts a fresh capture session (no old session continues).
  const [session, setSession] = useState(0);
  const retireAccount = () => { account.current = null; setSession(n => n + 1); };
  useEffect(() => { onPresentationChange?.(true); return () => { account.current = null; onPresentationChange?.(false); }; }, [onPresentationChange]);
  if (!registrationRuntimeAllowed() || !enabled) return <Text>Captured registration development is disabled.</Text>;
  const genuine = officialRegistrationEnabled() || ExpoConstants.expoConfig?.extra?.registrationDevelopmentMode === 'genuine-development';
  // Three-step order: ID & details first. Gmail/password are collected in step 2 of the shared review flow.
  return genuine ? <AuthorizedTrialCapture key={session} restored onBack={onBack} onPrivacyRetire={retireAccount}>{session => <CaptureFlow session={session} embedded={embedded} onContinueKyc={onContinueKyc} account={account} onBack={onBack} onPrivacyRetire={retireAccount} />}</AuthorizedTrialCapture>
    : <CaptureFlow embedded={embedded} onContinueKyc={onContinueKyc} />;
}
