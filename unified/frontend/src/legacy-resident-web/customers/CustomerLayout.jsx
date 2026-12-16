/**
 * OroConnect — resident shell: content outlet + fixed bottom tab bar.
 * Legacy resident web module — mobile app is now official resident platform.
 */
import { createElement } from 'react'
import { NavLink, Outlet } from 'react-router-dom'
import {
  IconCalendar,
  IconFileText,
  IconHome,
  IconSpeakerphone,
  IconUser,
} from '@tabler/icons-react'

const TABS = [
  { to: '/resident/dashboard', label: 'Home', icon: IconHome },
  { to: '/resident/documents', label: 'Documents', icon: IconFileText },
  { to: '/resident/appointments', label: 'Appointments', icon: IconCalendar },
  { to: '/resident/complaints', label: 'Complaints', icon: IconSpeakerphone },
  { to: '/resident/profile', label: 'Profile', icon: IconUser },
]

export default function CustomerLayout() {
  return (
    <div className="resident-layout">
      <main className="resident-content">
        <Outlet />
      </main>

      <nav className="resident-tabbar" aria-label="Resident navigation">
        {TABS.map(({ to, label, icon }) => (
          <NavLink
            key={to}
            to={to}
            end={to === '/resident/dashboard'}
            className={({ isActive }) => (isActive ? 'tab-item active' : 'tab-item')}
          >
            {createElement(icon, { size: 22, stroke: 1.5, 'aria-hidden': true })}
            <span className="tab-label">{label}</span>
          </NavLink>
        ))}
      </nav>
    </div>
  )
}
