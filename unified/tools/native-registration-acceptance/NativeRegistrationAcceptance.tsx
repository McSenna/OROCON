/** Copied into a disposable Expo Go workspace only; never an official app entry. */
import React, { useEffect, useRef, useState } from 'react';
import { Button, Platform, Text, View } from 'react-native';
import Constants from 'expo-constants';
import { NavigationContainer } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import type { GuestStackParamList } from './src/navigation/types';
import { SensitiveScreen } from './src/features/security/SensitiveScreen';
import { CaptureDraftProvider } from './src/features/registrationIntake/CaptureDraftProvider';
import { IdSelectionScreen } from './src/features/registrationIntake/IdSelectionScreen';
import { IdCaptureScreen } from './src/features/registrationIntake/IdCaptureScreen';
import { RegistrationAccountScreen } from './src/features/registrationIntake/original/RegistrationAccountScreen';
import type { RegistrationAccount } from './src/features/registrationIntake/original/accountDraft';
import { PROFILES, type CaptureProfileMap, type CaptureSide } from './src/features/registrationIntake/captureProfiles';
import type { CaptureImage } from './src/features/registrationIntake/captureImagePolicy';
import { CapturedReview } from './src/features/module01aIntegration/CapturedRegistrationScreen';
import { IntegrationClient } from './src/features/module01aIntegration/client';
import type { RegistrationCaptureSession } from './src/features/module01aIntegration/AuthorizedTrialCapture';
import { parseBasicRegistrationCapabilities } from './src/features/module01aIntegration/basicCapabilities';
import { harnessAllowed, localFetcher, LOCAL_API } from './acceptanceTransport';

const Stack = createNativeStackNavigator<GuestStackParamList>();
const ExistingLocalApplication = React.lazy(() => import('./src/UnifiedApplication'));
function Flow() {
  const account = useRef<RegistrationAccount | null>(null);
  const kept = useRef<{ type: string | null; images: Partial<Record<CaptureSide, CaptureImage>> }>({ type: null, images: {} });
  const [ready, setReady] = useState(false), [finished, setFinished] = useState(false);
  const [session, setSession] = useState<RegistrationCaptureSession | null>(null);
  const [message, setMessage] = useState('Checking the existing fictional localhost backend.');
  const client = useRef<IntegrationClient | null>(null);
  useEffect(() => {
    let active = true; const abort = new AbortController(); const timeout = setTimeout(() => abort.abort(), 35000);
    const request = localFetcher(fetch);
    void (async () => {
      try {
        const response = await request(LOCAL_API + 'register/basic-capabilities', {
          method: 'GET', credentials: 'include', redirect: 'error', signal: abort.signal,
        });
        const raw = await response.text();
        if (raw.length > 131072 || !response.ok) throw Error('LOCAL_BACKEND_UNAVAILABLE');
        const value = JSON.parse(raw);
        if (!value.success || !parseBasicRegistrationCapabilities(value.data, true)) throw Error('SYNTHETIC_CAPABILITIES_REQUIRED');
        const c = new IntegrationClient(true, request); client.current = c;
        const notices = await c.policy(); clearTimeout(timeout);
        if (!c.syntheticOnly || c.ownedRegistration) throw Error('RECONCILE_EXISTING_REGISTRATION_FIRST');
        const profiles: CaptureProfileMap = {
          national_id: { ...PROFILES.national_id, available: false },
          postal_id: { ...PROFILES.postal_id, available: false },
          drivers_license: { ...PROFILES.drivers_license, available: false },
        };
        for (const p of c.availableProfiles) {
          if (!p.profile_id.startsWith('synthetic-')) throw Error('SYNTHETIC_PROFILE_REQUIRED');
          profiles[p.id_type] = { label: PROFILES[p.id_type].label, key: p.profile_id,
            sides: p.required_sides, available: true,
            instruction: 'TEST DATA / NOT AN ID only. Server fixture allowlist remains enforced.' };
        }
        if (active) setSession({ client: c, notices, profiles });
      } catch { clearTimeout(timeout); if (active) setMessage('Stopped. Check isolated services, fixture admission and USB loopback forwarding. No automatic retry.'); }
    })();
    return () => { active = false; clearTimeout(timeout); abort.abort(); client.current?.reset(); account.current = null; kept.current = { type: null, images: {} }; };
  }, []);
  const stop = () => { account.current = null; kept.current = { type: null, images: {} }; client.current?.reset(); setFinished(true); };
  if (finished) return <Text>Local run ended. Review any persisted pending case with the existing localhost administrator. No account was automatically approved. Reconcile before another run.</Text>;
  if (!session) return <Text>{message}</Text>;
  if (!ready) return <RegistrationAccountScreen onBack={stop} onContinue={v => { account.current = v; setReady(true); }} />;
  return <CaptureDraftProvider profiles={session.profiles} onPrivacyRetire={() => { account.current = null; kept.current = { type: null, images: {} }; setReady(false); }}>
    <Stack.Navigator initialRouteName="RegistrationIdSelect" screenOptions={{ headerShown: false }}>
      <Stack.Screen name="RegistrationIdSelect">{p => <IdSelectionScreen {...p} originalLayout onBack={stop} />}</Stack.Screen>
      <Stack.Screen name="RegistrationIdCapture">{p => <IdCaptureScreen {...p} originalLayout />}</Stack.Screen>
      <Stack.Screen name="RegistrationIdReview">{({ navigation }) => <CapturedReview session={session} kept={kept}
        account={account} back={() => navigation.goBack()} onBack={stop} onContinueKyc={stop} />}</Stack.Screen>
    </Stack.Navigator>
  </CaptureDraftProvider>;
}
function ProtectedFlow() { return <SensitiveScreen><Flow /></SensitiveScreen>; }
export default function NativeRegistrationAcceptance() {
  const [mode, setMode] = useState<'menu' | 'registration' | 'existing'>('menu');
  if (!harnessAllowed(__DEV__, Platform.OS, Constants.expoConfig?.extra))
    return <Text>Native localhost acceptance disabled. No registration requests sent.</Text>;
  if (mode === 'existing') return <React.Suspense fallback={<Text>Opening existing localhost application.</Text>}><ExistingLocalApplication /></React.Suspense>;
  return <SafeAreaProvider><View style={{ flex: 1 }}><Text>LOCAL FICTIONAL ACCEPTANCE - no real IDs or production credentials</Text>
    {mode === 'menu' ? <View><Button title="Start one fictional registration" onPress={() => setMode('registration')} />
      <Button title="Open existing local app for login and session checks" onPress={() => setMode('existing')} />
      <Text>Use only an admitted TEST DATA / NOT AN ID fixture and a new @fixture.invalid address. Manual review remains in the existing localhost administrator.</Text></View> : <>
    <Button title="Leave registration and return to menu" onPress={() => setMode('menu')} />
    <NavigationContainer><Stack.Navigator screenOptions={{ headerShown: false }}>
      <Stack.Screen name="RegistrationIntake" component={ProtectedFlow} />
    </Stack.Navigator></NavigationContainer>
    </>}
  </View></SafeAreaProvider>;
}
