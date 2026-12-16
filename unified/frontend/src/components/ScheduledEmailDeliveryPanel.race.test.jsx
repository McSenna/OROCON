import { act, fireEvent, render, screen } from '@testing-library/react'
import { beforeEach, expect, it, vi } from 'vitest'
import Panel from './ScheduledEmailDeliveryPanel.jsx'
import api from '../api/axios.js'
vi.mock('../api/axios.js', () => ({ default: { get:vi.fn(),post:vi.fn() } }))
const endpoint='/notifications/scheduled/email'
const success=data=>({data:{success:true,data}})
const row=(id=1,state='pending')=>({id,dispatch_state:state,due_at_utc:'2099-01-01 01:00:00',can_cancel:state==='pending',delivery_confirmed:false,automatic_retry_available:false})
const page=rows=>success({configuration_available:true,enrollment_available:true,states:rows,next_after_id:rows.at(-1)?.id??0,page_full:false,automatic_retry_available:false,delivery_confirmed:false})
const fill=()=>{
 for(const [label,value]of [['Delivery recipient','fictional@example.invalid'],['Delivery subject','FICTIONAL subject'],['Delivery message','FICTIONAL message'],['Delivery date (Manila)','2099-01-01'],['Delivery time (Manila)','09:00']])
  fireEvent.change(screen.getByLabelText(label),{target:{value}})
}
beforeEach(()=>{api.get.mockReset();api.post.mockReset();api.get.mockResolvedValue(page([]))})
it('does not mount delivery actions or infer an empty queue without runtime configuration',async()=>{
 api.get.mockResolvedValue(success({configuration_available:false,enrollment_available:false,states:null}))
 render(<Panel/>);expect(await screen.findByText(/Email delivery activation pending/)).toBeTruthy()
 expect(screen.queryByRole('button',{name:'Enroll scheduled email'})).toBeNull()
 expect(screen.queryByText('No enrolled emails in this queue page.')).toBeNull();expect(api.post).not.toHaveBeenCalled()
})
it('enrolls once with a cryptographic stable key and never reports confirmed delivery',async()=>{
 let finish;api.post.mockReturnValue(new Promise(r=>{finish=r}));render(<Panel/>);await screen.findByLabelText('Delivery recipient');fill()
 const form=screen.getByRole('button',{name:'Enroll scheduled email'}).closest('form')
 fireEvent.submit(form);fireEvent.submit(form);expect(api.post).toHaveBeenCalledTimes(1)
 const [path,payload]=api.post.mock.calls[0];expect(path).toBe(endpoint);expect(payload.request_key).toMatch(/^[a-f0-9]{64}$/)
 expect(payload.scheduled_for).toBe('2099-01-01T09:00');expect(payload.type).toBe('email')
 await act(async()=>finish(success({id:2,dispatch_state:'pending',replayed:false,automatic_retry:false,delivery_confirmed:false})))
 expect(await screen.findByText(/Email #2: Pending handoff/)).toBeTruthy();expect(screen.getByLabelText('Delivery message').value).toBe('')
})
it('preserves the exact key and payload after uncertainty and reconciles only on an explicit click',async()=>{
 api.post.mockRejectedValueOnce(new Error('NETWORK_UNCONFIRMED'));render(<Panel/>);await screen.findByLabelText('Delivery recipient');fill()
 fireEvent.click(screen.getByRole('button',{name:'Enroll scheduled email'}));await screen.findByRole('button',{name:'Reconcile enrollment'})
 const first=api.post.mock.calls[0][1];expect(screen.getByLabelText('Delivery recipient').matches(':disabled')).toBe(true)
 expect(api.post).toHaveBeenCalledTimes(1)
 api.post.mockResolvedValue(success({id:4,dispatch_state:'pending',replayed:true,automatic_retry:false,delivery_confirmed:false}))
 fireEvent.click(screen.getByRole('button',{name:'Reconcile enrollment'}));await screen.findByText(/Email #4/)
 expect(api.post.mock.calls[1][1]).toEqual(first);expect(api.post).toHaveBeenCalledTimes(2)
})
it('requires confirmation before cancellation and exposes no retry for reserved or unknown states',async()=>{
 api.get.mockResolvedValue(page([row(1),row(2,'dispatching'),row(3,'unknown'),row(4,'accepted')]))
 render(<Panel/>);await screen.findByText('Reserved — do not resend');expect(screen.getAllByText('No resend action')).toHaveLength(3)
 fireEvent.click(screen.getByRole('button',{name:'Cancel email #1'}));expect(api.post).not.toHaveBeenCalled()
 api.post.mockResolvedValue(success({id:1,dispatch_state:'cancelled',replayed:false,automatic_retry:false,delivery_confirmed:false}))
 fireEvent.click(screen.getByRole('button',{name:'Confirm cancellation'}));await screen.findByText('Email #1 cancelled before reservation.')
 expect(api.post).toHaveBeenCalledExactlyOnceWith(endpoint+'/cancel',{id:1})
})
it('keeps email fields editable for a confirmed input rejection and does not retry automatically',async()=>{
 api.post.mockRejectedValue({response:{status:422}});render(<Panel/>);await screen.findByLabelText('Delivery recipient');fill()
 fireEvent.click(screen.getByRole('button',{name:'Enroll scheduled email'}));await screen.findByText('Review the email fields and future Manila time.')
 expect(screen.getByLabelText('Delivery message').value).toBe('FICTIONAL message')
 expect(screen.getByLabelText('Delivery message').disabled).toBe(false);expect(api.post).toHaveBeenCalledTimes(1)
})
it('refuses malformed queue rows without rendering values or enabling enrollment',async()=>{
 api.get.mockResolvedValue(page([{...row(),due_at_utc:{unexpected:'PRIVATE_VALUE'}}]));render(<Panel/>)
 expect(await screen.findByText(/Email queue status unavailable/)).toBeTruthy()
 expect(screen.queryByRole('button',{name:'Enroll scheduled email'})).toBeNull();expect(screen.queryByText('PRIVATE_VALUE')).toBeNull()
})
