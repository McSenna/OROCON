import { useState } from 'react'
import { FiSave } from 'react-icons/fi'
import Modal from '../../components/Modal.jsx'
import { Alert } from '../../components/Alert.jsx'

const STATUS_OPTIONS = [
  { value: 'active', label: 'Active' },
  { value: 'inactive', label: 'Inactive' },
  { value: 'moved_out', label: 'Moved out' },
  { value: 'deceased', label: 'Deceased' },
]

const EMPTY_FORM = {
  first_name: '', middle_name: '', last_name: '', suffix: '', birthdate: '', place_of_birth: '',
  gender: '', civil_status: '', nationality: '', occupation: '', house_no: '', address: '', purok: '',
  contact_number: '', height: '', weight: '', weight_unit: '', educational_attainment: '',
  masterlist_status: 'active', resident_code: '',
}

const PERSONAL_FIELDS = [
  ['first_name', 'First name', true], ['middle_name', 'Middle name', false],
  ['last_name', 'Last name', true], ['suffix', 'Suffix', false],
  ['birthdate', 'Birthdate', false, 'date'], ['place_of_birth', 'Place of birth', false],
  ['gender', 'Gender', false], ['civil_status', 'Civil status', false],
]

const ADDRESS_FIELDS = [
  ['house_no', 'House no.', false], ['purok', 'Purok', true], ['address', 'Address', true],
  ['contact_number', 'Contact number', false],
]

const ADDITIONAL_FIELDS = [
  ['nationality', 'Nationality', false], ['occupation', 'Occupation', false],
  ['educational_attainment', 'Educational attainment', false], ['height', 'Height', false],
  ['weight', 'Weight', false, 'number'], ['weight_unit', 'Weight unit', false],
  ['resident_code', 'Resident code', false],
]

function initialValues(resident) {
  return Object.keys(EMPTY_FORM).reduce((values, key) => {
    values[key] = resident?.[key] == null ? EMPTY_FORM[key] : String(resident[key])
    return values
  }, {})
}

function Field({ field, value, onChange, error, readOnly }) {
  const [name, label, required, type = 'text'] = field
  const inputClass = `mt-1 h-9 w-full rounded-lg border bg-white px-2.5 text-sm text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50 ${error ? 'border-red-300' : 'border-slate-300'}`
  return (
    <label className={name === 'address' ? 'sm:col-span-2' : ''}>
      <span className="text-xs font-semibold text-navy-800">
        {label} {readOnly ? <span className="font-normal text-slate-400">(protected)</span> : required ? <span className="text-red-500">*</span> : <span className="font-normal text-slate-400">(optional)</span>}
      </span>
      {name === 'address' ? (
        <textarea name={name} value={value} onChange={onChange} readOnly={readOnly} aria-invalid={Boolean(error)} rows={2} className={`${inputClass} h-auto py-2`} />
      ) : (
        <input name={name} type={type} value={value} onChange={onChange} readOnly={readOnly} aria-invalid={Boolean(error)} min={type === 'number' ? '0' : undefined} step={type === 'number' ? '0.01' : undefined} className={inputClass} />
      )}
      {error ? <span className="mt-1 block text-xs text-red-600">{error}</span> : null}
    </label>
  )
}

function Section({ title, fields, form, onChange, errors, editing }) {
  return (
    <section className="border-t border-slate-100 pt-4 first:border-t-0 first:pt-0">
      <h4 className="text-sm font-bold text-navy-900">{title}</h4>
      <div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
        {fields.map((field) => <Field key={field[0]} field={field} value={form[field[0]]} onChange={onChange} error={errors[field[0]]} readOnly={editing && ['first_name', 'middle_name', 'last_name', 'suffix', 'purok'].includes(field[0])} />)}
      </div>
    </section>
  )
}

