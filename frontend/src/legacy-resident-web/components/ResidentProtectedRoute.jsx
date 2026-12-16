/**
 * Requires resident user in localStorage (set by ResidentLogin).
 * Legacy resident web module — mobile app is now official resident platform.
 */
import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { AUTH_STORAGE_KEY } from '../../api/axios.js'

export default function ResidentProtectedRoute() {
  const location = useLocation()
  const raw = localStorage.getItem(AUTH_STORAGE_KEY)

  let user = null
  try {
    user = raw ? JSON.parse(raw) : null
  } catch {
    user = null
  }

  if (!user || user.role !== 'resident') {
    return <Navigate to="/resident/login" replace state={{ from: location.pathname }} />
  }

  return <Outlet />
}
