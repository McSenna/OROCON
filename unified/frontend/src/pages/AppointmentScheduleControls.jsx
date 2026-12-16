/** Policy editor uses the existing version-bound date editor; no separate settings store. */
export default function AppointmentScheduleControls({ policy, scope, onEdit, disabled, policySource = 'missing' }) {
  if (!policy) return <p>Reload the server scheduling policy before editing.</p>
  const patch = (changes) => onEdit({ policy: { ...policy, ...changes } })
  return <fieldset disabled={disabled} className="oc-workflow space-y-3 rounded border p-4">
    <legend className="font-semibold">Scheduling policy</legend>
    <label>Apply policy to <select aria-label="Policy scope" value={scope} onChange={(e) => onEdit({ scope: e.target.value })}><option value="date">Selected date only</option><option value="weekly">Weekly default (date overrides retained)</option></select></label>
    <p>Weekly defaults apply the opening and closing times below, working days, duration, breaks, capacities and instructions. Existing date overrides take priority.</p>
    <p role="status">{policySource === 'preserved_legacy' ? 'The server recovered the previous schedule. Availability follows those preserved rules and dated overrides. Additional breaks, holiday rules and daily quotas require authorized confirmation.' : policySource === 'configured' ? 'Availability follows the saved scheduling policy and dated overrides.' : 'Bookings remain closed until an authorized schedule is configured. Displayed fallback values do not enable booking.'}</p>
    <div className="flex flex-wrap gap-x-4 gap-y-2">{['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'].map((label,i) => <label key={label} className="inline-flex items-center gap-2"><input type="checkbox" checked={policy.working_days.includes(i+1)} onChange={(e) => patch({working_days:e.target.checked?[...policy.working_days,i+1].sort():policy.working_days.filter((d)=>d!==i+1)})}/>{label}</label>)}</div>
    {scope === 'date' ? <><label><input type="checkbox" checked={policy.closed} onChange={(e)=>patch({closed:e.target.checked})}/>Blocked date</label><label><input type="checkbox" checked={policy.holiday} onChange={(e)=>patch({holiday:e.target.checked})}/>Approved holiday on selected date</label></> : null}
    {Object.entries({duration_minutes:'Appointment duration (minutes)',slot_capacity:'Capacity per time slot',daily_capacity:'Maximum appointments per day'}).map(([key,label])=><label key={key} className="block">{label}<input aria-label={label} type="number" min="1" value={policy[key]} onChange={(e)=>patch({[key]:Number(e.target.value)})}/></label>)}
    <p>Break periods</p>{policy.breaks.map((b,i)=><div key={i}><input aria-label={`Break ${i+1} starts`} type="time" value={b.start.slice(0,5)} onChange={(e)=>patch({breaks:policy.breaks.map((v,j)=>j===i?{...v,start:e.target.value}:v)})}/><input aria-label={`Break ${i+1} ends`} type="time" value={b.end.slice(0,5)} onChange={(e)=>patch({breaks:policy.breaks.map((v,j)=>j===i?{...v,end:e.target.value}:v)})}/><button type="button" onClick={()=>patch({breaks:policy.breaks.filter((_,j)=>j!==i)})}>Remove break</button></div>)}
    <button type="button" disabled={disabled||policy.breaks.length>=8} onClick={()=>patch({breaks:[...policy.breaks,{start:'',end:''}]})}>Add break</button>
    <label className="block">Attendance instructions<textarea aria-label="Attendance instructions" maxLength={1000} value={policy.instructions} onChange={(e)=>patch({instructions:e.target.value})}/></label>
    <p>Use authorized barangay hours, holidays and capacity. Saving cannot silently invalidate existing bookings.</p>
  </fieldset>
}
