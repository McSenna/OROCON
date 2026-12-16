import { useState } from 'react'
import api from '../../api/axios.js'
import Card from '../../components/Card.jsx'

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

export default function RequestDocumentScreen({ user, documentTypes, onSubmitted }) {
  const [documentType, setDocumentType] = useState(documentTypes[0]?.name ?? '')
  const [purposeCode, setPurposeCode] = useState('')
  const [customPurpose, setCustomPurpose] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [success, setSuccess] = useState('')
  const [error, setError] = useState('')
  const selectedType = documentTypes.find((type) => type.name === documentType)
  const selectedPurpose = selectedType?.purpose_options?.find((option) => option.value === purposeCode)
  const purposeComplete = Boolean(selectedPurpose && (selectedPurpose.custom !== true || (customPurpose.trim().length > 0 && customPurpose.trim().length <= 2000)))

  const submit = async (e) => {
    e.preventDefault()
    if (!documentType) {
      setError('Please select a document type.')
      return
    }
    if (!purposeComplete) {
      setError('Select a valid purpose for this document.')
      return
    }
    setSubmitting(true)
    setSuccess('')
    setError('')
    try {
      const { data } = await api.post('/documents/request', {
        user_id: user.id,
        document_type: documentType,
        purpose_code: purposeCode,
        ...(selectedPurpose?.custom === true ? { custom_purpose: customPurpose.trim() } : {}),
      })
      if (!data?.success) {
        throw new Error(data?.message || 'Could not submit request.')
      }
      setPurposeCode('')
      setCustomPurpose('')
      setSuccess('Document request submitted successfully.')
      await onSubmitted()
    } catch (err) {
      setError(errMsg(err))
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <Card>
      <h2 className="text-base font-semibold oc-title">Request Document</h2>
      <p className="mt-1 text-sm oc-subtitle">Choose a document type and select a purpose.</p>
      {error ? <p className="mt-3 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-200">{error}</p> : null}
      {success ? <p className="mt-3 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-200">{success}</p> : null}
      <form onSubmit={submit} className="mt-4 space-y-3">
        <label className="block text-sm text-[#F0EAD6]">
          Document Type
          <select className="oc-input mt-1" value={documentType} onChange={(e) => { setDocumentType(e.target.value); setPurposeCode(''); setCustomPurpose('') }} disabled={submitting} required>
            <option value="" disabled>
              Select document type
            </option>
            {documentTypes.map((t) => (
              <option key={t.id ?? t.name} value={t.name}>
                {t.name}
              </option>
            ))}
          </select>
        </label>
        <label className="block text-sm text-[#F0EAD6]">
          Purpose
          <select className="oc-input mt-1" value={purposeCode} onChange={(e) => { setPurposeCode(e.target.value); setCustomPurpose('') }} disabled={submitting || !selectedType} required aria-label="Document request purpose">
            <option value="">Select purpose</option>
            {(selectedType?.purpose_options ?? []).map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
          </select>
          {selectedType?.purposes_provisional ? <span className="mt-1 block text-xs opacity-75">Suggested purposes are provisional and pending barangay confirmation.</span> : null}
          {selectedPurpose?.custom === true ? <input className="oc-input mt-2" value={customPurpose} maxLength={2000} onChange={(e) => setCustomPurpose(e.target.value)} disabled={submitting} required aria-label="Specify purpose" placeholder="Specify purpose" /> : null}
        </label>
        <button type="submit" disabled={submitting || !purposeComplete} className="oc-btn-primary w-full py-2.5">
          {submitting ? 'Submitting...' : 'Submit Request'}
        </button>
      </form>
    </Card>
  )
}
