import type { NativeStackScreenProps } from '@react-navigation/native-stack'
import { Pressable, StyleSheet, Text, View } from 'react-native'
import { SafeAreaView } from 'react-native-safe-area-context'

import { useVerificationFlow } from '../context/VerificationContext'
import type { GuestStackParamList } from '../navigation/types'

type Props = NativeStackScreenProps<GuestStackParamList, 'Welcome'>

export default function HomeScreen({ navigation }: Props) {
  const { resetFlow } = useVerificationFlow()

  return (
    <SafeAreaView style={styles.safe}>
      <View style={styles.hero}>
        <Text style={styles.kicker}>Smart resident verification workflow</Text>
        <Text style={styles.title}>Identity verification for manual review</Text>
        <Text style={styles.body}>
          Capture a selfie, complete a short guided capture check, and send the submission to OroConnect for
          operational logging and staff review. The capture steps are not biometric proof.
        </Text>
        <Pressable
          style={({ pressed }) => [styles.cta, pressed && { opacity: 0.9 }]}
          onPress={() => {
            resetFlow()
            navigation.navigate('FaceVerification')
          }}
        >
          <Text style={styles.ctaText}>Start verification</Text>
        </Pressable>
      </View>
    </SafeAreaView>
  )
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: '#0A1628' },
  hero: { flex: 1, paddingHorizontal: 22, paddingTop: 12, justifyContent: 'center', gap: 14 },
  kicker: { color: '#C8922A', fontSize: 13, letterSpacing: 0.6, textTransform: 'uppercase', fontWeight: '600' },
  title: { color: '#F0EAD6', fontSize: 28, fontWeight: '800', lineHeight: 34 },
  body: { color: '#8A9BB5', fontSize: 15, lineHeight: 22 },
  cta: {
    marginTop: 8,
    alignSelf: 'flex-start',
    backgroundColor: '#C8922A',
    paddingVertical: 14,
    paddingHorizontal: 18,
    borderRadius: 14,
  },
  ctaText: { color: '#0A1628', fontSize: 16, fontWeight: '800' },
})
