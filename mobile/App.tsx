import React from 'react';
import { Button } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { IntegrationScreen } from './src/features/module01aIntegration/IntegrationScreen';
import { SyntheticKycCaptureScreen } from './src/features/kycFoundation/SyntheticKycCaptureScreen';
import { KycScreen } from './src/features/kycFoundation/KycScreen';

export default function App() {
  const [kyc, setKyc] = React.useState(false);
  const kycEnabled = __DEV__ && process.env.EXPO_PUBLIC_MODULE01B_KYC_TRANSPORT === '1';
  return (
    <SafeAreaProvider>{__DEV__ && process.env.EXPO_PUBLIC_MODULE01B_SYNTHETIC_CAPTURE === '1'
      ? <SyntheticKycCaptureScreen enabled />
      : kyc ? <KycScreen enabled onBack={() => setKyc(false)} />
      : <><IntegrationScreen enabled={__DEV__ && process.env.EXPO_PUBLIC_MODULE01A_INTEGRATION === '1'} onContinueKyc={kycEnabled ? () => setKyc(true) : undefined} />
        {kycEnabled && <Button title="Existing pending applicant KYC login" onPress={() => setKyc(true)} />}</>}</SafeAreaProvider>
  )
}
