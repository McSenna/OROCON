/**
 * Top navbar — white bar on light workspace.
 * Search input is presentational-only (no backend search exists).
 * Bell opens administrative alerts. Delivery monitoring stays in the sidebar.
 */
import { useNavigate } from 'react-router-dom'
import { FiMenu, FiSearch } from 'react-icons/fi'
import api from '../api/axios.js'
import { useAuth } from '../context/useAuth.jsx'
import Button from './Button.jsx'
import AdminAlertBell from './AdminAlertBell.jsx'

export default function Navbar({ onMenu }) {
  const navigate = useNavigate()
  const { user, clearAuthenticatedUser } = useAuth()

  const logout = async () => {
    try {
      await api.post('/logout')
    } finally {
      clearAuthenticatedUser()
      navigate('/login', { replace: true })
    }
  }

  const roleLabel = user?.role === 'admin' ? 'System Administrator' : user?.role || 'Administrator'

  return (
    <header className="fixed left-0 right-0 top-0 z-20 border-b border-slate-200 bg-white/95 backdrop-blur lg:left-60">
      <div className="flex h-14 items-center justify-between gap-3 px-4 sm:px-6">
        <div className="flex min-w-0 flex-1 items-center gap-3">
          <button
            type="button"
            onClick={onMenu}
            aria-label="Open navigation"
            className="rounded-lg border border-slate-200 p-2 text-navy-800 hover:bg-slate-50 lg:hidden"
          >
            <FiMenu className="h-5 w-5" />
          </button>
          <div className="relative hidden w-full max-w-md md:block" title="Search is not yet connected to the backend">
            <FiSearch className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden />
            <input
              type="search"
              disabled
              placeholder="Search residents, requests, appointments..."
              aria-label="Search (not yet available)"
              className="w-full rounded-lg border border-transparent bg-slate-100 py-2 pl-9 pr-3 text-sm text-slate-500 placeholder:text-slate-400"
            />
          </div>
        </div>

        <div className="flex items-center gap-2 sm:gap-3">
          {user?.role === 'admin' && <AdminAlertBell key={user.id} />}

          <span aria-hidden className="hidden h-8 w-px bg-slate-200 sm:block" />

          <div className="hidden text-right sm:block">
            <p className="max-w-36 truncate text-sm font-semibold text-navy-800">{user?.name || 'Admin'}</p>
            <p className="max-w-36 truncate text-xs text-slate-500">{roleLabel}</p>
          </div>
          <div
            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-navy-800 text-sm font-bold text-white"
            aria-hidden
          >
            {(user?.name || 'A').charAt(0).toUpperCase()}
          </div>
          <Button size="sm" onClick={logout}>
            Logout
          </Button>
        </div>
      </div>
    </header>
  )
}
