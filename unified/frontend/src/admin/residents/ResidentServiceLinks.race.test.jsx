import { beforeEach, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import Appointments from '../../pages/Appointments.jsx'
import Complaints from '../../pages/Complaints.jsx'
import DocumentQueue from '../documents/DocumentQueue.jsx'
import { linkedTransactionId } from './useLinkedTransaction.js'
import api from '../../api/axios.js'
vi.mock('../../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
beforeEach(() => { api.get.mockReset(); api.post.mockReset() })
it('accepts one bounded exact transaction ID and rejects ambiguous or malformed references', () => {
  expect(linkedTransactionId('?transaction=11')).toBe(11)
  for (const q of ['', '?transaction=0', '?transaction=-1', '?transaction=1&transaction=2', '?transaction=2147483648', '?transaction=1%20', '?transaction=1%26other=2']) expect(linkedTransactionId(q)).toBeNull()
})
it('opens the exact authorized appointment detail without changing the booking', async () => {
  const row = { id: 11, appointment_date: '2026-12-11', start_time: '08:00:00', end_time: '08:30:00', status: 'approved', user_name: 'FICTIONAL TARGET', reason: 'FICTIONAL PURPOSE' }
  api.get.mockResolvedValue({ data: { success: true, data: { by_date: { '2026-12-11': [{ ...row, id: 10, user_name: 'FICTIONAL OTHER' }, row] } } } })
  render(<MemoryRouter initialEntries={['/appointments?transaction=11']}><Appointments /></MemoryRouter>)
  expect((await screen.findByRole('dialog')).textContent).toContain('FICTIONAL TARGET')
  expect(screen.getByRole('dialog').textContent).not.toContain('FICTIONAL OTHER')
  expect(api.post).not.toHaveBeenCalled()
})
it('opens the existing complaint review and never loads evidence or posts automatically', async () => {
  api.get.mockResolvedValue({ data: { success: true, data: { complaints: [{ id: 7, reference: 'C-00000007', status: 'received', resident_name: 'FICTIONAL TARGET', complaint_text: 'FICTIONAL DETAIL', created_at: '2026-12-11', history: [], image: null }] } } })
  render(<MemoryRouter initialEntries={['/complaints?transaction=7']}><Complaints /></MemoryRouter>)
  expect((await screen.findByRole('dialog')).textContent).toContain('FICTIONAL DETAIL')
  expect(api.post).not.toHaveBeenCalled()
  expect(api.get.mock.calls.some(([route]) => route.includes('/image'))).toBe(false)
})
it('loads a document by its exact saved ID and opens the existing full request workflow', async () => {
  const row = { id: 202, user_name: 'FICTIONAL TARGET', document_type: 'Barangay Certification', status: 'released', purpose: 'FICTIONAL PURPOSE', document_actions_available: false }
  api.get.mockImplementation(async route => ({ data: { success: true, data: route === '/admin/documents/queue' ? { requests: [row], counts: { all: 1, released: 1 }, pagination: { page: 1, total: 1, total_pages: 1 } } : { history: [] } } }))
  render(<MemoryRouter initialEntries={['/documents?transaction=202']}><DocumentQueue /></MemoryRouter>)
  await screen.findByText('Request #202')
  expect(api.get.mock.calls.find(([route]) => route === '/admin/documents/queue')[1].params).toMatchObject({ request_id: 202, status: 'all' })
  expect(api.post).not.toHaveBeenCalled()
})
it('refuses to open a different record when a linked transaction is absent', async () => {
  api.get.mockResolvedValue({ data: { success: true, data: { complaints: [{ id: 8, reference: 'C-00000008', status: 'received', complaint_text: 'FICTIONAL OTHER', created_at: '2026-12-11', image: null }] } } })
  render(<MemoryRouter initialEntries={['/complaints?transaction=7']}><Complaints /></MemoryRouter>)
  await screen.findByText(/linked transaction is unavailable/)
  expect(screen.queryByRole('dialog')).toBeNull(); expect(api.post).not.toHaveBeenCalled()
})
