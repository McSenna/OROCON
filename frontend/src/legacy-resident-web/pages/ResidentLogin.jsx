/**
 * Resident login — POST /login, redirect to /resident/dashboard.
 * Legacy resident web module — mobile app is now official resident platform.
 */
import { useState } from 'react'
import { Link, useNavigate, useLocation } from 'react-router-dom'
import api, { AUTH_STORAGE_KEY } from '../../api/axios.js'

export default function ResidentLogin() {
  const navigate = useNavigate()
  const location = useLocation()
  const from = location.state?.from || '/resident/dashboard'

  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')

  const handleSubmit = async (e) => {
    e.preventDefault()
    setLoading(true)
    setError('')
    try {
      const { data } = await api.post('/login', {
        email: email.trim(),
        password,
      })

      if (!data?.success || !data?.data?.user) {
        setError(data?.message || 'Login failed.')
        return
      }

      const user = data.data.user
      if (user.role !== 'resident') {
        setError('This account is not a resident account. Use the admin login for staff.')
        return
      }

      localStorage.setItem(AUTH_STORAGE_KEY, JSON.stringify(user))
      navigate(from.startsWith('/resident') ? from : '/resident/dashboard', { replace: true })
    } catch (err) {
      const msg = err.response?.data?.message || err.message || 'Network error.'
      setError(msg)
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-[#0A1628] p-4">
      <div className="w-full max-w-[400px] oc-card px-6 py-7 sm:px-8 sm:py-8">
        <div className="mb-6 text-center">
          <div className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-xl bg-[#C8922A] text-lg font-bold text-[#0A1628] shadow-soft">
            O
          </div>
          <h1 className="text-2xl font-bold oc-title">OroConnect</h1>
          <p className="mt-1 text-sm oc-subtitle">Barangay OroSite — Resident Services</p>
        </div>

        <form onSubmit={handleSubmit} className="space-y-4">
          <div>
            <label className="mb-1 block text-sm font-medium oc-text-main">Email</label>
            <input
              type="email"
              required
              autoComplete="username"
              className="oc-input"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              disabled={loading}
            />
          </div>
          <div>
            <label className="mb-1 block text-sm font-medium oc-text-main">Password</label>
            <input
              type="password"
              required
              autoComplete="current-password"
              className="oc-input"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              disabled={loading}
            />
          </div>
          {error ? (
            <p className="rounded-lg border border-red-300/20 bg-red-500/10 px-3 py-2 text-sm text-red-200">{error}</p>
          ) : null}
          <button type="submit" disabled={loading} className="oc-btn-primary w-full py-3">
            {loading ? 'Signing in…' : 'Sign in'}
          </button>
        </form>

        <p className="mt-4 text-center text-xs oc-subtitle">
          Staff?{' '}
          <Link to="/login" className="font-semibold text-[#C8922A] hover:underline">
            Admin login
          </Link>
        </p>
      </div>
    </div>
  )
}
