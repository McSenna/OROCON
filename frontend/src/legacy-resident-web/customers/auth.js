import { AUTH_STORAGE_KEY } from '../../api/axios.js'

export function getResidentUser() {
  const raw = localStorage.getItem(AUTH_STORAGE_KEY)
  if (!raw) return null
  try {
    const user = JSON.parse(raw)
    if (user?.role === 'resident' && user?.id != null) return user
  } catch {
    /* ignore */
  }
  return null
}
