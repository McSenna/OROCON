/**
 * @deprecated Prefer useRegistration — kept for existing verification screens.
 */

import React from 'react'

import { RegistrationProvider, useRegistration } from './RegistrationContext'

export function VerificationProvider({ children }: { children: React.ReactNode }) {
  return <RegistrationProvider>{children}</RegistrationProvider>
}

export function useVerificationFlow() {
  const reg = useRegistration()
  return {
    selfieUri: reg.selfieUri,
    setSelfieUri: reg.setSelfieUri,
    livenessPassed: reg.livenessPassed,
    setLivenessPassed: reg.setLivenessPassed,
    resetFlow: reg.resetRegistration,
  }
}
