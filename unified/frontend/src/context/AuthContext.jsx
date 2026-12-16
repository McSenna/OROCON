import { useEffect, useMemo, useState } from 'react'
import api from '../api/axios.js'
import { AuthContext } from './authContextValue.js'

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    let cancelled = false

    api
      .get('/me', { skipAuthRedirect: true })
      .then(({ data }) => {
        if (!cancelled && data?.success && data?.data?.user?.role === 'admin') {
          setUser(data.data.user)
        }
      })
      .catch(() => {
        if (!cancelled) setUser(null)
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [])

  const value = useMemo(
    () => ({
      user,
      loading,
      setAuthenticatedUser: setUser,
      clearAuthenticatedUser: () => setUser(null),
    }),
    [loading, user]
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

