import React from 'react';
import { Text } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { unifiedApiBase } from './src/config/unifiedApi';
import { officialApplicationEnabled } from './src/config/registrationRelease';
import { localExpoGoEnabled } from './src/config/localExpoGo';
const UnifiedApplication = React.lazy(() => import('./src/UnifiedApplication'));

export default function App() {
  if (!officialApplicationEnabled() && !localExpoGoEnabled() && (!__DEV__ || !unifiedApiBase(process.env.EXPO_PUBLIC_UNIFIED_LAB, process.env.EXPO_PUBLIC_UNIFIED_API_BASE, process.env.EXPO_PUBLIC_GENUINE_DEVELOPMENT))) {
    return <SafeAreaProvider><Text>Unified development is disabled. No authentication, camera or backend request is started.</Text></SafeAreaProvider>;
  }
  return <React.Suspense fallback={<Text>Loading OroConnect.</Text>}><UnifiedApplication /></React.Suspense>;
}
