/**
 * OROCONNECT — persistent resident bottom tabs + per-tab stacks.
 */
import { Ionicons } from '@expo/vector-icons'
import { getFocusedRouteNameFromRoute } from '@react-navigation/native'
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs'
import { createNativeStackNavigator } from '@react-navigation/native-stack'
import type { ComponentProps } from 'react'
import { createContext, useContext, useMemo } from 'react'
import { Platform, StyleSheet, Text, useWindowDimensions } from 'react-native'
import { useSafeAreaInsets } from 'react-native-safe-area-context'

import { useAuth } from '@/src/context/AuthContext'
import { useResidentBadges } from '@/src/hooks/useResidentBadges'
import { AppointmentScreen } from '@/src/screens/AppointmentScreen'
import { ChangePasswordScreen } from '@/src/screens/ChangePasswordScreen'
import { ComplaintScreen } from '@/src/screens/ComplaintScreen'
import { DashboardScreen } from '@/src/screens/DashboardScreen'
import { MyAppointmentsScreen } from '@/src/screens/MyAppointmentsScreen'
import { MyComplaintsScreen } from '@/src/screens/MyComplaintsScreen'
import { MyRequestsScreen } from '@/src/screens/MyRequestsScreen'
import { ProfileScreen } from '@/src/screens/ProfileScreen'
import { RequestDocumentScreen } from '@/src/screens/RequestDocumentScreen'
import { RequestsScreen } from '@/src/screens/RequestsScreen'
import { ServicesScreen } from '@/src/screens/ServicesScreen'
import { VerificationCenterScreen } from '@/src/screens/VerificationCenterScreen'
import { background, border, primary, primarySoft, surface, textSecondary } from '@/src/theme/colors'
import { radius, spacing, touchTarget } from '@/src/theme/spacing'
import { typography } from '@/src/theme/typography'
import { tabMetrics } from './layout'
import { OperationalTabBar } from './OperationalTabBar'

import type {
  AppointmentsStackParamList,
  ComplaintsStackParamList,
  DocumentsStackParamList,
  ProfileStackParamList,
  ResidentTabParamList,
} from './types'

const Tab = createBottomTabNavigator<ResidentTabParamList>()
const BadgeRefreshContext = createContext<() => void>(() => {})

const DocumentsStack = createNativeStackNavigator<DocumentsStackParamList>()
const AppointmentsStack = createNativeStackNavigator<AppointmentsStackParamList>()
const ComplaintsStack = createNativeStackNavigator<ComplaintsStackParamList>()
const ProfileStack = createNativeStackNavigator<ProfileStackParamList>()

const TAB_ACTIVE = primary
const TAB_INACTIVE = textSecondary

const nestedScreenOptions = {
  headerShown: false as const,
  contentStyle: { backgroundColor: background },
}

type IonIconName = ComponentProps<typeof Ionicons>['name']

function tabIcon(
  focused: boolean,
  outline: IonIconName,
  filled: IonIconName
): IonIconName {
  return focused ? filled : outline
}

function labelFor(title: string) {
  return function TabLabel({ color }: { color: string }) {
    return <Text style={[styles.tabLabel, { color }]}>{title}</Text>
  }
}

function DocumentsStackScreen() {
  const refreshBadges = useContext(BadgeRefreshContext)
  return (
    <DocumentsStack.Navigator screenOptions={nestedScreenOptions} initialRouteName="MyRequests" screenListeners={{ state: refreshBadges }}>
      <DocumentsStack.Screen name="MyRequests" component={MyRequestsScreen} />
      <DocumentsStack.Screen name="RequestDocument" component={RequestDocumentScreen} />
    </DocumentsStack.Navigator>
  )
}

function AppointmentsStackScreen() {
  return (
    <AppointmentsStack.Navigator screenOptions={nestedScreenOptions} initialRouteName="MyAppointments">
      <AppointmentsStack.Screen name="MyAppointments" component={MyAppointmentsScreen} />
      <AppointmentsStack.Screen name="Appointment" component={AppointmentScreen} />
    </AppointmentsStack.Navigator>
  )
}

function ComplaintsStackScreen() {
  const refreshBadges = useContext(BadgeRefreshContext)
  return (
    <ComplaintsStack.Navigator screenOptions={nestedScreenOptions} initialRouteName="MyComplaints" screenListeners={{ state: refreshBadges }}>
      <ComplaintsStack.Screen name="MyComplaints" component={MyComplaintsScreen} />
      <ComplaintsStack.Screen name="Complaint" component={ComplaintScreen} />
    </ComplaintsStack.Navigator>
  )
}

function ProfileStackScreen() {
  return (
    <ProfileStack.Navigator screenOptions={nestedScreenOptions}>
      <ProfileStack.Screen name="Profile" component={ProfileScreen} />
      <ProfileStack.Screen name="VerificationCenter" component={VerificationCenterScreen} />
      <ProfileStack.Screen name="ChangePassword" component={ChangePasswordScreen} />
    </ProfileStack.Navigator>
  )
}

