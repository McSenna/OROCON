"""One-time local composition edits; no runtime/network/build operations."""
from pathlib import Path
r=Path(__file__).resolve().parents[1]
p=r/'mobile/src/screens/UnifiedServiceScreens.tsx';s=p.read_text(encoding='utf-8');assert 'type GuideTurn' in s
s=s[:s.index('type GuideTurn')] + "export { OroBotScreen as ServiceAssistantScreen } from '../features/orobot/OroBotScreen';\n"
s=s.replace('AppState, Button, Linking, ScrollView, Text, TextInput','AppState, Button, ScrollView, Text');p.write_text(s,encoding='utf-8')
p=r/'mobile/src/navigation/AppNavigator.tsx';s=p.read_text(encoding='utf-8');assert 'function ResidentHome' not in s
s=s.replace('NavigationContainer, DefaultTheme','NavigationContainer, DefaultTheme, getFocusedRouteNameFromRoute')
s="import { OroBotFloatingButton } from '@/src/features/orobot/OroBotFloatingButton'\n"+s
at=s.index('function AuthenticatedNavigator()')
s=s[:at]+'''function ResidentHome({navigation,route}:NativeStackScreenProps<AuthenticatedStackParamList,'MainTabs'>) {
  const tab=getFocusedRouteNameFromRoute(route)
  return <View style={{flex:1}}><ResidentTabNavigator/>{(!tab||tab==='DashboardTab')?<OroBotFloatingButton onPress={()=>navigation.navigate('ServiceAssistant')}/>:null}</View>
}

''' +s[at:]
s=s.replace('component={ResidentTabNavigator}','component={ResidentHome}').replace("options={{ title: 'Service guide' }}","options={{ title: 'OroBot' }}");p.write_text(s,encoding='utf-8')
p=r/'mobile/src/screens/ServicesScreen.tsx';s=p.read_text(encoding='utf-8').replace('title="Service Guide" description="Read approved guidance and configured fees"','title="OroBot — Your Virtual Barangay Assistant" description="Ask about documents, prices, appointments and OroConnect services"');p.write_text(s,encoding='utf-8')
