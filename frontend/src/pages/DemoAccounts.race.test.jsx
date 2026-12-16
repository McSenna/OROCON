import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, expect, it, vi } from 'vitest'
import DemoAccounts from './DemoAccounts.jsx'
const { api } = vi.hoisted(() => ({ api: { get: vi.fn() } }))
vi.mock('../api/axios.js', () => ({ default: api }))
const batch = 'a'.repeat(32)
const result = (items = [], overrides = {}) => ({ data: { success: true, data: { batches: [{ batch_id: batch, status: 'complete' }], batch_id: batch, items, total: items.length, page: 1, pages: 1, summary: { accounts: 357, documents: 357, appointments: 357, events: 1428 }, ...overrides } } })
const row = { demo_resident_id: `DEMO-RESIDENT-${batch}-001`, demo_account_id: `DEMO-ACCOUNT-${batch}-001`, display_name: 'DEMO SYNTHETIC RESIDENT 001', account_label: 'DEMO NON-LOGIN ACCOUNT 001', id_type: 'postal_id', source: 'oroconnect-dedicated-demo-v3', actor_user_id: 1, batch_id: batch }
beforeEach(() => api.get.mockReset())
const mount = () => render(<MemoryRouter><DemoAccounts /></MemoryRouter>)
it('uses API totals and labels fabricated non-login identities outside the real Masterlist', async () => {
  api.get.mockResolvedValue(result([row])); mount()
  expect(screen.getByRole('status')).toBeTruthy()
  expect(await screen.findByText(row.display_name)).toBeTruthy()
  expect(screen.getByText('Postal ID')).toBeTruthy()
  expect(screen.getByText(/Demo accounts: 357/).textContent).toContain('Simulated events: 1428')
  expect(screen.getByText('DEMO association · Login disabled')).toBeTruthy()
  expect(screen.getByText(/Fabricated DEMO identities/).textContent).toContain('not verified government IDs')
  fireEvent.click(screen.getByText('View details'))
  expect(screen.getByLabelText('Demo record details').textContent).toContain(row.demo_account_id)
  expect(screen.getByLabelText('Demo record details').textContent).toContain('no resident action asserted')
})
it('does not hardcode counts or expose email/password fields', async () => {
  api.get.mockResolvedValue(result([row], { summary: { accounts: 2, documents: 1, appointments: 0, events: 4 } })); mount()
  expect(await screen.findByText(/Demo accounts: 2/)).toBeTruthy()
  expect(screen.queryByText(/Demo accounts: 357/)).toBeNull()
  expect(screen.queryByText(/@demo/)).toBeNull()
})
it('has empty, failure and retry states', async () => {
  api.get.mockRejectedValueOnce(new Error('Offline')).mockResolvedValueOnce(result()); mount()
  expect(await screen.findByRole('alert')).toBeTruthy()
  fireEvent.click(screen.getByText('Retry'))
  expect(await screen.findByText('No demo records found.')).toBeTruthy()
})
it('loads paginated activity and refuses stale previous-view responses', async () => {
  let oldResolve
  api.get.mockImplementationOnce(() => new Promise(resolve => { oldResolve = resolve })).mockResolvedValue(result([{ ...row, event_id: 'e1', action: 'appointment_simulated' }], { total: 1428, pages: 58 }))
  mount(); fireEvent.click(screen.getByRole('button', { name: 'Activity Logs' }))
  expect(await screen.findByText('appointment_simulated')).toBeTruthy()
  oldResolve(result([{ ...row, display_name: 'Stale wrong view' }]))
  await waitFor(() => expect(screen.queryByText('Stale wrong view')).toBeNull())
  fireEvent.click(screen.getByText('Next'))
  await waitFor(() => expect(api.get.mock.calls.at(-1)[1].params).toMatchObject({ page: 2, view: 'activity' }))
})
it('switches tabs, searches, and clears selected details', async () => {
  api.get.mockResolvedValue(result([row])); mount()
  await screen.findByText(row.display_name)
  fireEvent.click(screen.getByText('View details'))
  fireEvent.click(screen.getByRole('button', { name: 'Document Requests' }))
  await waitFor(() => expect(api.get.mock.calls.at(-1)[1].params.view).toBe('documents'))
  expect(screen.queryByLabelText('Demo record details')).toBeNull()
  fireEvent.click(screen.getByRole('button', { name: 'Appointments' }))
  await waitFor(() => expect(api.get.mock.calls.at(-1)[1].params.view).toBe('appointments'))
  fireEvent.change(screen.getByLabelText('Search demo accounts'), { target: { value: '001' } })
  await waitFor(() => expect(api.get.mock.calls.at(-1)[1].params).toMatchObject({ q: '001', page: 1 }))
})
