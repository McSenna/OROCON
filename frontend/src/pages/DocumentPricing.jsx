import { useCallback, useEffect, useState } from 'react'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'
import Button from '../components/Button.jsx'
import Card from '../components/Card.jsx'

const money = (centavos) => {
  if (centavos === null || centavos === undefined) return null
  return `PHP ${(centavos / 100).toFixed(2)}`
}

const feeLabel = (centavos) => {
  if (centavos === null || centavos === undefined) return 'Not set'
  if (centavos === 0) return 'Free'
  return money(centavos)
}

const feeBadge = (centavos) => {
  if (centavos === null || centavos === undefined) return 'bg-slate-100 text-slate-600'
  if (centavos === 0) return 'bg-green-50 text-green-700'
  return 'bg-blue-50 text-blue-700'
}

const feeStatus = (centavos) => {
  if (centavos === null || centavos === undefined) return 'Not set'
  if (centavos === 0) return 'Free'
  return 'Priced'
}

const errorMessage = (error) => error.response?.data?.message || error.message || 'Request failed.'

export default function DocumentPricing() {
  const [types, setTypes] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)
  const [success, setSuccess] = useState('')
  const [docType, setDocType] = useState('')
  const [price, setPrice] = useState('')
  const [policyRef, setPolicyRef] = useState('')

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const { data } = await api.get('/admin/document-types')
      if (!data?.success) throw new Error(data?.message || 'Could not load document types.')
      setTypes(Array.isArray(data.data?.document_types) ? data.data.document_types : [])
    } catch (err) {
      setError(errorMessage(err))
      setTypes([])
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { void load() }, [load])

  function selectType(name) {
    setDocType(name)
    setSuccess('')
    const match = types.find((t) => t.name === name)
    if (match && match.fee_centavos !== null && match.fee_centavos !== undefined) {
      setPrice((match.fee_centavos / 100).toFixed(2))
    } else {
      setPrice('')
    }
    setPolicyRef(match?.fee_policy_ref || '')
  }

  async function save(event) {
    event.preventDefault()
    if (!docType) return
    setSaving(true)
    setError('')
    setSuccess('')
    try {
      const centavos = Math.round(parseFloat(price) * 100)
      if (!Number.isFinite(centavos) || centavos < 0) throw new Error('Enter a valid price (0 or more).')
      if (!policyRef.trim()) throw new Error('Enter a policy reference.')
      await api.post('/admin/document-type/fee', {
        document_type: docType,
        amount_centavos: centavos,
        policy_ref: policyRef.trim(),
      })
      setSuccess('Document price saved. Existing requests keep their saved prices.')
      await load()
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="space-y-6">
      <Alert>{error}</Alert>
      {success ? <Alert tone="success">{success}</Alert> : null}

      <Card title="Current Prices" subtitle="Official fees for each document service.">
        {loading ? (
          <p className="text-sm text-slate-500">Loading prices…</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b text-xs font-semibold uppercase tracking-wide text-slate-500">
                  <th className="pb-2 pr-4">Document</th>
                  <th className="pb-2 pr-4">Current Price</th>
                  <th className="pb-2">Status</th>
                </tr>
              </thead>
              <tbody>
                {types.map((t) => (
                  <tr key={t.id} className="border-b border-slate-100 last:border-0">
                    <td className="py-2.5 pr-4 font-medium">{t.name}</td>
                    <td className="py-2.5 pr-4">{feeLabel(t.fee_centavos)}</td>
                    <td className="py-2.5">
                      <span className={`inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold ${feeBadge(t.fee_centavos)}`}>
                        {feeStatus(t.fee_centavos)}
                      </span>
                    </td>
                  </tr>
                ))}
                {types.length === 0 ? (
                  <tr><td colSpan={3} className="py-4 text-center text-slate-400">No document types found.</td></tr>
                ) : null}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      <Card title="Set Document Price" subtitle="Publish a new fee for a document service. Existing requests keep their saved prices.">
        <form className="grid gap-4 sm:grid-cols-3 sm:items-end" onSubmit={(e) => void save(e)}>
          <label className="block">
            <span className="mb-1 block text-sm font-medium text-slate-700">Document type</span>
            <select
              aria-label="Document type"
              required
              value={docType}
              disabled={saving}
              onChange={(e) => selectType(e.target.value)}
              className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
            >
              <option value="">Choose document</option>
              {types.map((t) => (
                <option key={t.id} value={t.name}>{t.name}</option>
              ))}
            </select>
          </label>
          <label className="block">
            <span className="mb-1 block text-sm font-medium text-slate-700">Price (PHP)</span>
            <input
              aria-label="Price (PHP)"
              type="number"
              min="0"
              step="0.01"
              required
              value={price}
              disabled={saving}
              onChange={(e) => setPrice(e.target.value)}
              className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
            />
          </label>
          <label className="block">
            <span className="mb-1 block text-sm font-medium text-slate-700">Policy reference</span>
            <input
              aria-label="Policy reference"
              type="text"
              required
              value={policyRef}
              disabled={saving}
              onChange={(e) => setPolicyRef(e.target.value)}
              className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              placeholder="e.g. ORD-2024-01"
            />
          </label>
          <div className="sm:col-span-3">
            <Button variant="primary" type="submit" disabled={saving || !docType}>
              {saving ? 'Saving…' : 'Save price'}
            </Button>
          </div>
        </form>
      </Card>
    </div>
  )
}
