/**
 * Temporary onboarding state across Register → Face → Liveness screens.
 */

import React, { createContext, useCallback, useContext, useMemo, useState } from 'react'

import type { OcrAutofillParams } from '@/src/navigation/types'

export type RegistrationContextValue = {
  name: string
  email: string
  phone: string
  setName: (v: string) => void
  setEmail: (v: string) => void
  setPhone: (v: string) => void
  ocrData: OcrAutofillParams | null
  setOcrData: (data: OcrAutofillParams | null) => void
  idImageUri: string | null
  setIdImageUri: (uri: string | null) => void
  idType: OcrAutofillParams['id_type'] | null
  setIdType: (type: OcrAutofillParams['id_type'] | null) => void
  selfieUri: string | null
  setSelfieUri: (uri: string | null) => void
  livenessPassed: boolean
  setLivenessPassed: (v: boolean) => void
  verificationStatus: string | null
  setVerificationStatus: (status: string | null) => void
  resetRegistration: () => void
}

const RegistrationContext = createContext<RegistrationContextValue | null>(null)

export function RegistrationProvider({ children }: { children: React.ReactNode }) {
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [phone, setPhone] = useState('')
  const [ocrData, setOcrData] = useState<OcrAutofillParams | null>(null)
  const [idImageUri, setIdImageUri] = useState<string | null>(null)
  const [idType, setIdType] = useState<OcrAutofillParams['id_type'] | null>(null)
  const [selfieUri, setSelfieUri] = useState<string | null>(null)
  const [livenessPassed, setLivenessPassed] = useState(false)
  const [verificationStatus, setVerificationStatus] = useState<string | null>(null)

  const resetRegistration = useCallback(() => {
    setName('')
    setEmail('')
    setPhone('')
    setOcrData(null)
    setIdImageUri(null)
    setIdType(null)
    setSelfieUri(null)
    setLivenessPassed(false)
    setVerificationStatus(null)
  }, [])

  const value = useMemo(
    () => ({
      name,
      email,
      phone,
      setName,
      setEmail,
      setPhone,
      ocrData,
      setOcrData,
      idImageUri,
      setIdImageUri,
      idType,
      setIdType,
      selfieUri,
      setSelfieUri,
      livenessPassed,
      setLivenessPassed,
      verificationStatus,
      setVerificationStatus,
      resetRegistration,
    }),
    [name, email, phone, ocrData, idImageUri, idType, selfieUri, livenessPassed, verificationStatus, resetRegistration]
  )

  return <RegistrationContext.Provider value={value}>{children}</RegistrationContext.Provider>
}

export function useRegistration(): RegistrationContextValue {
  const ctx = useContext(RegistrationContext)
  if (!ctx) throw new Error('useRegistration must be used within RegistrationProvider')
  return ctx
}
