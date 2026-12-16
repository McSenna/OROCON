import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { FiUsers } from 'react-icons/fi'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'

const empty = { full_name: '', position: '', is_active: true, appointment_eligible: true }

export default function BarangayOfficials() {
  const [rows, setRows] = useState([])
  const [form, setForm] = useState(empty)
  const [editing, setEditing] = useState(null)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const load = useCallback(async () => {
    setLoading(true); setError('')
    try {
      const { data } = await api.get('/admin/officials')
      if (!data?.success || !Array.isArray(data.data?.officials)) throw new Error(data?.message || 'Could not load officials.')
      setRows(data.data.officials)
    } catch (failure) { setError(failure.response?.data?.message || failure.message || 'Could not load officials.') }
    finally { setLoading(false) }
  }, [])

  useEffect(() => { void load() }, [load])
  const reset = () => { setForm(empty); setEditing(null) }
  const beginEdit = (row) => { setEditing(row); setForm({ full_name: row.full_name, position: row.position, is_active: Boolean(Number(row.is_active)), appointment_eligible: Boolean(Number(row.appointment_eligible)) }); setNotice('') }
  const save = async (event) => {
    event.preventDefault()
    if (saving) return
    setSaving(true); setError(''); setNotice('')
    try {
      const payload = { ...form }
      if (editing) { payload.id = Number(editing.id); payload.expected_revision = editing.revision }
      const { data } = await api.post(editing ? '/admin/officials/update' : '/admin/officials/create', payload)
      if (!data?.success) throw new Error(data?.message || 'Could not save official.')
      setNotice(editing ? 'Official updated.' : 'Official added.')
      reset(); await load()
    } catch (failure) { setError(failure.response?.data?.message || failure.message || 'Could not save official.') }
    finally { setSaving(false) }
  }

  return <section className="oc-workflow space-y-4">
    <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-[13px]"><Link to="/dashboard" className="font-medium text-slate-500 hover:text-navy-800 hover:underline">Home</Link><span aria-hidden className="text-slate-400">›</span><span className="text-slate-500">Appointment Officials</span></nav>
    <header className="flex min-w-0 items-center gap-3"><span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-500 text-navy-900" aria-hidden><FiUsers className="h-6 w-6" /></span><div className="min-w-0"><h1 className="text-xl font-bold tracking-tight text-navy-900 sm:text-2xl">Appointment Officials</h1><p className="mt-0.5 text-[13px] text-slate-500">Manage the directory shown when residents book an appointment. Existing appointment records keep their name and position snapshot.</p></div></header>
    {error ? <Alert tone="error">{error}</Alert> : null}
    {notice ? <Alert tone="success">{notice}</Alert> : null}
    <form onSubmit={save} className="space-y-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
      <h2 className="font-semibold text-navy-900">{editing ? 'Edit official' : 'Add official'}</h2>
      <div className="grid gap-3 sm:grid-cols-2">
        <label className="text-sm font-medium text-slate-700">Full name<input required maxLength={200} value={form.full_name} onChange={(e)=>setForm({...form,full_name:e.target.value})} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" /></label>
        <label className="text-sm font-medium text-slate-700">Position<input required maxLength={100} value={form.position} onChange={(e)=>setForm({...form,position:e.target.value})} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" /></label>
      </div>
      <div className="flex flex-wrap gap-5 text-sm text-slate-700">
        <label className="flex items-center gap-2"><input type="checkbox" checked={form.is_active} onChange={(e)=>setForm({...form,is_active:e.target.checked})} />Active</label>
        <label className="flex items-center gap-2"><input type="checkbox" checked={form.appointment_eligible} onChange={(e)=>setForm({...form,appointment_eligible:e.target.checked})} />Eligible for appointments</label>
      </div>
      <div className="flex gap-2"><button disabled={saving} className="oc-btn-primary">{saving ? 'Saving…' : editing ? 'Save changes' : 'Add official'}</button>{editing ? <button type="button" onClick={reset} className="oc-btn-secondary">Cancel edit</button> : null}</div>
    </form>
    <section className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm"><table className="w-full text-left text-sm"><thead className="bg-slate-50 text-xs uppercase text-slate-500"><tr><th className="px-4 py-3">Official</th><th className="px-4 py-3">Position</th><th className="px-4 py-3">Active</th><th className="px-4 py-3">Eligible</th><th className="px-4 py-3">Action</th></tr></thead><tbody className="divide-y divide-slate-100">{loading ? <tr><td colSpan="5" className="px-4 py-6 text-center">Loading officials…</td></tr> : rows.length===0 ? <tr><td colSpan="5" className="px-4 py-6 text-center text-slate-500">No officials have been added.</td></tr> : rows.map((row)=><tr key={row.id}><td className="px-4 py-3 font-medium text-navy-900">{row.full_name}</td><td className="px-4 py-3">{row.position}</td><td className="px-4 py-3">{Number(row.is_active)===1?'Yes':'No'}</td><td className="px-4 py-3">{Number(row.appointment_eligible)===1?'Yes':'No'}</td><td className="px-4 py-3"><button type="button" onClick={()=>beginEdit(row)} className="font-semibold text-brand-700 hover:underline">Edit</button></td></tr>)}</tbody></table></section>
  </section>
}
