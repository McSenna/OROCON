/**
 * OROCONNECT Admin shell: dark navy sidebar + light workspace + nested routes.
 */
import { useState } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import Sidebar from './Sidebar.jsx'
import Navbar from './Navbar.jsx'
import { IdentityPolicyBoundary } from './IdentityPolicyContext.jsx'
import { privateSyntheticToolsEnabled } from '../constants/releaseUi.js'
import LocalDevelopmentNotice from './LocalDevelopmentNotice.jsx'

const titles = {
  '/dashboard': { title: 'Dashboard', subtitle: 'Overview of barangay service activity' },
  '/documents': { title: 'Document Requests', subtitle: 'Resident document processing queue' },
  '/fees-payments': { title: 'Fees & Payment Records', subtitle: 'Official service fees and payment state of document requests' },
  '/document-finance': { title: 'Cashier & pricing', subtitle: 'Document prices and authorized payment operations' },
  '/service-analytics': { title: 'Service analytics', subtitle: 'Reports, transaction records and database aggregates' },
  '/document-types': { title: 'Document Types', subtitle: 'Manage available document services' },
  '/residents': { title: 'Residents', subtitle: 'Registered residents and verification' },
  '/appointments': { title: 'Appointments', subtitle: 'Resident appointment requests' },
  '/appointment-settings': { title: 'Appointment Settings', subtitle: 'Schedules, slots and availability' },
  '/appointment-announcements': { title: 'Appointment Announcements', subtitle: 'Closure and schedule notices' },
  '/barangay-officials': { title: 'Appointment Officials', subtitle: 'Officials available for scheduled appointments' },
  ...(privateSyntheticToolsEnabled ? { '/demo-accounts': { title: 'DEMO Linked Accounts', subtitle: 'Existing synthetic account batches' } } : {}),
  '/announcements': { title: 'Announcements', subtitle: 'Barangay-wide public notices' },
  '/complaints': { title: 'Complaints', subtitle: 'Resident complaints and responses' },
  '/notifications': { title: 'Notifications', subtitle: 'SMS / email delivery operations' },
  '/identity-verification': { title: 'Verification Analytics', subtitle: 'Identity verification insights' },
  '/verification-queue': { title: 'Verification Queue', subtitle: 'Manual review and approvals' },
  '/registration-intake': { title: 'Registration intake', subtitle: 'Applicant corrections and manual identity review' },
  '/ocr': { title: 'OCR Analytics', subtitle: 'Document scan quality monitoring' },
  '/scheduled-notifications': { title: 'Scheduled Notifications', subtitle: 'Upcoming queued messages' },
  '/activity-logs': { title: 'Activity Logs', subtitle: 'Administrator actions and system changes' },
}

export default function Layout() {
  const location = useLocation()
  const meta = titles[location.pathname] ?? { title: 'OroConnect', subtitle: 'Barangay Services System' }
  const [sidebarOpen, setSidebarOpen] = useState(false)
  const releaseScope = import.meta.env.VITE_RELEASE_SCOPE
  const identityPolicyPending = releaseScope === 'core-services-kyc-disabled'
  const basicManualScope = releaseScope === 'basic-ocr-manual-registration'
  const identityPage = ['/identity-verification', '/verification-queue', '/registration-intake', '/ocr'].some(path => location.pathname === path || location.pathname.startsWith(path + '/'))

  return (
    <div className="min-h-screen bg-workspace text-slate-900">
      <Sidebar open={sidebarOpen} onClose={() => setSidebarOpen(false)} />
      <Navbar title={meta.title} subtitle={meta.subtitle} onMenu={() => setSidebarOpen(true)} />
      <main className="min-h-screen min-w-0 px-4 pb-8 pt-[68px] sm:px-6 lg:ml-60 lg:px-6">
        <div className="mx-auto w-full max-w-7xl">
          <LocalDevelopmentNotice />
          {identityPolicyPending && !identityPage && <p role="status" className="mb-4 rounded border border-amber-300 bg-amber-50 p-3 text-sm">Identity capture and verification approval are unavailable pending institutional policy approval. Existing core barangay services remain available.</p>}
          <IdentityPolicyBoundary restricted={identityPage && (identityPolicyPending || (basicManualScope && location.pathname !== '/registration-intake'))}><Outlet /></IdentityPolicyBoundary>
        </div>
      </main>
    </div>
  )
}
