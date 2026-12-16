/**
 * Legacy resident web module — mobile app is now official resident platform.
 */
import { useCallback, useEffect, useState } from 'react'
import api from '../../api/axios.js'
import { getResidentUser } from './auth.js'
import RequestDocumentScreen from './RequestDocumentScreen.jsx'
import MyDocumentsScreen from './MyDocumentsScreen.jsx'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

export default function RequestDocument() {
  const user = getResidentUser()
  const [rows, setRows] = useState([])
  const [documentTypes, setDocumentTypes] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  const load = useCallback(async () => {
    if (!user?.id) return
    setLoading(true)
    setError('')
    try {
      const [requestsRes, typesRes] = await Promise.all([
        api.get(`/documents/my-requests/${user.id}`),
        api.get('/documents/types'),
      ])
      if (!requestsRes.data?.success) throw new Error(requestsRes.data?.message || 'Could not load requests.')
      if (!typesRes.data?.success) throw new Error(typesRes.data?.message || 'Could not load document types.')
      setRows(Array.isArray(requestsRes.data.data?.requests) ? requestsRes.data.data.requests : [])
      setDocumentTypes(Array.isArray(typesRes.data.data?.document_types) ? typesRes.data.data.document_types : [])
    } catch (err) {
      setError(errMsg(err))
      setRows([])
      setDocumentTypes([])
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
        <h1 className="text-xl font-bold oc-title">Documents</h1>
        <p className="mt-1 text-sm oc-subtitle">Request and track barangay documents.</p>
      </header>

      {error ? (
        <p className="rounded-lg border border-red-300/20 bg-red-500/10 px-3 py-2 text-sm text-red-200">{error}</p>
      ) : null}

      <RequestDocumentScreen user={user} documentTypes={documentTypes} onSubmitted={load} />
      <MyDocumentsScreen rows={rows} loading={loading} />
    </div>
  )
}
