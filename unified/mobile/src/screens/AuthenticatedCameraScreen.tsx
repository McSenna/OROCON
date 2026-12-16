import type { ComponentProps } from 'react'
import { Text } from 'react-native'
import { CameraScreen } from './CameraScreen'
import { useAuth } from '@/src/context/AuthContext'
import { useVerificationAccess } from '@/src/hooks/useVerificationAccess'
import { officialApplicationEnabled, officialRegistrationEnabled } from '@/src/config/registrationRelease'
import { IdentityPolicyNotice } from '@/src/components/services/IdentityPolicyNotice'
import { ServiceScreenShell } from '@/src/components/services/ServiceScreenShell'

/** Ordinary complaint photography has no authority to capture identity evidence. */
export function AuthenticatedCameraScreen(props: ComponentProps<typeof CameraScreen>) {
  const { user } = useAuth()
  const { canFileComplaints } = useVerificationAccess()
  if (props.route.params?.returnTo === 'Complaint') {
    if (!user || !canFileComplaints || props.route.params.complaintUserId !== user.id) {
      return <ServiceScreenShell hideTabBar><Text accessibilityRole="alert">Complaint camera access could not be confirmed. Return to your complaint and refresh your account status.</Text></ServiceScreenShell>
    }
    return <CameraScreen {...props}/>
  }
  if (officialApplicationEnabled() && !officialRegistrationEnabled()) return <IdentityPolicyNotice/>
  return <CameraScreen {...props}/>
}
