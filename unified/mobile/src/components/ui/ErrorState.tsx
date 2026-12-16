import { Pressable, StyleSheet, Text, View } from 'react-native'

import { globalStyles } from '@/src/theme/styles'

type Props = {
  message: string
  onRetry?: () => void
}

export function ErrorState({ message, onRetry }: Props) {
  return (
    <View style={styles.wrap}>
      <Text style={styles.title}>Unable to connect to the server</Text>
      <Text style={styles.message}>{message}</Text>
      {onRetry ? (
        <Pressable style={globalStyles.buttonOutline} onPress={onRetry}>
          <Text style={globalStyles.buttonOutlineText}>Retry</Text>
        </Pressable>
      ) : null}
    </View>
  )
}

const styles = StyleSheet.create({
  wrap: {
    borderRadius: 12,
    borderWidth: 1,
    borderColor: 'rgba(220,38,38,0.25)',
    backgroundColor: 'rgba(127,29,29,0.15)',
    padding: 12,
    gap: 8,
  },
  title: {
    color: '#FECACA',
    fontSize: 14,
    fontWeight: '700',
  },
  message: {
    color: '#FCA5A5',
    fontSize: 12,
    lineHeight: 18,
  },
})
