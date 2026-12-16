import { useEffect, useState, type ReactNode } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import api from '@/src/services/api';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import { IdentityPolicyNotice } from '@/src/components/services/IdentityPolicyNotice';
import { parseBasicRegistrationCapabilities } from './basicCapabilities';
import { navy, textSecondary } from '@/src/theme/colors';

/** No native capture or intake is mounted until a fresh server response admits basic processing. */
export function BasicRegistrationEntry({ children }: { children: ReactNode }) {
  const [attempt, setAttempt] = useState(0), [state, setState] = useState<'loading' | 'ready' | 'unavailable'>('loading');
  useEffect(() => {
    const abort = new AbortController(); let current = true; setState('loading');
    void api.get('/register/basic-capabilities', { signal: abort.signal }).then(r => {
      if (current && !abort.signal.aborted) setState(r.data?.success === true && parseBasicRegistrationCapabilities(r.data.data, __DEV__) ? 'ready' : 'unavailable');
    }).catch(() => { if (current && !abort.signal.aborted) setState('unavailable'); });
    // The existing capture owner and SensitiveScreen handle native activity
    // transitions. A second AppState reset here would destroy an in-flight camera.
    return () => { current = false; abort.abort(); };
  }, [attempt]);
  if (state === 'ready') return <>{children}</>;
  if (state === 'loading') return <View style={{ padding: 24, gap: 12 }}><ActivityIndicator color={navy} /><Text>Checking current registration availability…</Text></View>;
  return <View style={{ flex: 1 }}><View style={{ padding: 16, gap: 12 }}>
    <Text style={{ color: textSecondary }}>Basic registration is not currently admitted by the server. No identity capture has started.</Text><PrimaryButton label="Refresh registration availability" onPress={() => setAttempt(n => n + 1)} /></View>
    <IdentityPolicyNotice />
  </View>;
}
