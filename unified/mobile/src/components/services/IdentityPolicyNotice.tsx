import { Ionicons } from '@expo/vector-icons'
import { useNavigation, type ParamListBase } from '@react-navigation/native'
import type { NativeStackNavigationProp } from '@react-navigation/native-stack'
import { ScrollView, StyleSheet, Text, View } from 'react-native'
import { SafeAreaView } from 'react-native-safe-area-context'
import { PrimaryButton } from '@/src/components/PrimaryButton'
import { background, border, gold, navy, textSecondary } from '@/src/theme/colors'
import { typography } from '@/src/theme/typography'

/** A restricted state, never an authorization or an alternate identity workflow. */
export function IdentityPolicyNotice() {
  const navigation = useNavigation<NativeStackNavigationProp<ParamListBase>>()
  const guest = navigation.getState().routeNames.includes('Login')
  return <SafeAreaView style={styles.screen} edges={['left', 'right', 'bottom']}>
    <ScrollView contentContainerStyle={styles.content}>
    <View style={styles.card}>
      <View style={styles.icon}><Ionicons name="shield-checkmark-outline" size={36} color={navy}/></View>
      <Text accessibilityRole="header" style={styles.heading}>Resident registration</Text>
      <Text style={styles.badge}>Awaiting institutional authorization</Text>
      <Text style={styles.body}>Registration and identity capture are unavailable pending institutional approval.</Text>
      <Text style={styles.body}>Existing account holders can sign in and use barangay services. Contact the barangay office for assistance.</Text>
      <PrimaryButton label={guest ? 'Back to Login' : 'Back to Home'} onPress={() => navigation.navigate(guest ? 'Login' : 'MainTabs')} style={styles.action}/>
    </View>
    </ScrollView>
  </SafeAreaView>
}
const styles = StyleSheet.create({
  screen:{flex:1,backgroundColor:background},content:{padding:16},
  card:{width:'100%',maxWidth:600,alignSelf:'center',backgroundColor:'#FFFFFF',borderColor:border,borderWidth:1,borderRadius:20,padding:20,gap:16},
  icon:{alignSelf:'flex-start',backgroundColor:'#FFF7DE',padding:14,borderRadius:18},
  heading:{...typography.heading,color:navy},badge:{...typography.label,color:navy,borderLeftWidth:4,borderLeftColor:gold,paddingLeft:12},
  body:{...typography.body,color:textSecondary},action:{width:'100%',marginTop:4},
})
