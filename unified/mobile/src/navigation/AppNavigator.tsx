import { NavigationContainer, DefaultTheme } from '@react-navigation/native'
import { createNativeStackNavigator } from '@react-navigation/native-stack'
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native'
import React from 'react'
import type { NativeStackScreenProps } from '@react-navigation/native-stack'

import { useAuth } from '@/src/context/AuthContext'
import { CameraScreen } from '@/src/screens/CameraScreen'
import { AuthenticatedCameraScreen } from '@/src/screens/AuthenticatedCameraScreen'
import { IdentityPolicyNotice } from '@/src/components/services/IdentityPolicyNotice'
import FaceVerificationScreen from '@/src/screens/FaceVerificationScreen'
import LivenessCheckScreen from '@/src/screens/LivenessCheckScreen'
import { LoginScreen } from '@/src/screens/LoginScreen'
import { NotificationsScreen } from '@/src/screens/NotificationsScreen'
import { PasswordRecoveryScreen } from '@/src/screens/PasswordRecoveryScreen'
import { OcrUploadScreen } from '@/src/screens/OcrUploadScreen'
import { RegistrationStatusScreen } from '@/src/screens/RegistrationStatusScreen'
import { WelcomeScreen } from '@/src/screens/WelcomeScreen'
import { accent, background, border, primary, surface, textPrimary } from '@/src/theme/colors'

import ResidentTabNavigator from './ResidentTabNavigator'
import { CaptureDraftProvider } from '@/src/features/registrationIntake/CaptureDraftProvider'
import { IdSelectionScreen } from '@/src/features/registrationIntake/IdSelectionScreen'
import { IdCaptureScreen } from '@/src/features/registrationIntake/IdCaptureScreen'
import { IdCaptureReviewScreen } from '@/src/features/registrationIntake/IdCaptureReviewScreen'
import { RegistrationDetailsReviewScreen } from '@/src/features/registrationIntake/review/RegistrationDetailsReviewScreen'
import type { AuthenticatedStackParamList, GuestStackParamList } from './types'
import { officialApplicationEnabled, officialRegistrationEnabled, basicRegistrationBuildEnabled, enhancedFacialRegistrationRestricted } from '../config/registrationRelease'

function identityPolicyPending(): boolean { return officialApplicationEnabled() && !officialRegistrationEnabled() }
const IdentityPolicyPending = IdentityPolicyNotice

const GuestStack = createNativeStackNavigator<GuestStackParamList>()
const AuthStack = createNativeStackNavigator<AuthenticatedStackParamList>()
const CapturedRegistrationScreen = React.lazy(() => import('../features/module01aIntegration/CapturedRegistrationScreen').then(m => ({ default: m.CapturedRegistrationScreen })))
const BasicRegistrationEntry = React.lazy(() => import('../features/module01aIntegration/BasicRegistrationEntry').then(m => ({ default: m.BasicRegistrationEntry })))
const KycScreen = React.lazy(() => import('../features/kycFoundation/KycScreen').then(m => ({ default: m.KycScreen })))
const SensitiveScreen = React.lazy(() => import('../features/security/SensitiveScreen').then(m => ({ default: m.SensitiveScreen })))
const PaymentRecordsScreen = React.lazy(() => import('../screens/UnifiedServiceScreens').then(m => ({ default: m.PaymentRecordsScreen })))
const ServiceAssistantScreen = React.lazy(() => import('../screens/UnifiedServiceScreens').then(m => ({ default: m.ServiceAssistantScreen })))

