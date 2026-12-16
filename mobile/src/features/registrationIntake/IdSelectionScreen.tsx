import { useEffect } from 'react';
import { ScrollView, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import type { GuestStackParamList } from '@/src/navigation/types';
import { globalStyles } from '@/src/theme/styles';
import { useCaptureDraft } from './CaptureDraftProvider';
import { DEVELOPMENT_NOTICE, ID_TYPES, PROFILES } from './captureProfiles';

export function IdSelectionScreen({ navigation }: NativeStackScreenProps<GuestStackParamList, 'RegistrationIdSelect'>) {
  const flow = useCaptureDraft();
  useEffect(() => navigation.addListener('beforeRemove', () => flow.reset()), [navigation, flow]);
  if (!__DEV__) return <Text>Development capture is unavailable.</Text>;
  return <ScrollView contentContainerStyle={{ padding: 20, gap: 16 }}>
    <Text accessibilityRole="header" style={globalStyles.title}>Choose an ID</Text>
    <Text>{DEVELOPMENT_NOTICE}</Text>
    {!flow.ready ? <Text accessibilityRole="alert">{flow.state.error ?? 'Preparing private temporary storage…'}</Text> : null}
    {ID_TYPES.map(type => <View key={type} style={{ gap: 8 }}>
      <PrimaryButton label={PROFILES[type].label} disabled={!flow.ready}
        onPress={() => { flow.select(type); if (PROFILES[type].available) navigation.navigate('RegistrationIdCapture'); }} />
      <Text>{PROFILES[type].instruction}</Text>
    </View>)}
    <Text accessibilityRole="alert">{flow.state.error}</Text>
    <PrimaryButton label="Exit synthetic capture" onPress={() => { flow.reset(); navigation.goBack(); }} />
  </ScrollView>;
}