export default function ResidentFormModal({ open, resident, loading, error, fieldErrors = {}, duplicateCandidate, onClose, onSubmit, onAllowDuplicate }) {
  const [form, setForm] = useState(() => initialValues(resident))
  const [errors, setErrors] = useState({})
  const [namesakeChoice, setNamesakeChoice] = useState({ candidateId: null, code: '' })
  const duplicateReason = namesakeChoice.candidateId === duplicateCandidate?.id ? namesakeChoice.code : ''

  function handleChange(event) {
    const { name, value } = event.target
    setForm((current) => ({ ...current, [name]: value }))
    setErrors((current) => ({ ...current, [name]: undefined }))
    setNamesakeChoice({ candidateId: null, code: '' })
  }

  function validateForm() {
    const nextErrors = {}
    for (const field of ['first_name', 'last_name', 'address', 'purok']) {
      if (!resident?.id && !form[field].trim()) nextErrors[field] = 'Required for a new resident.'
    }
    return nextErrors
  }

  function submit(event) {
    event.preventDefault()
    if (loading) return
    const nextErrors = validateForm()
    setErrors(nextErrors)
    if (Object.keys(nextErrors).length === 0) onSubmit(form, false)
  }

  function confirmNamesake() {
    if (loading) return
    const nextErrors = validateForm()
    if (!duplicateReason) nextErrors.duplicate_reason = 'Choose why this is a separate resident.'
    setErrors(nextErrors)
    if (Object.keys(nextErrors).length !== 0) return
    onAllowDuplicate({ ...form, duplicate_reason: duplicateReason })
    setNamesakeChoice({ candidateId: null, code: '' })
  }

  const editing = resident?.id != null
  return (
    <Modal
      open={open}
      wide
      title={editing ? 'Edit resident' : 'Add resident'}
      subtitle={editing ? 'Edit profile details. Official name and Purok are protected; use Change status for masterlist status.' : 'Create a masterlist record without creating an OroConnect account.'}
      onClose={onClose}
      footer={(
        <>
          <button type="button" onClick={onClose} className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-navy-800 hover:bg-slate-50">Cancel</button>
          <button type="submit" form="resident-form" disabled={loading} className="inline-flex items-center gap-2 rounded-lg bg-navy-800 px-4 py-2 text-sm font-semibold text-white hover:bg-navy-900 disabled:opacity-50">
            <FiSave className="h-4 w-4" /> {loading ? 'Saving…' : editing ? 'Save changes' : 'Add resident'}
          </button>
        </>
      )}
    >
      <form id="resident-form" onSubmit={submit} className="space-y-5">
        {error ? <Alert tone={duplicateCandidate ? 'warning' : 'error'}>{error}</Alert> : null}
        {fieldErrors._form || fieldErrors.update_token ? <Alert tone="error">{fieldErrors._form || fieldErrors.update_token}</Alert> : null}
        {!editing && duplicateCandidate ? (
          <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            <p className="font-semibold">Possible existing resident</p>
            <p className="mt-1">{duplicateCandidate.name || 'Resident'} · {duplicateCandidate.purok || 'Purok not recorded'}{duplicateCandidate.birthdate ? ` · ${duplicateCandidate.birthdate}` : ''}</p>
            <p className="mt-2">Confirm this is a separate person. The existing record will be preserved and your decision recorded.</p>
            <label className="mt-2 block">
              <span className="text-xs font-semibold">Namesake reason</span>
              <select value={duplicateReason} disabled={loading} aria-invalid={Boolean(errors.duplicate_reason || fieldErrors.duplicate_reason)}
                onChange={(event) => {
                  setNamesakeChoice({ candidateId: duplicateCandidate.id, code: event.target.value })
                  setErrors((current) => ({ ...current, duplicate_reason: undefined }))
                }} className="mt-1 block w-full rounded-lg border border-amber-300 bg-white px-2.5 py-2 text-sm">
                <option value="">Choose a reason</option>
                <option value="different_person_same_name">Confirmed different person with the same name</option>
                <option value="distinct_resident_records_reviewed">Reviewed records confirm a separate resident</option>
              </select>
            </label>
            {errors.duplicate_reason || fieldErrors.duplicate_reason ? <p className="mt-1 text-xs text-red-600">{errors.duplicate_reason || fieldErrors.duplicate_reason}</p> : null}
            <button type="button" onClick={confirmNamesake} disabled={loading || !duplicateReason} className="mt-2 rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-900 hover:bg-amber-100 disabled:opacity-50">Continue without merging</button>
          </div>
        ) : null}
        <Section title="Personal Information" fields={PERSONAL_FIELDS} form={form} onChange={handleChange} errors={{ ...errors, ...fieldErrors }} editing={editing} />
        <Section title="Address and Residency" fields={ADDRESS_FIELDS} form={form} onChange={handleChange} errors={{ ...errors, ...fieldErrors }} editing={editing} />
        <Section title="Additional Information" fields={ADDITIONAL_FIELDS} form={form} onChange={handleChange} errors={{ ...errors, ...fieldErrors }} editing={editing} />
        {!editing ? <section className="border-t border-slate-100 pt-4">
          <h4 className="text-sm font-bold text-navy-900">Masterlist Status</h4>
          <label className="mt-3 block max-w-xs">
            <span className="text-xs font-semibold text-navy-800">Status</span>
            <select name="masterlist_status" value={form.masterlist_status} onChange={handleChange} className="mt-1 h-9 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-navy-900 focus:outline-none focus:ring-2 focus:ring-gold-500/50">
              {STATUS_OPTIONS.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
            </select>
          </label>
        </section> : null}
      </form>
    </Modal>
  )
}
