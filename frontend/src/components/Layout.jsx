/**
 * OROCONNECT Admin shell: dark navy sidebar + light workspace + nested routes.
 */
import { useState } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import Sidebar from './Sidebar.jsx'
import Navbar from './Navbar.jsx'

const titles = {
  '/dashboard': { title: 'Dashboard', subtitle: 'Overview of barangay service activity' },
  '/documents': { title: 'Document Requests', subtitle: 'Resident document processing queue' },
  '/document-types': { title: 'Document Types', subtitle: 'Manage available document services' },
  '/document-pricing': { title: 'Document Pricing', subtitle: 'Set and manage official document fees' },
  '/payments': { title: 'Payments', subtitle: 'Payment status and receipt recording for document requests' },
  '/residents': { title: 'Residents', subtitle: 'Registered residents and verification' },
  '/appointments': { title: 'Appointments', subtitle: 'Resident appointment requests' },
  '/appointment-settings': { title: 'Appointment Settings', subtitle: 'Schedules, slots and availability' },
  '/appointment-announcements': { title: 'Appointment Announcements', subtitle: 'Closure and schedule notices' },
  '/announcements': { title: 'Announcements', subtitle: 'Barangay-wide public notices' },
  '/complaints': { title: 'Complaints', subtitle: 'Resident complaints and responses' },
  '/notifications': { title: 'Notifications', subtitle: 'SMS / email delivery operations' },
  '/identity-verification': { title: 'Verification Analytics', subtitle: 'Identity verification insights' },
  '/verification-queue': { title: 'Verification Queue', subtitle: 'Manual review and approvals' },
  '/ocr': { title: 'OCR Analytics', subtitle: 'Document scan quality monitoring' },
  '/scheduled-notifications': { title: 'Scheduled Notifications', subtitle: 'Upcoming queued messages' },
  '/activity-logs': { title: 'Activity Logs', subtitle: 'Administrator actions and system changes' },
}

export default function Layout() {
  const location = useLocation()
  const meta = titles[location.pathname] ?? { title: 'OroConnect', subtitle: 'Barangay Services System' }
  const [sidebarOpen, setSidebarOpen] = useState(false)

  return (
    <div className="min-h-screen bg-workspace text-slate-900">
      <Sidebar open={sidebarOpen} onClose={() => setSidebarOpen(false)} />
      <Navbar title={meta.title} subtitle={meta.subtitle} onMenu={() => setSidebarOpen(true)} />
      <main className="min-h-screen px-4 pb-8 pt-[68px] sm:px-6 lg:ml-60 lg:px-6">
        <div className="mx-auto w-full max-w-7xl">
          <Outlet />
        </div>
      </main>
    </div>
  )
}