function RegistrationIntake({ navigation }: NativeStackScreenProps<GuestStackParamList, 'RegistrationIntake'>) {
  const presentation = React.useCallback((shown: boolean) => navigation.setOptions({ headerShown: !shown }), [navigation])
  const form = <CapturedRegistrationScreen enabled embedded onPresentationChange={presentation} onBack={() => navigation.navigate('Login')} onContinueKyc={mode => mode === 'manual' ? navigation.navigate('Login') : navigation.navigate('PendingKyc')} />
  return <SensitiveScreen>{basicRegistrationBuildEnabled() ? <BasicRegistrationEntry>{form}</BasicRegistrationEntry> : form}</SensitiveScreen>
}
function PendingKyc({ navigation }: NativeStackScreenProps<GuestStackParamList, 'PendingKyc'>) {
  return <SensitiveScreen><KycScreen enabled onBack={() => navigation.navigate('Welcome')} onFreshLogin={() => navigation.replace('Login')} /></SensitiveScreen>
}
function protectedScreen<P extends object>(Component: React.ComponentType<P>): React.ComponentType<P> {
  return function ProtectedScreen(props: P) { return <SensitiveScreen><Component {...props} /></SensitiveScreen> }
}
const ProtectedLogin = protectedScreen(LoginScreen)
const ProtectedOcr = protectedScreen(function IdentityOcr(props: React.ComponentProps<typeof OcrUploadScreen>) { return identityPolicyPending() ? <IdentityPolicyPending /> : <OcrUploadScreen {...props} /> })
const ProtectedFace = protectedScreen(function IdentityFace(props: React.ComponentProps<typeof FaceVerificationScreen>) { return enhancedFacialRegistrationRestricted() ? <IdentityPolicyPending /> : <FaceVerificationScreen {...props} /> })
const ProtectedCamera = protectedScreen(function IdentityCamera(props: React.ComponentProps<typeof CameraScreen>) { return identityPolicyPending() ? <IdentityPolicyPending /> : <CameraScreen {...props} /> })
const ProtectedServiceCamera = protectedScreen(AuthenticatedCameraScreen)
const ProtectedLiveness = protectedScreen(function IdentityLiveness(props: React.ComponentProps<typeof LivenessCheckScreen>) { return enhancedFacialRegistrationRestricted() ? <IdentityPolicyPending /> : <LivenessCheckScreen {...props} /> })
const ProtectedStatus = protectedScreen(RegistrationStatusScreen)
const ProtectedIdSelect = protectedScreen(IdSelectionScreen)
const ProtectedIdCapture = protectedScreen(IdCaptureScreen)
const ProtectedIdReview = protectedScreen(IdCaptureReviewScreen)
const ProtectedDetails = protectedScreen(RegistrationDetailsReviewScreen)
function ProtectedRegister({ navigation }: NativeStackScreenProps<GuestStackParamList, 'Register'>) {
  React.useEffect(() => { navigation.replace('RegistrationIntake') }, [navigation])
  return null
}
const ProtectedRecovery = protectedScreen(PasswordRecoveryScreen)

const navTheme = {
  ...DefaultTheme,
  colors: {
    ...DefaultTheme.colors,
    background,
    card: surface,
    primary,
    text: textPrimary,
    border,
    notification: primary,
  },
}

const flowScreenOptions = {
  headerStyle: { backgroundColor: surface },
  headerTintColor: primary,
  headerTitleStyle: { color: textPrimary, fontWeight: '600' as const },
  contentStyle: { backgroundColor: background },
}

function LoadingGate() {
  return (
    <View style={styles.loading}>
      <ActivityIndicator size="large" color={accent} />
    </View>
  )
}

