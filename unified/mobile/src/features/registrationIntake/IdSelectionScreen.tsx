import { registrationRuntimeAllowed } from '../../config/registrationRelease';
import { useEffect } from 'react';
import { ScrollView, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import type { GuestStackParamList } from '@/src/navigation/types';
import { globalStyles } from '@/src/theme/styles';
import { useCaptureDraft } from './CaptureDraftProvider';
import { DEVELOPMENT_NOTICE, ID_TYPES } from './captureProfiles';
import { RegistrationFrame } from './original/RegistrationFrame';

export function IdSelectionScreen({ navigation, originalLayout = false, onBack }: NativeStackScreenProps<GuestStackParamList, 'RegistrationIdSelect'> & { originalLayout?: boolean; onBack?: () => void }) {
  const flow = useCaptureDraft();
  useEffect(() => navigation.addListener('beforeRemove', () => flow.reset()), [navigation, flow]);
  if (!registrationRuntimeAllowed()) return <Text>Development capture is unavailable.</Text>;
  const content = <View style={{ gap: 16 }}>
    <Text accessibilityRole="header" style={globalStyles.title}>Choose an ID</Text>
    <Text>{Object.values(flow.profiles).some(p => p.available && !p.key?.startsWith('synthetic-')) ? 'Review the approved document instructions and privacy notices. Only admitted profiles can be captured.' : DEVELOPMENT_NOTICE}</Text>
    {!flow.ready ? <Text accessibilityRole="alert">{flow.state.error ?? 'Preparing private temporary storage…'}</Text> : null}
    {ID_TYPES.map(type => <View key={type} style={{ gap: 8 }}>
      <PrimaryButton label={flow.profiles[type].label} disabled={!flow.ready}
        onPress={() => { flow.select(type); if (flow.profiles[type].available) navigation.navigate('RegistrationIdCapture'); }} />
      <Text>{flow.profiles[type].instruction}</Text>
    </View>)}
    <Text accessibilityRole="alert">{flow.state.error}</Text>
    <PrimaryButton label={originalLayout ? 'Back to Login' : 'Exit synthetic capture'} onPress={() => { flow.reset(); if (onBack) onBack(); else navigation.goBack(); }} />
  </View>;
  return originalLayout ? <RegistrationFrame step={1} onBack={onBack}>{content}</RegistrationFrame> : <ScrollView contentContainerStyle={{ padding: 20, gap: 16 }}>{content}</ScrollView>;
}
