import type { ReactElement, ReactNode } from 'react'
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, type RefreshControlProps } from 'react-native'
import { SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context'

import { TAB_BAR_SCROLL_PADDING } from '@/src/navigation/layout'
import { background } from '@/src/theme/colors'
import { spacing } from '@/src/theme/spacing'

type Props = {
  children: ReactNode
  /** True when the bottom tab bar is hidden (focused transaction screens). */
  hideTabBar?: boolean
  /** Optional pull-to-refresh element rendered by the owning screen. */
  refreshControl?: ReactElement<RefreshControlProps>
}

/**
 * Services-local screen shell: real device insets at the top, scroll content
 * that clears the floating tab bar, and iOS keyboard avoidance.
 * Android keyboard resize is handled by the OS default (adjustResize).
 */
export function ServiceScreenShell({ children, hideTabBar = false, refreshControl }: Props) {
  const insets = useSafeAreaInsets()
  return (
    <SafeAreaView style={styles.safe} edges={['top', 'left', 'right']}>
      <KeyboardAvoidingView
        style={styles.flex}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView
          keyboardDismissMode="on-drag"
          style={styles.flex}
          contentContainerStyle={[
            styles.content,
            { paddingBottom: (hideTabBar ? 24 : TAB_BAR_SCROLL_PADDING) + insets.bottom },
          ]}
          refreshControl={refreshControl}
          keyboardShouldPersistTaps="handled">
          {children}
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  )
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: background },
  flex: { flex: 1 },
  content: { width: '100%', maxWidth: 640, alignSelf: 'center', paddingHorizontal: spacing.page, paddingVertical: spacing.md },
})
