import { Image, ScrollView, Text } from 'react-native';
import { useIsFocused } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import type { GuestStackParamList } from '@/src/navigation/types';
import { useCaptureDraft } from './CaptureDraftProvider';
import { DEVELOPMENT_NOTICE, profileReady, PROFILES } from './captureProfiles';
import { canReview } from './captureState';
export function IdCaptureReviewScreen({ navigation }: NativeStackScreenProps<GuestStackParamList, 'RegistrationIdReview'>) {
  const flow = useCaptureDraft(); const focused = useIsFocused();
  if (!__DEV__ || !flow.active || !profileReady(flow.state.idType) || !flow.state.confirmed || !canReview(flow.state)) {
    return <ScrollView contentContainerStyle={{ padding: 20, gap: 16 }}>
      <Text>Local capture is incomplete or was interrupted. Recapture before review.</Text>
      <PrimaryButton label="Return to capture" onPress={() => navigation.goBack()} />
    </ScrollView>;
  }
  return <ScrollView contentContainerStyle={{ padding: 20, gap: 16 }}>
    <Text accessibilityRole="header">Review local synthetic capture</Text>
    <Text>{DEVELOPMENT_NOTICE}</Text>
    <Text>{PROFILES[flow.state.idType].label} — front — {flow.state.image!.source}</Text>
    {focused ? <Image accessibilityLabel="Local synthetic front review" source={{ uri: flow.state.image!.uri }}
      style={{ width: '100%', height: 280 }} resizeMode="contain" /> : null}
    <Text>Nothing was uploaded. OCR, account details, consent, OTP and registration submission are not connected. This is not identity verification.</Text>
    <PrimaryButton label="Open separate synthetic form sample" onPress={() => navigation.navigate('RegistrationDetailsReview')} />
    <PrimaryButton label="Replace local image" onPress={() => { flow.retake(); navigation.goBack(); }} />
    <PrimaryButton label="Finish synthetic test and clear images" onPress={() => { flow.reset(); navigation.popToTop(); }} />
  </ScrollView>;
}
