import { act, fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, expect, it, vi } from 'vitest'
import AppointmentSettings from './AppointmentSettings.jsx'
import api from '../api/axios.js'
vi.mock('../api/axios.js', () => ({ default:{ get:vi.fn(),post:vi.fn() } }))
const success = data => ({ data:{success:true,data} })
const policy={working_days:[1,2,3,4,5,6],opening_time:'09:30:00',closing_time:'17:00:00',duration_minutes:30,slot_capacity:1,daily_capacity:18,breaks:[],closed:false,holiday:false,instructions:''}
const settings=date=>({date,start_working_time:'09:30:00',end_working_time:'17:00:00',revision:'a'.repeat(64),uses_default:false,existing_bookings:0,is_unavailable:false,policy_configured:true,policy_source:'preserved_legacy',policy})
const mount=()=>render(<MemoryRouter><AppointmentSettings/></MemoryRouter>)
beforeEach(()=>{
  api.get.mockReset();api.post.mockReset()
  api.get.mockImplementation((route,{params}={})=>Promise.resolve(success(route.endsWith('/availability')?{date:params.date,settings:settings(params.date),slots:[]}:{settings:settings(params.date)})))
})
it('shows saved dated hours without changing them to unsaved editor values',async()=>{
  mount();await screen.findByText('All changes saved.')
  const card=screen.getByText('Saved hours for selected date').parentElement
  expect(card.textContent).toMatch(/9:30/);expect(card.textContent).not.toMatch(/8:00/)
  fireEvent.change(screen.getByLabelText('Opens'),{target:{value:'10:00'}})
  expect(screen.getByText('Unsaved changes.')).toBeTruthy()
  expect(card.textContent).toMatch(/9:30/);expect(card.textContent).not.toMatch(/10:00/)
  expect(api.post).not.toHaveBeenCalled()
})
it('does not claim saved or loaded hours while requests are pending',()=>{
  api.get.mockReturnValue(new Promise(()=>{}));mount()
  expect(screen.getByText('Schedule not loaded.')).toBeTruthy()
  expect(screen.queryByText('All changes saved.')).toBeNull()
  expect(screen.getByRole('button',{name:'Save Schedule'}).disabled).toBe(true)
})
it('missing weekly settings show load failure instead of default open days',async()=>{
  api.get.mockImplementation((route,{params}={})=>Promise.resolve(success(route.endsWith('/availability')?{date:params.date,settings:settings(params.date),slots:[]}:{settings:null})))
  mount();await act(async()=>{})
  expect(await screen.findAllByText('Load failed')).toHaveLength(7)
  expect(screen.queryAllByText('Open')).toHaveLength(0)
  expect(api.post).not.toHaveBeenCalled()
})
