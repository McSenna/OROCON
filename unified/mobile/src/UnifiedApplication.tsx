import { GestureHandlerRootView } from 'react-native-gesture-handler';
import React from 'react';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { AuthProvider } from './context/AuthContext';
import { RegistrationProvider } from './context/RegistrationContext';
import AppNavigator from './navigation/AppNavigator';
import { Text } from 'react-native';
import { localExpoGoEnabled, publicDemoEnabled } from './config/localExpoGo';
export default function UnifiedApplication() {
  return <GestureHandlerRootView style={{ flex: 1 }}><SafeAreaProvider><StatusBar style="dark" />
    {publicDemoEnabled() && <Text style={{backgroundColor:'#fff4cc',color:'#122446',padding:8}}>PUBLIC DEMONSTRATION - Fictional records, demonstration fees and receipts only - Not official</Text>}
    {!publicDemoEnabled() && localExpoGoEnabled() && <Text style={{backgroundColor:'#fff4cc',color:'#122446',padding:8}}>LOCAL DEVELOPMENT · Fictional records only · No real identity evidence</Text>}
    <AuthProvider><RegistrationProvider><AppNavigator /></RegistrationProvider></AuthProvider>
  </SafeAreaProvider></GestureHandlerRootView>;
}