function GuestNavigator() {
  return (
    <GuestStack.Navigator initialRouteName="Welcome" screenOptions={flowScreenOptions}>
      <GuestStack.Screen name="Welcome" component={WelcomeScreen} options={{ headerShown: false }} />
      <GuestStack.Screen name="RegistrationIntake" component={identityPolicyPending() ? IdentityPolicyPending : RegistrationIntake} options={{ title: 'Registration' }} />
      <GuestStack.Screen name="PendingKyc" component={enhancedFacialRegistrationRestricted() ? IdentityPolicyPending : PendingKyc} options={{ title: 'Pending applicant verification' }} />
      {__DEV__ ? <GuestStack.Group>
        <GuestStack.Screen name="RegistrationDetailsReview" component={ProtectedDetails} options={{ title: 'Synthetic form review' }} />
        <GuestStack.Screen name="RegistrationIdSelect" component={ProtectedIdSelect} options={{ title: 'Synthetic ID capture' }} />
        <GuestStack.Screen name="RegistrationIdCapture" component={ProtectedIdCapture} options={{ title: 'Capture front' }} />
        <GuestStack.Screen name="RegistrationIdReview" component={ProtectedIdReview} options={{ title: 'Local review' }} />
      </GuestStack.Group> : null}
      <GuestStack.Screen name="Login" component={ProtectedLogin} options={{ title: 'Sign In' }} />
      <GuestStack.Screen name="PasswordRecovery" component={ProtectedRecovery} options={{ title: 'Recover password' }} />
      <GuestStack.Screen name="RegistrationStatus" component={ProtectedStatus} options={{ title: 'Registration status', headerBackVisible: false }} />
      <GuestStack.Screen name="Register" component={ProtectedRegister} options={{ title: 'Create Account' }} />
      <GuestStack.Screen name="OcrUpload" component={ProtectedOcr} options={{ headerShown: false }} />
      <GuestStack.Screen name="Camera" component={ProtectedCamera} options={{ title: 'Camera', headerShown: false }} />
      <GuestStack.Screen
        name="FaceVerification"
        component={ProtectedFace}
        options={{ title: 'Verify identity', headerShown: false }}
      />
      <GuestStack.Screen
        name="LivenessCheck"
        component={ProtectedLiveness}
        options={{ title: 'Capture check', headerShown: false }}
      />
    </GuestStack.Navigator>
  )
}

function ResidentHome() { return <ResidentTabNavigator/> }

function AuthenticatedNavigator() {
  return (
    <AuthStack.Navigator initialRouteName="MainTabs" screenOptions={flowScreenOptions}>
      <AuthStack.Screen
        name="MainTabs"
        component={ResidentHome}
        options={{ headerShown: false }}
      />
      <AuthStack.Screen name="OcrUpload" component={ProtectedOcr} options={{ headerShown: false }} />
      <AuthStack.Screen name="PaymentRecords" component={PaymentRecordsScreen} options={{ title: 'My payment records' }} />
      <AuthStack.Screen name="ServiceAssistant" component={ServiceAssistantScreen} options={{ title: 'OroBot' }} />
      <AuthStack.Screen name="Notifications" component={NotificationsScreen} options={{ headerShown: false }} />
      <AuthStack.Screen name="Camera" component={ProtectedServiceCamera} options={{ title: 'Camera', headerShown: false }} />
      <AuthStack.Screen
        name="FaceVerification"
        component={ProtectedFace}
        options={{ title: 'Selfie verification', headerShown: false }}
      />
      <AuthStack.Screen
        name="LivenessCheck"
        component={ProtectedLiveness}
        options={{ title: 'Capture check', headerShown: false }}
      />
    </AuthStack.Navigator>
  )
}

export default function AppNavigator() {
  const { user, isReady, sessionEpoch } = useAuth()
  const stackKey = user ? `authenticated:${user.id}:${sessionEpoch}` : 'guest'

  if (!isReady) {
    return <LoadingGate />
  }

  return (
    <React.Suspense fallback={<LoadingGate />}><NavigationContainer theme={navTheme}>
      {user ? <SensitiveScreen key={stackKey}><AuthenticatedNavigator /></SensitiveScreen> : __DEV__
        ? <CaptureDraftProvider key={stackKey}><GuestNavigator /></CaptureDraftProvider>
        : <GuestNavigator key={stackKey} />}
    </NavigationContainer></React.Suspense>
  )
}

const styles = StyleSheet.create({
  loading: {
    flex: 1,
    backgroundColor: background,
    alignItems: 'center',
    justifyContent: 'center',
  },
})
