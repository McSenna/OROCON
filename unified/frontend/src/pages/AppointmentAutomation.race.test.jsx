import { beforeEach, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import Appointments from './Appointments.jsx'
import AppointmentScheduleControls from './AppointmentScheduleControls.jsx'
import AppointmentReschedule from './AppointmentReschedule.jsx'
import { createAppointmentEditor } from '../utils/appointmentWorkflow.js'
vi.mock('../api/axios.js',()=>({default:{get:vi.fn(),post:vi.fn()}}))
import api from '../api/axios.js'
const row={id:7,user_id:2,appointment_date:'2099-01-05',start_time:'09:00:00',end_time:'09:30:00',status:'approved',reason:'Fictional purpose',user_name:'FICTIONAL RESIDENT'}
const policy={working_days:[1,2,3,4,5],duration_minutes:20,slot_capacity:2,daily_capacity:10,breaks:[{start:'12:00',end:'13:00'}],closed:false,holiday:false,instructions:'FICTIONAL'}
beforeEach(()=>vi.clearAllMocks())
it('recovered legacy scheduling is described accurately without claiming additional policy approval',()=>{
 render(<AppointmentScheduleControls policy={policy} policySource="preserved_legacy" scope="date" onEdit={vi.fn()} disabled={false}/>)
 expect(screen.getByRole('status').textContent).toContain('server recovered the previous schedule')
 expect(screen.getByRole('status').textContent).toContain('require authorized confirmation')
 expect(screen.queryByText(/Legacy fallback values do not enable booking/)).toBeNull()
})
it('admin sees automatic confirmation, no routine approval/rejection, and attendance controls',async()=>{
 api.get.mockResolvedValue({data:{success:true,data:{by_date:{'2099-01-05':[row]}}}})
 render(<MemoryRouter><Appointments/></MemoryRouter>)
 await screen.findByText('FICTIONAL RESIDENT')
 expect(screen.queryByRole('button',{name:'Approve',exact:true})).toBeNull()
 expect(screen.queryByRole('button',{name:'Reject',exact:true})).toBeNull()
 expect(screen.getByRole('button',{name:'No-show',exact:true})).toBeTruthy()
 expect(screen.getByText(/Valid bookings are automatically confirmed/)).toBeTruthy()
})
it('policy controls expose actual configurable days, duration, capacity, breaks, holiday and instructions',()=>{
 const edit=vi.fn();render(<AppointmentScheduleControls policy={policy} scope="date" onEdit={edit} disabled={false}/>)
 fireEvent.change(screen.getByLabelText('Appointment duration (minutes)'),{target:{value:'40'}})
 expect(edit).toHaveBeenLastCalledWith({policy:{...policy,duration_minutes:40}})
 fireEvent.click(screen.getByLabelText('Approved holiday on selected date'))
 expect(edit).toHaveBeenLastCalledWith({policy:{...policy,holiday:true}})
 expect(screen.getByLabelText('Break 1 starts').value).toBe('12:00')
 expect(screen.getByLabelText('Monday').checked).toBe(true)
})
it('policy editor saves a snapshot with reviewed revision and scope',async()=>{
 const settings={date:'2099-01-05',start_working_time:'09:00:00',end_working_time:'11:00:00',revision:'a'.repeat(64),policy,existing_bookings:0}
 const fake={get:vi.fn().mockResolvedValue({data:{success:true,data:{settings}}}),post:vi.fn().mockResolvedValue({data:{success:true,data:{settings}}})}
 const editor=createAppointmentEditor(fake,settings.date);await editor.load();editor.edit({policy:{...policy,slot_capacity:3}});await editor.save()
 expect(fake.post.mock.calls[0][1]).toMatchObject({expected_revision:settings.revision,scope:'date',policy:{slot_capacity:3}})
})
it('reschedule retains exact appointment and retry identity and displays capacity failure',async()=>{
 api.post.mockRejectedValue({response:{data:{message:'No eligible capacity. Original unchanged.'}}})
 render(<AppointmentReschedule row={row} onSaved={vi.fn()} disabled={false}/>)
 fireEvent.change(screen.getByLabelText('New appointment date'),{target:{value:'2099-01-06'}})
 fireEvent.click(screen.getByRole('button',{name:'Confirm reschedule'}))
 await screen.findByRole('alert');const first=api.post.mock.calls[0][1]
 expect(first).toMatchObject({id:7,date:'2099-01-06',expected_date:'2099-01-05',expected_start:'09:00:00'})
 fireEvent.click(screen.getByRole('button',{name:'Confirm reschedule'}))
 await waitFor(()=>expect(api.post).toHaveBeenCalledTimes(2))
 expect(api.post.mock.calls[1][1].request_key).toBe(first.request_key)
})
