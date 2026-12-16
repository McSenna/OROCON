import type { NavigatorScreenParams } from '@react-navigation/native'

export type OcrAutofillParams = {
  full_name?: string
  address?: string
  birthdate?: string
  id_number?: string
  id_type?: 'national_id' | 'postal_id' | 'drivers_license'
  raw_text?: string
}

/** Modal / flow screens shared by guest and authenticated stacks */
export type SharedFlowParamList = {
  OcrUpload: { capturedImageUri?: string } | undefined
  Camera: { returnTo: 'OcrUpload' | 'Complaint'; complaintUserId?: number }
  FaceVerification: { flow?: 'registration' | 'retry' } | undefined
  LivenessCheck: { flow?: 'registration' | 'retry' } | undefined
}

export type GuestStackParamList = {
  RegistrationIntake: undefined
  PendingKyc: undefined
  RegistrationDetailsReview: undefined
  RegistrationIdSelect: undefined
  RegistrationIdCapture: undefined
  RegistrationIdReview: undefined
  Welcome: undefined
  Login: undefined
  PasswordRecovery: undefined
  RegistrationStatus: undefined
  Register:
    | {
        ocrAutofill?: OcrAutofillParams
        livenessPassed?: boolean
      }
    | undefined
} & SharedFlowParamList

export type DocumentsStackParamList = {
  MyRequests: undefined
  RequestDocument: undefined
}

export type AppointmentsStackParamList = {
  MyAppointments: undefined
  Appointment: undefined
}

export type ComplaintsStackParamList = {
  MyComplaints: undefined
  Complaint: { capturedImageUri?: string; capturedImageOwnerId?: number } | undefined
}

export type ProfileStackParamList = {
  Profile: undefined
  VerificationCenter: undefined
  ChangePassword: undefined
}

export type ResidentTabParamList = {
  DashboardTab: undefined
  ServicesTab: undefined
  RequestsTab: undefined
  DocumentsTab: NavigatorScreenParams<DocumentsStackParamList>
  AppointmentsTab: NavigatorScreenParams<AppointmentsStackParamList>
  ComplaintsTab: NavigatorScreenParams<ComplaintsStackParamList>
  ProfileTab: NavigatorScreenParams<ProfileStackParamList>
}

export type AuthenticatedStackParamList = {
  PaymentRecords: undefined
  ServiceAssistant: undefined
  MainTabs: NavigatorScreenParams<ResidentTabParamList>
  Notifications: undefined
} & SharedFlowParamList

/** @deprecated Use stack-specific param lists; kept for gradual migration */
export type RootStackParamList = GuestStackParamList &
  AuthenticatedStackParamList &
  DocumentsStackParamList &
  AppointmentsStackParamList &
  ComplaintsStackParamList &
  ProfileStackParamList & {
    Dashboard: undefined
    Profile: undefined
    MyRequests: undefined
    MyAppointments: undefined
    MyComplaints: undefined
    RequestDocument: undefined
    Appointment: undefined
    Complaint: { capturedImageUri?: string; capturedImageOwnerId?: number } | undefined
  }

declare global {
  namespace ReactNavigation {
    interface RootParamList extends RootStackParamList {}
  }
}
