import { useCallback, useEffect, useRef, useState } from 'react'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import Button from '../components/Button.jsx'
import Card from '../components/Card.jsx'

const money = (centavos) => {
  if (centavos === null || centavos === undefined) return null
  return `PHP ${(centavos / 100).toFixed(2)}`
}

const feeLabel = (centavos) => {
  if (centavos === null || centavos === undefined) return 'No fee'
  if (centavos === 0) return 'Free'
  return money(centavos)
}

const paymentStatus = (item) => {
  if (item.receipt_number) return { label: item.receipt_number, badge: 'bg-green-50 text-green-700' }
  if (item.amount_centavos === null || item.amount_centavos === undefined) return { label: 'No fee', badge: 'bg-slate-100 text-slate-600' }
  if (item.amount_centavos === 0) return { label: 'Free', badge: 'bg-green-50 text-green-700' }
  return { label: 'Unpaid', badge: 'bg-amber-50 text-amber-700' }
}

const canRecordPayment = (item) =>
  item.amount_centavos > 0 &&
  !item.receipt_number &&
  item.status !== 'pending' &&
  item.status !== 'rejected'

async function sha256Hex(text) {
  const data = new TextEncoder().encode(text)
  const buf = await crypto.subtle.digest('SHA-256', data)
  return Array.from(new Uint8Array(buf)).map((b) => b.toString(16).padStart(2, '0')).join('')
}

const errorMessage = (error) => error.response?.data?.message || error.message || 'Request failed.'

export default function Payments() {
  const [items, setItems] = useState([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('')
  const debounceRef = useRef(null)
  const [activeRow, setActiveRow] = useState(null)
  const [paymentRef, setPaymentRef] = useState('')
  const [submitting, setSubmitting] = useState(false)

  const perPage = 20

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const params = new URLSearchParams()
      params.set('page', String(page))
      params.set('page_size', String(perPage))
      if (search.trim()) params.set('search', search.trim())
      if (statusFilter) params.set('status', statusFilter)
      const { data } = await api.get(`/documents?${params}`)
      if (!data?.success) throw new Error(data?.message || 'Could not load requests.')
      const d = data.data || {}
      setItems(Array.isArray(d.items) ? d.items : [])
      setTotal(d.total ?? 0)
    } catch (err) {
      setError(errorMessage(err))
      setItems([])
    } finally {
      setLoading(false)
    }
  }, [page, search, statusFilter])

  useEffect(() => { void load() }, [load])

  async function recordPayment(item) {
    if (!paymentRef.trim()) return
    setSubmitting(true)
    setError('')
    setSuccess('')
    try {
      const hash = await sha256Hex(paymentRef.trim())
      await api.post('/admin/document-request/receipt', {
        request_id: item.id,
        payment_ref: paymentRef.trim(),
        evidence_sha256: hash,
      })
      setSuccess(`Receipt issued for request #${item.id}.`)
      setActiveRow(null)
      setPaymentRef('')
      await load()
    } catch (err) {
      if (err.response?.status === 409) {
        setError(err.response?.data?.message || 'A receipt has already been issued for this request.')
      } else {
        setError(errorMessage(err))
      }
    } finally {
      setSubmitting(false)
    }
  }

  const totalPages = Math.max(1, Math.ceil(total / perPage))

  return (
    <div className="space-y-6">
      <Alert>{error}</Alert>
      {success ? <Alert tone="success">{success}</Alert> : null}

      <Card title="Document Requests" subtitle="Payment status and receipt recording for document requests.">
        <div className="mb-4 flex flex-wrap gap-3">
          <input
            type="text"
            placeholder="Search by name or email…"
            value={searchInput}
            onChange={(e) => {
              setSearchInput(e.target.value)
              clearTimeout(debounceRef.current)
              debounceRef.current = setTimeout(() => { setSearch(e.target.value); setPage(1) }, 300)
            }}
            className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
          />
          <select
            value={statusFilter}
            onChange={(e) => { setStatusFilter(e.target.value); setPage(1) }}
            className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
          >
            <option value="">All statuses</option>
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
            <option value="in_progress">In Progress</option>
            <option value="ready_for_pickup">Ready for Pickup</option>
            <option value="released">Released</option>
          </select>
        </div>

        {loading ? (
          <p className="text-sm text-slate-500">Loading requests…</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b text-xs font-semibold uppercase tracking-wide text-slate-500">
                  <th className="pb-2 pr-4">ID</th>
                  <th className="pb-2 pr-4">Resident</th>
                  <th className="pb-2 pr-4">Document</th>
                  <th className="pb-2 pr-4">Status</th>
                  <th className="pb-2 pr-4">Fee</th>
                  <th className="pb-2 pr-4">Payment</th>
                  <th className="pb-2">Actions</th>
                </tr>
              </thead>
              <tbody>
                {items.map((item) => {
                  const ps = paymentStatus(item)
                  return (
                    <tr key={item.id} className="border-b border-slate-100 last:border-0">
                      <td className="py-2.5 pr-4 font-mono text-xs">{item.id}</td>
                      <td className="py-2.5 pr-4 font-medium">{item.user_name || '—'}</td>
                      <td className="py-2.5 pr-4">{item.document_type}</td>
                      <td className="py-2.5 pr-4 capitalize">{item.status}</td>
                      <td className="py-2.5 pr-4">{feeLabel(item.amount_centavos)}</td>
                      <td className="py-2.5 pr-4">
                        <span className={`inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold ${ps.badge}`}>
                          {ps.label}
                        </span>
                      </td>
                      <td className="py-2.5">
                        {canRecordPayment(item) ? (
                          activeRow === item.id ? (
                            <div className="flex items-center gap-2">
                              <label className="sr-only" htmlFor={`pay-ref-${item.id}`}>Payment reference</label>
                              <input
                                id={`pay-ref-${item.id}`}
                                aria-label="Payment reference"
                                type="text"
                                placeholder="OR number"
                                value={paymentRef}
                                onChange={(e) => setPaymentRef(e.target.value)}
                                disabled={submitting}
                                className="w-36 rounded border border-slate-300 px-2 py-1 text-sm"
                              />
                              <Button
                                variant="primary"
                                disabled={submitting || !paymentRef.trim()}
                                onClick={() => void recordPayment(item)}
                              >
                                {submitting ? 'Saving…' : 'Confirm'}
                              </Button>
                              <Button
                                variant="ghost"
                                disabled={submitting}
                                onClick={() => { setActiveRow(null); setPaymentRef('') }}
                              >
                                Cancel
                              </Button>
                            </div>
                          ) : (
                            <Button variant="secondary" onClick={() => { setActiveRow(item.id); setPaymentRef('') }}>
                              Record Payment
                            </Button>
                          )
                        ) : null}
                      </td>
                    </tr>
                  )
                })}
                {items.length === 0 ? (
                  <tr><td colSpan={7} className="py-4 text-center text-slate-400">No requests found.</td></tr>
                ) : null}
              </tbody>
            </table>
          </div>
        )}

        {totalPages > 1 ? (
          <div className="mt-4 flex items-center justify-between text-sm">
            <Button variant="ghost" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>Previous</Button>
            <span className="text-slate-500">Page {page} of {totalPages}</span>
            <Button variant="ghost" disabled={page >= totalPages} onClick={() => setPage((p) => p + 1)}>Next</Button>
          </div>
        ) : null}
      </Card>
    </div>
  )
}
