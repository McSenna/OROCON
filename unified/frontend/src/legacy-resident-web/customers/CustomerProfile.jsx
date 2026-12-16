/**
 * Resident profile — GET /resident/profile/{user_id}
 */
import { useCallback, useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import api, { AUTH_STORAGE_KEY } from '../../api/axios.js'
import Card from '../../components/Card.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import { getResidentUser } from './auth.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function prettyDate(value) {
  if (!value) return '—'
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return '—'
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(d)
}

export default function CustomerProfile() {
  const navigate = useNavigate()
  const sessionUser = getResidentUser()
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [profile, setProfile] = useState(null)

  const load = useCallback(async () => {
    if (!sessionUser?.id) return
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get(`/resident/profile/${sessionUser.id}`)
      if (!data?.success) {
        setError(data?.message || 'Could not load profile.')
        return
      }
      setProfile(data.data)
    } catch (err) {
      setError(errMsg(err))
    } finally {
      setLoading(false)
    }
  }, [sessionUser?.id])

  useEffect(() => {
    load()
  }, [load])

  const handleSignOut = () => {
    localStorage.removeItem(AUTH_STORAGE_KEY)
    navigate('/resident/login', { replace: true })
  }

  const user = profile?.user ?? sessionUser
  const resident = profile?.resident
  const timeline = Array.isArray(profile?.timeline) ? profile.timeline : []

  return (
    <div className="space-y-5">
      <header>
        <h1 className="text-xl font-bold oc-title">Profile</h1>
        <p className="mt-1 text-sm oc-subtitle">Your account and verification status.</p>
      </header>

      {error ? (
        <p className="rounded-lg border border-red-300/20 bg-red-500/10 px-3 py-2 text-sm text-red-200">{error}</p>
      ) : null}

      <Card>
        {loading ? (
          <p className="text-sm oc-subtitle">Loading profile…</p>
        ) : (
          <div className="space-y-3">
            <div className="flex items-center gap-3">
              <div className="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-[#185FA5] text-xl font-bold text-white">
                {(user?.name ?? 'R').charAt(0).toUpperCase()}
              </div>
              <div className="min-w-0">
                <p className="text-lg font-semibold oc-title">{user?.name ?? '—'}</p>
                <p className="truncate text-sm oc-subtitle">{user?.email ?? '—'}</p>
              </div>
            </div>
            <dl className="grid gap-2 text-sm">
              <div className="flex justify-between gap-4 border-t border-[rgba(200,146,42,0.15)] pt-3">
                <dt className="oc-subtitle">Phone</dt>
                <dd className="oc-title">{user?.phone_number ?? '—'}</dd>
              </div>
              <div className="flex justify-between gap-4">
                <dt className="oc-subtitle">Verification</dt>
                <dd>
                  <StatusBadge status={user?.verification_status ?? 'unverified'} />
                </dd>
              </div>
              {resident?.address ? (
                <div className="flex justify-between gap-4">
                  <dt className="oc-subtitle">Address</dt>
                  <dd className="max-w-[60%] text-right oc-title">{resident.address}</dd>
                </div>
              ) : null}
              <div className="flex justify-between gap-4">
                <dt className="oc-subtitle">Member since</dt>
                <dd className="oc-title">{prettyDate(user?.created_at)}</dd>
              </div>
            </dl>
          </div>
        )}
      </Card>

      {timeline.length > 0 ? (
        <Card>
          <h2 className="text-sm font-semibold oc-title">Verification timeline</h2>
          <ul className="mt-3 space-y-3">
            {timeline.map((item, i) => (
              <li
                key={`${item?.type ?? 'event'}-${item?.created_at ?? i}`}
                className="border-l-2 border-[#185FA5] pl-3"
              >
                <p className="text-sm font-medium oc-title">{item?.title ?? item?.type ?? 'Event'}</p>
                {item?.description ? (
                  <p className="mt-0.5 text-xs oc-subtitle">{item.description}</p>
                ) : null}
                <p className="mt-1 text-xs text-[#7b8794]">{prettyDate(item?.created_at)}</p>
              </li>
            ))}
          </ul>
        </Card>
      ) : null}

      <button type="button" onClick={handleSignOut} className="w-full rounded-xl border border-red-300/30 bg-red-500/10 py-3 text-sm font-semibold text-red-300 transition hover:bg-red-500/20">
        Sign out
      </button>
    </div>
  )
}