export default function ResidentTabNavigator() {
  const insets = useSafeAreaInsets()
  const { fontScale, width } = useWindowDimensions()
  const { user, sessionEpoch } = useAuth()
  const tabBarBottom = Math.max(insets.bottom, Platform.OS === 'android' ? 8 : 0)
  const { badges, refreshBadges } = useResidentBadges(user?.id, sessionEpoch, user?.verification_status)

  const baseTabBarStyle = useMemo(
    () => [
      styles.tabBar,
      {
        ...tabMetrics(fontScale, tabBarBottom, width - insets.left - insets.right),
        paddingTop: 8,
        marginHorizontal: spacing.sm,
      },
    ],
    [fontScale, tabBarBottom, width, insets.left, insets.right]
  )

  const commonScreenOptions = useMemo(
    () => ({
      headerShown: false,
      tabBarShowLabel: true,
      tabBarActiveTintColor: TAB_ACTIVE,
      tabBarInactiveTintColor: TAB_INACTIVE,
      tabBarActiveBackgroundColor: primarySoft,
      tabBarInactiveBackgroundColor: 'transparent',
      tabBarHideOnKeyboard: true,
      tabBarLabelPosition: 'below-icon' as const,
      tabBarAllowFontScaling: true,
      tabBarStyle: baseTabBarStyle,
      tabBarLabelStyle: styles.tabLabel,
      tabBarItemStyle: styles.tabItem,
      sceneContainerStyle: { backgroundColor: background },
      animation: 'shift' as const,
    }),
    [baseTabBarStyle]
  )

  // Focused transaction screens (RequestDocument / Appointment / Complaint /
  // ChangePassword) hide the tab bar for a distraction-free form. List screens keep it.
  // This only toggles tabBarStyle — stacks stay mounted, so form state is preserved.
  const hiddenTabOptions = ({ route }: any) => {
    const focused = getFocusedRouteNameFromRoute(route)
    const hide = focused === 'RequestDocument' || focused === 'Appointment' || focused === 'Complaint' || focused === 'ChangePassword'
    return {
      tabBarButton: () => null,
      tabBarStyle: hide ? { display: 'none' as const } : baseTabBarStyle,
    }
  }

  return (
    <BadgeRefreshContext.Provider value={refreshBadges}>
    <Tab.Navigator
      tabBar={props => <OperationalTabBar {...props}/>}
      initialRouteName="DashboardTab"
      screenListeners={{ state: refreshBadges }}
      screenOptions={commonScreenOptions}>
      <Tab.Screen
        name="DashboardTab"
        component={DashboardScreen}
        options={{
          tabBarLabel: labelFor('Home'),
          tabBarAccessibilityLabel: 'Home',
          tabBarIcon: ({ focused, color, size }) => (
            <Ionicons
              name={tabIcon(focused, 'home-outline', 'home')}
              size={size}
              color={color}
            />
          ),
        }}
      />
      <Tab.Screen
        name="ServicesTab"
        component={ServicesScreen}
        options={{
          tabBarLabel: labelFor('Services'),
          tabBarAccessibilityLabel: 'Services',
          tabBarIcon: ({ focused, color, size }) => (
            <Ionicons
              name={tabIcon(focused, 'grid-outline', 'grid')}
              size={size}
              color={color}
            />
          ),
        }}
      />
      <Tab.Screen
        name="RequestsTab"
        component={RequestsScreen}
        options={{
          tabBarLabel: labelFor('Requests'),
          tabBarAccessibilityLabel: badges.docsPending > 0 ? `Requests, ${badges.docsPending} pending documents` : 'Requests',
          tabBarBadge: badges.docsPending > 0 ? badges.docsPending : undefined,
          tabBarBadgeStyle: styles.badge,
          tabBarIcon: ({ focused, color, size }) => (
            <Ionicons
              name={tabIcon(focused, 'clipboard-outline', 'clipboard')}
              size={size}
              color={color}
            />
          ),
        }}
      />
      <Tab.Screen
        name="AppointmentsTab"
        component={AppointmentsStackScreen}
        options={hiddenTabOptions}
      />
      <Tab.Screen
        name="DocumentsTab"
        component={DocumentsStackScreen}
        options={hiddenTabOptions}
      />
      <Tab.Screen
        name="ComplaintsTab"
        component={ComplaintsStackScreen}
        options={hiddenTabOptions}
      />
      <Tab.Screen
        name="ProfileTab"
        component={ProfileStackScreen}
        options={({ route }) => ({
          tabBarLabel: labelFor('Profile'),
          tabBarAccessibilityLabel: badges.verificationAlerts > 0 ? 'Profile, verification needs attention' : 'Profile',
          tabBarBadge: badges.verificationAlerts > 0 ? '!' : undefined,
          tabBarBadgeStyle: styles.badge,
          tabBarIcon: ({ focused, color, size }) => (
            <Ionicons
              name={tabIcon(focused, 'person-outline', 'person')}
              size={size}
              color={color}
            />
          ),
          // Hide the floating bar on the Change Password security screen only.
          tabBarStyle:
            getFocusedRouteNameFromRoute(route) === 'ChangePassword'
              ? { display: 'none' as const }
              : baseTabBarStyle,
        })}
      />
    </Tab.Navigator>
    </BadgeRefreshContext.Provider>
  )
}

const styles = StyleSheet.create({
  tabBar: {
    backgroundColor: surface,
    borderWidth: 1,
    borderColor: border,
    borderTopLeftRadius: radius.lg,
    borderTopRightRadius: radius.lg,
    elevation: 3,
  },
  tabLabel: {
    ...typography.tab,
    textAlign: 'center',
    maxWidth: '100%',
    flexShrink: 1,
    marginTop: 2,
  },
  tabItem: {
    flex: 1,
    minWidth: 0,
    paddingTop: 2,
    minHeight: touchTarget,
    borderRadius: radius.md,
    marginHorizontal: 2,
  },
  badge: {
    backgroundColor: primary,
    color: '#FFFFFF',
    fontSize: 10,
    fontWeight: '800',
  },
})
