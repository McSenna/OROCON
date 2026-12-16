import { useMemo } from 'react'

import { useAuth } from '@/src/context/AuthContext'
import type { VerificationStatus } from '@/src/types/user'

export function useVerificationAccess() {
  const { user } = useAuth()
  const status = (user?.verification_status ?? 'unverified') as VerificationStatus
  const caps = user?.service_capabilities

  return useMemo(() => {
    const isVerified = status === 'verified'
    const isPending = status === 'pending'
    const isRejected = status === 'rejected'
    const isUnverified = status === 'unverified' || !status

    return {
      status,
      isVerified,
      isPending,
      isRejected,
      isUnverified,
      canRequestDocuments: isVerified && caps?.identity_assurance === 'full' && caps.document_requests === true,
      canRequestAppointments: isVerified && caps?.identity_assurance === 'full' && caps.appointments === true,
      canFileComplaints: isVerified && (caps?.identity_assurance === 'full' || caps?.identity_assurance === 'name_only') && caps.complaints === true,
      gateMessage: isVerified && caps?.identity_assurance === 'full' && caps.document_requests && caps.appointments
        ? null
        : status === 'suspended'
          ? 'Your account is suspended. Please contact the barangay office.'
        : isVerified && caps?.identity_assurance === 'name_only'
          ? 'Additional identity verification is required for documents and appointments. Contact the barangay office for verification.'
        : isVerified
          ? 'Service access could not be confirmed. Refresh your account status and try again.'
        : isPending
          ? 'Verification under review. Document and appointment requests unlock after approval.'
          : isRejected
            ? 'Verification was rejected. Contact the barangay office for review.'
            : 'Complete identity verification to request documents and appointments.',
    }
  }, [status, caps])
}
