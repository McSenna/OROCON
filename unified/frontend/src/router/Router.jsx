import { privateSyntheticToolsEnabled } from '../constants/releaseUi.js'
/**
 * OROCONNECT — public information pages and protected administrator routes
 */
import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router-dom'
import LocalDevelopmentNotice from '../components/LocalDevelopmentNotice.jsx'
import Layout from '../components/Layout.jsx'
import ProtectedRoute from '../components/ProtectedRoute.jsx'

import Login from '../pages/Login.jsx'
import PasswordRecovery from '../pages/PasswordRecovery.jsx'
import Dashboard from '../pages/Dashboard.jsx'
import Documents from '../pages/Documents.jsx'
import DocumentTypes from '../pages/DocumentTypes.jsx'
import Residents from '../pages/Residents.jsx'
import Appointments from '../pages/Appointments.jsx'
import AppointmentSettings from '../pages/AppointmentSettings.jsx'
import AppointmentAnnouncements from '../pages/AppointmentAnnouncements.jsx'
import BarangayOfficials from '../pages/BarangayOfficials.jsx'
import Announcements from '../pages/Announcements.jsx'
import Complaints from '../pages/Complaints.jsx'
import NotificationAnalytics from '../admin/notifications/NotificationAnalytics.jsx'
import OcrAnalytics from '../admin/ocr/OcrAnalytics.jsx'
import IdentityVerification from '../pages/IdentityVerification.jsx'
import VerificationQueuePage from '../pages/VerificationQueuePage.jsx'
import ScheduledNotifications from '../pages/ScheduledNotifications.jsx'
import ActivityLogs from '../pages/ActivityLogs.jsx'
import DemoAccounts from '../pages/DemoAccounts.jsx'
import LandingPage from '../pages/LandingPage.jsx'
import DownloadPage from '../pages/DownloadPage.jsx'
import DocumentFinance from '../pages/DocumentFinance.jsx'
import FeesPayments from '../pages/FeesPayments.jsx'
import ServiceAnalytics from '../pages/ServiceAnalytics.jsx'
import RegistrationIntakeReview from '../pages/RegistrationIntakeReview.jsx'

function PublicDevelopmentNotice() {
  const {pathname}=useLocation()
  return ['/', '/download', '/login', '/forgot-password'].includes(pathname) ? <LocalDevelopmentNotice /> : null
}
export default function Router() {
  return (
    <BrowserRouter>
      <PublicDevelopmentNotice />
      <Routes>
        <Route path="/" element={<LandingPage />} />
        <Route path="/download" element={<DownloadPage />} />
        <Route path="/login" element={<Login />} />
        <Route path="/forgot-password" element={<PasswordRecovery />} />

        <Route element={<ProtectedRoute />}>
          <Route element={<Layout />}>
            <Route path="dashboard" element={<Dashboard />} />
            <Route path="documents" element={<Documents />} />
            <Route path="document-finance" element={<DocumentFinance />} />
            <Route path="fees-payments" element={<FeesPayments />} />
            <Route path="service-analytics" element={<ServiceAnalytics autoLoad />} />
            <Route path="document-types" element={<DocumentTypes />} />
            <Route path="residents" element={<Residents />} />
            <Route path="appointments" element={<Appointments />} />
            <Route path="appointment-settings" element={<AppointmentSettings />} />
            <Route path="appointment-announcements" element={<AppointmentAnnouncements />} />
            <Route path="barangay-officials" element={<BarangayOfficials />} />
            <Route path="announcements" element={<Announcements />} />
            <Route path="complaints" element={<Complaints />} />
            <Route path="notifications" element={<NotificationAnalytics />} />
            <Route path="ocr" element={<OcrAnalytics />} />
            <Route path="identity-verification" element={<IdentityVerification />} />
            <Route path="verification-queue" element={<VerificationQueuePage />} />
            <Route path="registration-intake" element={<RegistrationIntakeReview />} />
            <Route path="scheduled-notifications" element={<ScheduledNotifications />} />
            <Route path="activity-logs" element={<ActivityLogs />} />
            <Route path="demo-accounts" element={privateSyntheticToolsEnabled ? <DemoAccounts /> : <Navigate to="/dashboard" replace />} />
          </Route>
        </Route>

        <Route path="*" element={<Navigate to="/login" replace />} />
      </Routes>
    </BrowserRouter>
  )
}
