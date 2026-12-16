import { useEffect, useMemo, useRef, useState } from 'react'
import api from '../../api/axios.js'
import { Alert } from '../../components/Alert.jsx'
import Modal from '../../components/Modal.jsx'
import { documentRequestKey } from './documentWorkflow.js'

function residentName(resident) {
  return resident.display_name || resident.account_name || 'Unknown Resident'
}

function errMsg(err) {
  return err.response?.data?.message || err.message || 'Request failed.'
}

export default function WalkInDocumentModal({ open, onClose, onCreated }) {
  const [residents, setResidents] = useState([])
  const [documentTypes, setDocumentTypes] = useState([])
  const [residentId, setResidentId] = useState('')
  const [documentTypeId, setDocumentTypeId] = useState('')
  const [purposeCode, setPurposeCode] = useState('')
  const [customPurpose, setCustomPurpose] = useState('')
    const [applicationType, setApplicationType] = useState('new')
    const [businessName, setBusinessName] = useState('')
    const [businessLocation, setBusinessLocation] = useState('')
    const [ownerManager, setOwnerManager] = useState('')
    const [postalAddress, setPostalAddress] = useState('')
  const [search, setSearch] = useState('')
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const submitLock = useRef(false)
  const retry = useRef(null)

  useEffect(() => {
    if (!open) return undefined
    let mounted = true
    setLoading(true)
    setError('')
    Promise.all([api.get('/residents'), api.get('/documents/types')])
      .then(([residentResponse, typeResponse]) => {
        if (!mounted) return
        const allResidents = Array.isArray(residentResponse.data?.data?.residents)
          ? residentResponse.data.data.residents
          : []
        const activeResidents = allResidents.filter((resident) => String(resident.masterlist_status || '').toLowerCase() === 'active')
        const types = Array.isArray(typeResponse.data?.data?.document_types)
          ? typeResponse.data.data.document_types.filter((type) => Number(type.is_active) === 1)
          : []
        setResidents(activeResidents)
        setDocumentTypes(types)
        setResidentId('')
        setDocumentTypeId('')
        setPurposeCode('')
        setCustomPurpose('')
        setSearch('')
      })
      .catch((err) => {
        if (mounted) setError(errMsg(err))
      })
      .finally(() => {
        if (mounted) setLoading(false)
      })
    return () => {
      mounted = false
    }
  }, [open])

  const filteredResidents = useMemo(() => {
    const query = search.trim().toLowerCase()
    if (!query) return residents
    return residents.filter((resident) => (
      residentName(resident).toLowerCase().includes(query)
      || String(resident.resident_code || '').toLowerCase().includes(query)
      || String(resident.purok || '').toLowerCase().includes(query)
    ))
  }, [residents, search])

  const selectedResident = residents.find((resident) => Number(resident.id) === Number(residentId))
  const selectedDocumentType = documentTypes.find((type) => Number(type.id) === Number(documentTypeId))
  const isBusinessClearance = selectedDocumentType?.name?.toLowerCase() === 'barangay business clearance'
  const selectedPurposeOption = selectedDocumentType?.purpose_options?.find((option) => option.value === purposeCode)
  const purposeComplete = Boolean(selectedPurposeOption && (selectedPurposeOption.custom !== true || (customPurpose.trim().length > 0 && customPurpose.trim().length <= 2000)))

  const submit = async (event) => {
    event.preventDefault()
    if (submitLock.current) return
      if (!residentId || !documentTypeId || !purposeComplete) {
      setError('Resident, document type, and a valid purpose are required.')
      return
    }
      if (isBusinessClearance && [businessName, businessLocation, ownerManager, postalAddress].some((value) => !value.trim())) {
        setError('All Business Information fields are required.')
        return
      }
    if (!selectedDocumentType?.policy?.configured || !/^[a-f0-9]{64}$/.test(selectedDocumentType.policy.sha256 ?? '') || !selectedDocumentType.fee?.id) {
      setError('Approved requirements and a current fee are required. Reload the catalogue.'); return
    }
    submitLock.current = true
    setSaving(true)
    setError('')
    try {
      const payload = {
        resident_id: Number(residentId),
        document_type_id: Number(documentTypeId),
        expected_fee_version: selectedDocumentType.fee.id,
        expected_policy_sha256: selectedDocumentType.policy.sha256,
        purpose_code: purposeCode,
        ...(selectedPurposeOption?.custom === true ? { custom_purpose: customPurpose.trim() } : {}),
        ...(isBusinessClearance ? {
          application_type: applicationType,
          business_name: businessName.trim(),
          business_location: businessLocation.trim(),
          owner_manager: ownerManager.trim(),
          postal_address: postalAddress.trim(),
        } : {}),
      }
      const signature = JSON.stringify(payload)
      if (retry.current?.signature !== signature) retry.current = { signature, key: documentRequestKey() }
      const { data } = await api.post('/admin/document-request/create', { ...payload, request_key: retry.current.key })
      if (!data?.success) throw new Error(data?.message || 'Could not create request.')
      retry.current = null
      setApplicationType('new')
      setBusinessName('')
      setBusinessLocation('')
      setOwnerManager('')
      setPostalAddress('')
      await onCreated?.()
      onClose()
    } catch (err) {
      setError(errMsg(err))
    } finally {
      submitLock.current = false
      setSaving(false)
    }
  }

  return (
    <Modal
      open={open}
      title="New Walk-in Request"
      subtitle="Create a document request for an existing active resident."
      onClose={onClose}
      wide
      footer={(
        <>
          <button type="button" onClick={onClose} className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-navy-800 hover:bg-slate-50">
            Cancel
          </button>
          <button type="submit" form="walk-in-document-form" disabled={saving || loading || !residentId || !documentTypeId || !purposeComplete} className="rounded-lg bg-brand-600 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
            {saving ? 'Creating…' : 'Create Request'}
          </button>
        </>
      )}
    >
      <form id="walk-in-document-form" onSubmit={submit} className="space-y-4">
        {error ? <Alert tone="error">{error}</Alert> : null}
        <div className="grid gap-4 sm:grid-cols-2">
          <label className="block text-sm font-medium text-navy-900">
            Search residents
            <input
              type="search"
              value={search}
              onChange={(event) => setSearch(event.target.value)}
              placeholder="Name, code, or purok"
              className="oc-input mt-1"
            />
          </label>
          <label className="block text-sm font-medium text-navy-900">
            Active resident
            <select value={residentId} onChange={(event) => setResidentId(event.target.value)} className="oc-input mt-1" disabled={loading}>
              <option value="">Select resident</option>
              {filteredResidents.map((resident) => (
                <option key={resident.id} value={resident.id}>
                  {residentName(resident)}{resident.resident_code ? ` · ${resident.resident_code}` : ''}{resident.purok ? ` · ${resident.purok}` : ''}
                </option>
              ))}
            </select>
          </label>
        </div>
                {isBusinessClearance ? (
                  <div className="space-y-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <p className="text-sm font-semibold text-navy-900">Business Information</p>
                    <div className="grid gap-3 sm:grid-cols-2">
                      <label className="block text-sm font-medium text-navy-900">Application Type<select value={applicationType} onChange={(event) => setApplicationType(event.target.value)} className="oc-input mt-1"><option value="new">New</option><option value="renewal">Renewal</option></select></label>
                      <label className="block text-sm font-medium text-navy-900">Business Name<input value={businessName} onChange={(event) => setBusinessName(event.target.value)} className="oc-input mt-1" /></label>
                      <label className="block text-sm font-medium text-navy-900">Business Location<input value={businessLocation} onChange={(event) => setBusinessLocation(event.target.value)} className="oc-input mt-1" /></label>
                      <label className="block text-sm font-medium text-navy-900">Owner / Manager<input value={ownerManager} onChange={(event) => setOwnerManager(event.target.value)} className="oc-input mt-1" /></label>
                      <label className="block text-sm font-medium text-navy-900 sm:col-span-2">Postal Address<input value={postalAddress} onChange={(event) => setPostalAddress(event.target.value)} className="oc-input mt-1" /></label>
                    </div>
                  </div>
                ) : null}
        {selectedDocumentType && <div><p>Requirements: {selectedDocumentType.policy?.configured ? selectedDocumentType.policy.version : 'Awaiting approved policy'}</p>
          <p>Fee: {selectedDocumentType.fee ? `PHP ${(selectedDocumentType.fee.amount_centavos / 100).toFixed(2)}` : 'Not configured'}</p>
          <ul>{(selectedDocumentType.policy?.supporting_requirements ?? []).map(v => <li key={v.id}>{v.label}</li>)}</ul></div>}
        {selectedResident ? (
          <div className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
            <span className="font-semibold text-navy-900">{residentName(selectedResident)}</span>
            {selectedResident.resident_code ? ` · ${selectedResident.resident_code}` : ''}
            {selectedResident.purok ? ` · ${selectedResident.purok}` : ''}
            <span className="ml-2">{selectedResident.user_id ? 'Linked account' : 'No OroConnect account'}</span>
          </div>
        ) : null}
        <div className="grid gap-4 sm:grid-cols-2">
          <label className="block text-sm font-medium text-navy-900">
            Document type
            <select value={documentTypeId} onChange={(event) => { setDocumentTypeId(event.target.value); setPurposeCode(''); setCustomPurpose('') }} className="oc-input mt-1" disabled={loading}>
              <option value="">Select document type</option>
              {documentTypes.map((type) => <option key={type.id} value={type.id}>{type.name}</option>)}
            </select>
          </label>
          <label className="block text-sm font-medium text-navy-900">
            Purpose
            <select value={purposeCode} onChange={(event) => { setPurposeCode(event.target.value); setCustomPurpose('') }} className="oc-input mt-1" disabled={loading || !selectedDocumentType} required aria-label="Document request purpose">
              <option value="">Select purpose</option>
              {(selectedDocumentType?.purpose_options ?? []).map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
            </select>
            {selectedDocumentType?.purposes_provisional ? <span className="mt-1 block text-xs text-slate-500">Suggested purposes are provisional and pending barangay confirmation.</span> : null}
            {selectedPurposeOption?.custom === true ? <input value={customPurpose} maxLength={2000} onChange={(event) => setCustomPurpose(event.target.value)} className="oc-input mt-2" placeholder="Specify the purpose" aria-label="Specify purpose" required /> : null}
          </label>
        </div>
      </form>
    </Modal>
  )
}
