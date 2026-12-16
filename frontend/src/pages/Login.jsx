/**
 * Admin login — POST /login, establish the server session, redirect to /dashboard.
 * Frontend-only two-column redesign. Logic, endpoints, validation, redirects unchanged.
 */
import { createElement, useEffect, useState } from 'react'
import { useNavigate, useLocation } from 'react-router-dom'
import {
  FiArrowRight,
  FiBarChart2,
  FiEye,
  FiEyeOff,
  FiFileText,
  FiLock,
  FiMail,
  FiMapPin,
  FiShield,
  FiUsers,
} from 'react-icons/fi'
import api from '../api/axios.js'
import { useAuth } from '../context/useAuth.jsx'
import { Alert } from '../components/Alert.jsx'
import { Link } from 'react-router-dom'

const VALUES = [
  { icon: FiUsers, label: 'Efficient Management' },
  { icon: FiFileText, label: 'Transparent Services' },
  { icon: FiBarChart2, label: 'Data-Driven Decisions' },
]

const ASSURANCES = [
  { icon: FiShield, label: 'Two-Factor Authentication' },
  { icon: FiLock, label: 'Secure Connection' },
  { icon: FiFileText, label: 'Monitored Access Logs' },
]

export default function Login() {
  const navigate = useNavigate()
  const location = useLocation()
  const { setAuthenticatedUser } = useAuth()
  const from = location.state?.from || '/dashboard'

  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [pendingOtp, setPendingOtp] = useState(false)
  const [otp, setOtp] = useState('')
  const [otpUserId, setOtpUserId] = useState(null)
  const [resendIn, setResendIn] = useState(0)

  useEffect(() => {
    if (resendIn <= 0) return undefined
    const timer = window.setInterval(() => setResendIn((value) => Math.max(0, value - 1)), 1000)
    return () => window.clearInterval(timer)
  }, [resendIn])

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
        if (data?.success && data?.data?.otp_required) {
          setOtpUserId(data.data.user_id)
          setPendingOtp(true)
          setResendIn(60)
          return
        }
        setError(data?.message || 'Login failed.')
        return
      }

      const user = data.data.user
      if (user.role !== 'admin') {
        setError('This account is not authorized for the admin panel.')
        return
      }

      setAuthenticatedUser(user)
      navigate(from === '/login' ? '/dashboard' : from, { replace: true })
    } catch (err) {
      const msg = err.response?.data?.message || err.message || 'Network error.'
      setError(msg)
    } finally {
      setLoading(false)
    }
  }

  const handleVerifyOtp = async (e) => {
    e.preventDefault()
    setLoading(true)
    setError('')
    try {
      const { data } = await api.post('/admin/auth/verify-otp', { user_id: otpUserId, otp })
      if (!data?.success || !data?.data?.user) {
        setError(data?.message || 'Verification failed.')
        return
      }
      setAuthenticatedUser(data.data.user)
      navigate(from === '/login' ? '/dashboard' : from, { replace: true })
    } catch (err) {
      setError(err.response?.data?.message || err.message || 'Verification failed.')
    } finally {
      setLoading(false)
    }
  }

  const handleResendOtp = async () => {
    if (resendIn > 0 || loading) return
    setLoading(true)
    setError('')
    try {
      const { data } = await api.post('/admin/auth/resend-otp', { user_id: otpUserId })
      if (!data?.success) {
        setError(data?.message || 'Could not resend the code.')
        return
      }
      setResendIn(Number(data?.data?.retry_after ?? 60))
    } catch (err) {
      setError(err.response?.data?.message || err.message || 'Could not resend the code.')
    } finally {
      setLoading(false)
    }
  }

  return (
    <div
      className="relative min-h-screen bg-navy-950"
      style={{
        backgroundImage: 'url(/login-bg-mayon.png)',
        backgroundSize: 'cover',
        backgroundPosition: 'center 35%',
        backgroundRepeat: 'no-repeat',
      }}
    >
      {/* Navy overlay for readability; keeps Mayon + city lights recognizable */}
      <div
        aria-hidden
        className="pointer-events-none absolute inset-0 bg-gradient-to-r from-navy-950/90 via-navy-900/70 to-navy-900/45"
      />
      <div aria-hidden className="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gold-500" />

      <div className="relative mx-auto flex min-h-screen w-full max-w-6xl items-center px-4 py-10 sm:px-6 lg:px-8">
        <div className="grid w-full items-center gap-10 lg:grid-cols-[1.05fr_480px]">
          {/* Left branding — desktop/tablet */}
          <section className="hidden text-white lg:block" aria-label="OroConnect administration branding">
            <img
              src="/oro-site-logo-transparent.png"
              alt="Barangay 34 Oro Site official logo"
              className="h-auto w-[152px] max-w-full object-contain"
              width={152}
              height={127}
            />
            <p className="mt-5 text-5xl font-bold tracking-tight">
              <span className="text-gold-400">Oro</span>
              <span className="text-white">Connect</span>
            </p>
            <p className="mt-2 text-sm font-semibold uppercase tracking-[0.42em] text-slate-200">Admin Portal</p>
            <p className="mt-5 max-w-md text-base text-slate-200">Manage. Serve. Build a Stronger Community.</p>
            <div aria-hidden className="mt-4 h-1 w-16 rounded-full bg-gold-500" />

            <ul className="mt-8 flex max-w-md items-start gap-8">
              {VALUES.map(({ icon, label }) => (
                <li key={label} className="flex w-28 flex-col items-start gap-2">
                  {createElement(icon, { className: 'h-7 w-7 text-white/90', strokeWidth: 1.5, 'aria-hidden': true })}
                  <span className="text-[13px] font-medium leading-snug text-slate-100">{label}</span>
                </li>
              ))}
            </ul>

            <p className="mt-10 flex items-center gap-2 text-sm text-slate-200">
              <FiMapPin className="h-5 w-5 text-gold-400" aria-hidden />
              <span>
                <span className="font-semibold text-white">Barangay 34 Oro Site</span>
                <br />
                <span className="text-slate-300">Legazpi City, Albay</span>
              </span>
            </p>
          </section>

          {/* Compact brand — mobile/tablet */}
          <div className="flex items-center gap-3 lg:hidden">
            <img
              src="/oro-site-logo-transparent.png"
              alt="Barangay 34 Oro Site official logo"
              className="h-12 w-auto object-contain"
              width={48}
              height={48}
            />
            <div>
              <p className="text-xl font-bold text-white">
                <span className="text-gold-400">Oro</span>Connect
              </p>
              <p className="text-[11px] font-semibold uppercase tracking-[0.28em] text-slate-300">Admin Portal</p>
            </div>
          </div>

          {/* Right login card */}
          <section
            aria-label={pendingOtp ? 'Admin verification' : 'Admin sign in'}
            className="relative w-full overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
          >
            <div aria-hidden className="absolute inset-x-0 top-0 flex justify-start">
              <div className="h-1.5 w-24 rounded-br-lg bg-gold-500" />
            </div>

            <div className="px-6 pb-5 pt-8 sm:px-9">
              <div className="flex flex-col items-center text-center">
                <span className="flex h-12 w-12 items-center justify-center rounded-xl bg-gold-500 text-navy-900 shadow-soft">
                  <FiLock className="h-5 w-5" aria-hidden />
                </span>
                <h1 className="mt-4 text-[28px] font-bold tracking-tight text-navy-800">OroConnect Admin</h1>
                <p className="mt-1 text-sm text-slate-500">Barangay OroSite Management Panel</p>
                <p className="mt-4 w-full rounded-lg bg-slate-100 px-4 py-3 text-[13px] italic leading-relaxed text-navy-800">
                  “Secure access for a better and more responsive barangay.”
                </p>
              </div>

              {pendingOtp ? (
                <form onSubmit={handleVerifyOtp} className="mt-6 space-y-4">
                  <div>
                    <h2 className="text-base font-bold text-navy-800">Verification required</h2>
                    <p className="mt-1 text-sm leading-relaxed text-slate-500">
                      Enter the 6-digit verification code to continue to the OroConnect Admin Portal. We sent it to
                      the email address for this administrator account.
                    </p>
                  </div>
                  <div>
                    <label htmlFor="otp-code" className="mb-1 block text-sm font-semibold text-navy-800">
                      Verification code
                    </label>
                    <input
                      id="otp-code"
                      type="text"
                      inputMode="numeric"
                      pattern="[0-9]{6}"
                      maxLength={6}
                      required
                      autoComplete="one-time-code"
                      placeholder="0 0 0 0 0 0"
                      className="oc-input h-12 text-center text-lg font-bold tracking-[0.4em] text-navy-800"
                      value={otp}
                      onChange={(e) => setOtp(e.target.value.replace(/\D/g, '').slice(0, 6))}
                      disabled={loading}
                    />
                    <p className="mt-1 text-xs text-slate-500">Code expires shortly. Check spam if you don&apos;t see it.</p>
                  </div>
                  {error ? <Alert tone="error">{error}</Alert> : null}
                  <button
                    type="submit"
                    disabled={loading || otp.length !== 6}
                    className="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-gold-500 bg-gold-500 px-4 py-3 text-sm font-bold text-navy-900 transition duration-150 hover:bg-gold-400 disabled:cursor-not-allowed disabled:opacity-60"
                  >
                    {loading ? (
                      <>
                        <span
                          className="h-4 w-4 animate-spin rounded-full border-2 border-navy-900/30 border-t-navy-900"
                          aria-hidden
                        />
                        Verifying…
                      </>
                    ) : (
                      <>
                        Verify and continue
                        <FiArrowRight className="h-4 w-4" aria-hidden />
                      </>
                    )}
                  </button>
                  <button
                    type="button"
                    disabled={loading || resendIn > 0}
                    onClick={() => void handleResendOtp()}
                    className="w-full rounded-lg py-2 text-sm font-semibold text-slate-500 transition hover:text-navy-800 disabled:opacity-50"
                  >
                    {resendIn > 0 ? `Resend code in ${resendIn}s` : 'Resend verification code'}
                  </button>
                </form>
              ) : (
                <form onSubmit={handleSubmit} className="mt-6 space-y-4">
                  <div>
                    <label htmlFor="login-email" className="mb-1 block text-sm font-semibold text-navy-800">
                      Email
                    </label>
                    <div className="relative">
                      <FiMail
                        className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                        aria-hidden
                      />
                      <input
                        id="login-email"
                        type="email"
                        required
                        autoComplete="username"
                        className="oc-input h-11 pl-9"
                        value={email}
                        onChange={(e) => setEmail(e.target.value)}
                        disabled={loading}
                        placeholder="oroconnect.services@gmail.com"
                      />
                    </div>
                  </div>
                  <div>
                    <label htmlFor="login-password" className="mb-1 block text-sm font-semibold text-navy-800">
                      Password
                    </label>
                    <div className="relative">
                      <FiLock
                        className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                        aria-hidden
                      />
                      <input
                        id="login-password"
                        type={showPassword ? 'text' : 'password'}
                        required
                        autoComplete="current-password"
                        className="oc-input h-11 pl-9 pr-11"
                        value={password}
                        onChange={(e) => setPassword(e.target.value)}
                        disabled={loading}
                        placeholder="Enter your password"
                      />
                      <button
                        type="button"
                        onClick={() => setShowPassword((v) => !v)}
                        disabled={loading}
                        aria-label={showPassword ? 'Hide password' : 'Show password'}
                        aria-pressed={showPassword}
                        className="absolute right-2 top-1/2 -translate-y-1/2 rounded-md p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-navy-800 disabled:opacity-50"
                      >
                        {showPassword ? <FiEyeOff className="h-4 w-4" /> : <FiEye className="h-4 w-4" />}
                      </button>
                    </div>
                  </div>
                  {error ? <Alert tone="error">{error}</Alert> : null}
                  <button
                    type="submit"
                    disabled={loading}
                    className="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-gold-500 bg-gold-500 px-4 py-3 text-sm font-bold text-navy-900 transition duration-150 hover:bg-gold-400 disabled:cursor-not-allowed disabled:opacity-60"
                  >
                    {loading ? (
                      <>
                        <span
                          className="h-4 w-4 animate-spin rounded-full border-2 border-navy-900/30 border-t-navy-900"
                          aria-hidden
                        />
                        Signing in… Please wait
                      </>
                    ) : (
                      <>
                        Sign In
                        <FiArrowRight className="h-4 w-4" aria-hidden />
                      </>
                    )}
                  </button>
                </form>
              )}

              {!pendingOtp ? <div className="mt-3 text-center"><Link to="/forgot-password" className="text-sm font-semibold text-brand-700 hover:underline">Forgot password?</Link></div> : null}

              {/* True security claims only: OTP 2FA + session protection + audited logins */}
              <div className="mt-6">
                <div className="flex items-center gap-3">
                  <span aria-hidden className="h-px flex-1 bg-slate-200" />
                  <span className="text-xs font-medium text-slate-500">Secure and Protected</span>
                  <span aria-hidden className="h-px flex-1 bg-slate-200" />
                </div>
                <ul className="mt-4 grid grid-cols-3 gap-2 text-center">
                  {ASSURANCES.map(({ icon, label }) => (
                    <li key={label} className="flex flex-col items-center gap-1.5 px-1">
                      {createElement(icon, { className: 'h-5 w-5 text-brand-600', strokeWidth: 1.75, 'aria-hidden': true })}
                      <span className="text-[11px] font-medium leading-tight text-slate-600">{label}</span>
                    </li>
                  ))}
                </ul>
              </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50 px-6 py-3 sm:px-9">
              <p className="text-[11px] leading-relaxed text-slate-500">
                © 2026 OroConnect. All rights reserved.
                <br />
                Barangay 34 Oro Site, Legazpi City
              </p>
              <p className="text-right text-[11px] italic leading-relaxed text-slate-500">
                “Tuloy sa Mas Maunlad na Bukas.”
              </p>
            </div>
          </section>
        </div>
      </div>
    </div>
  )
}
