/**
 * Resident home — overview of the logged-in resident's service activity.
 */
import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/axios.js'
import Card from '../../components/Card.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'
import { getResidentUser } from './auth.js'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

function pendingCount(list) {
  return list.filter((r) => String(r?.status ?? '').toLowerCase() === 'pending').length
}

export default function CustomerDashboard() {
  const user = getResidentUser()
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [counts, setCounts] = useState({ documents: 0, appointments: 0, complaints: 0, pending: 0 })
  const [verificationStatus, setVerificationStatus] = useState(user?.verification_status ?? 'unverified')

  const load = useCallback(async () => {
    if (!user?.id) return
    setLoading(true)
    setError('')
    try {
      const uid = user.id
      const [resD, resA, resC, resV] = await Promise.all([
        api.get(`/document/user/${uid}`),
        api.get(`/appointment/user/${uid}`),
        api.get(`/complaint/user/${uid}`),
        api.get(`/verification/status/${uid}`),
      ])

      const documents = Array.isArray(resD.data?.data?.requests) ? resD.data.data.requests : []
      const appointments = Array.isArray(resA.data?.data?.appointments) ? resA.data.data.appointments : []
      const complaints = Array.isArray(resC.data?.data?.complaints) ? resC.data.data.complaints : []

      const pending =
        pendingCount(documents) + pendingCount(appointments) + pendingCount(complaints)

      setCounts({
        documents: documents.length,
        appointments: appointments.length,
        complaints: complaints.length,
        pending,
      })

      const v = resV.data?.data?.verification
      if (resV.data?.success && v?.verification_status) {
        setVerificationStatus(v.verification_status)
      }
    } catch (err) {
      setError(errMsg(err))
    } finally {
      setLoading(false)
    }
  }, [user?.id])

  useEffect(() => {
    load()
  }, [load])

  return (
    <div className="space-y-5">
      <header>
        <p className="text-xs font-semibold uppercase tracking-wide text-[#C8922A]">Barangay OroSite</p>
        <h1 className="mt-1 text-2xl font-bold oc-title">Hello, {user?.name?.split(' ')[0] ?? 'Resident'}</h1>
        <p className="mt-1 text-sm oc-subtitle">Your barangay services in one place.</p>
      </header>

      <Card>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <p className="text-sm font-semibold oc-title">Identity verification</p>
            <p className="mt-0.5 text-xs oc-subtitle">Required for document requests and appointments.</p>
          </div>
          <StatusBadge status={verificationStatus} />
        </div>
      </Card>

      {error ? (
        <p className="rounded-lg border border-red-300/20 bg-red-500/10 px-3 py-2 text-sm text-red-200">{error}</p>
      ) : null}

      <div className="grid grid-cols-2 gap-3">
        <Link to="/resident/documents" className="resident-stat-card">
          <span className="resident-stat-value">{loading ? '…' : counts.documents}</span>
          <span className="resident-stat-label">Documents</span>
        </Link>
        <Link to="/resident/appointments" className="resident-stat-card">
          <span className="resident-stat-value">{loading ? '…' : counts.appointments}</span>
          <span className="resident-stat-label">Appointments</span>
        </Link>
        <Link to="/resident/complaints" className="resident-stat-card">
          <span className="resident-stat-value">{loading ? '…' : counts.complaints}</span>
          <span className="resident-stat-label">Complaints</span>
        </Link>
        <div className="resident-stat-card resident-stat-card--accent">
          <span className="resident-stat-value">{loading ? '…' : counts.pending}</span>
          <span className="resident-stat-label">Pending</span>
        </div>
      </div>

      <Card>
        <h2 className="text-sm font-semibold oc-title">Quick actions</h2>
        <ul className="mt-3 space-y-2">
          <li>
            <Link to="/resident/documents" className="resident-quick-link">
              Request a barangay document
            </Link>
          </li>
          <li>
            <Link to="/resident/appointments" className="resident-quick-link">
              Book an appointment
            </Link>
          </li>
          <li>
            <Link to="/resident/complaints" className="resident-quick-link">
              File a complaint
            </Link>
          </li>
        </ul>
      </Card>
    </div>
  )
}
