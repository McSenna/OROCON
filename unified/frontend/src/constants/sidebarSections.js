import { FiActivity, FiBell, FiCalendar, FiClipboard, FiClock, FiCreditCard, FiFileText, FiGrid, FiInbox, FiShield, FiUsers, FiUserCheck } from 'react-icons/fi'
import { privateSyntheticToolsEnabled } from './releaseUi.js'

export const SIDEBAR_SECTIONS = [
  {
    title: 'Overview',
    items: [{ to: '/dashboard', label: 'Dashboard', icon: FiGrid }],
  },
  {
    title: 'Resident Services',
    items: [
      { to: '/documents', label: 'Documents', icon: FiFileText },
      { to: '/fees-payments', label: 'Fees & Payment Records', icon: FiCreditCard },
      { to: '/document-finance', label: 'Cashier & pricing', icon: FiFileText },
      { to: '/service-analytics', label: 'Service analytics', icon: FiGrid },
      { to: '/document-types', label: 'Document Types', icon: FiFileText },
      { to: '/residents', label: 'Residents', icon: FiUsers },
      ...(privateSyntheticToolsEnabled ? [{ to: '/demo-accounts', label: 'DEMO Linked Accounts', icon: FiUserCheck }] : []),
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
      { to: '/registration-intake', label: 'Registration intake', icon: FiUserCheck },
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
