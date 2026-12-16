import { FiActivity, FiBell, FiCalendar, FiClipboard, FiClock, FiCreditCard, FiFileText, FiGrid, FiInbox, FiShield, FiUsers, FiUserCheck } from 'react-icons/fi'

export const SIDEBAR_SECTIONS = [
  {
    title: 'Overview',
    items: [{ to: '/dashboard', label: 'Dashboard', icon: FiGrid }],
  },
  {
    title: 'Resident Services',
    items: [
      { to: '/documents', label: 'Documents', icon: FiFileText },
      { to: '/document-types', label: 'Document Types', icon: FiFileText },
      { to: '/document-pricing', label: 'Document Pricing', icon: FiCreditCard },
      { to: '/payments', label: 'Payments', icon: FiCreditCard },
      { to: '/residents', label: 'Residents', icon: FiUsers },
      { to: '/demo-accounts', label: 'DEMO Linked Accounts', icon: FiUserCheck },
      { to: '/appointments', label: 'Appointments', icon: FiCalendar },
      { to: '/appointment-settings', label: 'Appointment Settings', icon: FiClock },
      { to: '/appointment-announcements', label: 'Appointment Announcements', icon: FiBell },
      { to: '/barangay-officials', label: 'Appointment Officials', icon: FiUserCheck },
      { to: '/announcements', label: 'Announcements', icon: FiBell },
      { to: '/complaints', label: 'Complaints', icon: FiClipboard },
    ],
  },
  {
    title: 'Verification & Security',
    items: [
      { to: '/activity-logs', label: 'Activity Logs', icon: FiActivity },
      { to: '/ocr', label: 'OCR Analytics', icon: FiActivity },
      { to: '/identity-verification', label: 'Verification Analytics', icon: FiShield },
      { to: '/verification-queue', label: 'Verification Queue', icon: FiInbox },
    ],
  },
  {
    title: 'Communications',
    items: [
      { to: '/notifications', label: 'Notifications', icon: FiBell },
      { to: '/scheduled-notifications', label: 'Scheduled Notifications', icon: FiClock },
    ],
  },
]
