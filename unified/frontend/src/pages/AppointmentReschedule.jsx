import { useRef, useState } from 'react'
import api from '../api/axios.js'

export default function AppointmentReschedule({ row, onSaved, disabled }) {
  const [date,setDate]=useState(''),[error,setError]=useState(''),[busy,setBusy]=useState(false)
  const retry=useRef(null),lock=useRef(false)
  const save=async()=>{
    if(lock.current||!date||disabled)return
    lock.current=true;setBusy(true);setError('')
    const payload={id:Number(row.id),date,expected_date:row.appointment_date,expected_start:row.start_time}
    const signature=JSON.stringify(payload)
    if(retry.current?.signature!==signature)retry.current={signature,key:crypto.randomUUID()}
    try{const {data}=await api.post('/appointment/reschedule',{...payload,request_key:retry.current.key});if(!data.success||Number(data.data?.appointment?.id)!==Number(row.id))throw new Error(data.message||'Rescheduling was not confirmed.');await onSaved()}
    catch(e){setError(e.response?.data?.message||e.message||'Could not reschedule.')}
    finally{lock.current=false;setBusy(false)}
  }
  return <div className="oc-workflow space-y-2"><p>The earliest eligible time is assigned on the new date. A failure preserves the original booking.</p><label>New appointment date<input aria-label="New appointment date" type="date" value={date} disabled={disabled||busy} onChange={(e)=>setDate(e.target.value)}/></label><button type="button" disabled={disabled||busy||!date} onClick={()=>void save()}>Confirm reschedule</button>{error?<p role="alert">{error}</p>:null}</div>
}
