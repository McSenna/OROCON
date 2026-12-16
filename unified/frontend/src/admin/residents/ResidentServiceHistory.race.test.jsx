import { beforeEach, expect, it, vi } from 'vitest'
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import ResidentServiceHistory from './ResidentServiceHistory.jsx'
import api from '../../api/axios.js'
vi.mock('../../api/axios.js', () => ({ default: { get: vi.fn() } }))
const fixture = (id = 10) => ({ data: { success: true, data: { contract: 'resident-service-history.v1', snapshot_consistent: true,
  profile: { id, verification_status: 'verified', account_verification_status: 'verified', registration_date: '2026-01-01 00:00:00' },
  summary: { total_transactions: 3, most_recent: { reference: 'DOC-00000001', submitted_at: '2026-12-03 00:00:00' }, services: { appointments: { total: 1, statuses: { approved: 1 } }, documents: { total: 1, statuses: { released: 1 } }, complaints: { total: 1, statuses: { resolved: 1 } } } },
  transactions: [{ service: 'documents', transaction_id: 1, reference: 'DOC-00000001', document_type: 'Barangay Certification', status: 'released', submitted_at: '2026-12-03 00:00:00', completed_at: null }],
  pagination: { page: 1, pages: 2, total: 26 } } } })
beforeEach(() => { api.get.mockReset(); api.get.mockResolvedValue(fixture()) })
it('loads only on action and presents lifetime counts, real status, and an individual summary', async () => {
  render(<ResidentServiceHistory residentId={10} />)
  expect(api.get).not.toHaveBeenCalled(); fireEvent.click(screen.getByRole('button', { name: 'Load service history' }))
  await screen.findByText('Barangay Certification')
  expect(api.get.mock.calls[0][1].params).toMatchObject({ resident_id: 10, page: 1, from: '', through: '' })
  expect(screen.getByText(/All recorded service transactions/).textContent).toContain('3')
  fireEvent.click(screen.getByRole('button', { name: 'View DOC-00000001' }))
  expect(screen.getByRole('dialog').textContent).toContain('Not recorded')
})
it('sends actual filters, resets pages and preserves lifetime labels', async () => {
  render(<ResidentServiceHistory residentId={10} />); fireEvent.click(screen.getByText('Load service history')); await screen.findByText('Barangay Certification')
  fireEvent.click(screen.getByText('Next service records')); await waitFor(() => expect(api.get.mock.calls.at(-1)[1].params.page).toBe(2))
  fireEvent.change(screen.getByLabelText('Service type'), { target: { value: 'complaints' } })
  await waitFor(() => expect(api.get.mock.calls.at(-1)[1].params).toMatchObject({ service: 'complaints', page: 1 }))
  fireEvent.change(screen.getByLabelText('Current status'), { target: { value: 'closed' } })
  await waitFor(() => expect(api.get.mock.calls.at(-1)[1].params.status).toBe('closed'))
})
it('aborts a retired resident response and does not keep its dialog', async () => {
  let finish; api.get.mockImplementationOnce(() => new Promise(resolve => { finish = resolve }))
  const view = render(<ResidentServiceHistory residentId={10} />); fireEvent.click(screen.getByText('Load service history'))
  const signal = api.get.mock.calls[0][1].signal; view.rerender(<ResidentServiceHistory residentId={11} />)
  await act(async () => finish(fixture(10))); expect(signal.aborted).toBe(true); expect(screen.queryByText('Barangay Certification')).toBeNull()
  expect(screen.getByText('Load service history')).toBeTruthy()
})
it('rejects a mismatched resident response and never infers zero counts from failure', async () => {
  api.get.mockResolvedValue(fixture(11)); render(<ResidentServiceHistory residentId={10} />); fireEvent.click(screen.getByText('Load service history'))
  expect((await screen.findByRole('alert')).textContent).toContain('No zero counts inferred')
  expect(screen.queryByText('All recorded service transactions:')).toBeNull()
})
