import { NavigationContainer, DefaultTheme } from '@react-navigation/native'
import { createNativeStackNavigator } from '@react-navigation/native-stack'
import { ActivityIndicator, StyleSheet, View } from 'react-native'

import { useAuth } from '@/src/context/AuthContext'
import { CameraScreen } from '@/src/screens/CameraScreen'
import FaceVerificationScreen from '@/src/screens/FaceVerificationScreen'
import LivenessCheckScreen from '@/src/screens/LivenessCheckScreen'
import { LoginScreen } from '@/src/screens/LoginScreen'
import { NotificationsScreen } from '@/src/screens/NotificationsScreen'
import { PasswordRecoveryScreen } from '@/src/screens/PasswordRecoveryScreen'
import { OcrUploadScreen } from '@/src/screens/OcrUploadScreen'
import { RegisterScreen } from '@/src/screens/RegisterScreen'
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

const GuestStack = createNativeStackNavigator<GuestStackParamList>()
const AuthStack = createNativeStackNavigator<AuthenticatedStackParamList>()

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
      {__DEV__ ? <GuestStack.Group>
        <GuestStack.Screen name="RegistrationDetailsReview" component={RegistrationDetailsReviewScreen} options={{ title: 'Synthetic form review' }} />
        <GuestStack.Screen name="RegistrationIdSelect" component={IdSelectionScreen} options={{ title: 'Synthetic ID capture' }} />
        <GuestStack.Screen name="RegistrationIdCapture" component={IdCaptureScreen} options={{ title: 'Capture front' }} />
        <GuestStack.Screen name="RegistrationIdReview" component={IdCaptureReviewScreen} options={{ title: 'Local review' }} />
      </GuestStack.Group> : null}
      <GuestStack.Screen name="Login" component={LoginScreen} options={{ title: 'Sign In' }} />
      <GuestStack.Screen name="PasswordRecovery" component={PasswordRecoveryScreen} options={{ title: 'Recover password' }} />
      <GuestStack.Screen name="RegistrationStatus" component={RegistrationStatusScreen} options={{ title: 'Registration status', headerBackVisible: false }} />
      <GuestStack.Screen name="Register" component={RegisterScreen} options={{ title: 'Create Account' }} />
      <GuestStack.Screen name="OcrUpload" component={OcrUploadScreen} options={{ headerShown: false }} />
      <GuestStack.Screen name="Camera" component={CameraScreen} options={{ title: 'Camera', headerShown: false }} />
      <GuestStack.Screen
        name="FaceVerification"
        component={FaceVerificationScreen}
        options={{ title: 'Verify identity', headerShown: false }}
      />
      <GuestStack.Screen
        name="LivenessCheck"
        component={LivenessCheckScreen}
        options={{ title: 'Capture check', headerShown: false }}
      />
    </GuestStack.Navigator>
  )
}

function AuthenticatedNavigator() {
  return (
    <AuthStack.Navigator initialRouteName="MainTabs" screenOptions={flowScreenOptions}>
      <AuthStack.Screen
        name="MainTabs"
        component={ResidentTabNavigator}
        options={{ headerShown: false }}
      />
      <AuthStack.Screen name="OcrUpload" component={OcrUploadScreen} options={{ headerShown: false }} />
      <AuthStack.Screen name="Notifications" component={NotificationsScreen} options={{ headerShown: false }} />
      <AuthStack.Screen name="Camera" component={CameraScreen} options={{ title: 'Camera', headerShown: false }} />
      <AuthStack.Screen
        name="FaceVerification"
        component={FaceVerificationScreen}
        options={{ title: 'Selfie verification', headerShown: false }}
      />
      <AuthStack.Screen
        name="LivenessCheck"
        component={LivenessCheckScreen}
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
    <NavigationContainer theme={navTheme}>
      {user ? <AuthenticatedNavigator key={stackKey} /> : __DEV__
        ? <CaptureDraftProvider key={stackKey}><GuestNavigator /></CaptureDraftProvider>
        : <GuestNavigator key={stackKey} />}
    </NavigationContainer>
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
