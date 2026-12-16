import { Ionicons } from '@expo/vector-icons'
import { StyleSheet, Text, View } from 'react-native'
import { border, textPrimary, warning } from '@/src/theme/colors'

type Props = {
  visible: boolean
}

export function OfflineBanner({ visible }: Props) {
  if (!visible) return null
  return (
    <View style={styles.wrap}>
      <Ionicons name="cloud-offline-outline" size={14} color={warning} />
      <Text style={styles.text}>Offline mode. Showing last synced data.</Text>
    </View>
  )
}

const styles = StyleSheet.create({
  wrap: {
    borderRadius: 10,
    borderWidth: 1,
    borderColor: border,
    backgroundColor: '#FFF7E9',
    paddingVertical: 8,
    paddingHorizontal: 10,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    marginBottom: 10,
  },
  text: {
    color: textPrimary,
    fontSize: 12,
    fontWeight: '600',
  },
})
