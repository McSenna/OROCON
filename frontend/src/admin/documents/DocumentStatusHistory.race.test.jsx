import { act, fireEvent, render, screen, within } from '@testing-library/react'
import { beforeEach, expect, it, vi } from 'vitest'
import DocumentDetailModal from './DocumentDetailModal.jsx'
import api from '../../api/axios.js'

vi.mock('../../api/axios.js', () => ({ default: { get: vi.fn() } }))
const history = (id, events = [
  { id: '11', previous_status: null, status: 'pending', created_at: '2026-01-01 09:00:00' },
  { id: '12', previous_status: 'pending', status: 'in_progress', created_at: '2026-01-02 09:00:00' },
  { id: '13', previous_status: 'in_progress', status: 'approved', created_at: '2026-01-02 09:00:00' },
], extra = {}) => ({ data: { success: true, data: { request_id: id, current_status: 'approved', history: events, history_matches_current_status: true, ...extra } } })
const props = (id) => ({ open: true, request: { id, status: 'pending', document_type: 'Barangay Certification', purpose: `Synthetic purpose ${id}` }, onClose: vi.fn(), onAction: vi.fn() })
const deferred = () => { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no }); return { promise, resolve, reject } }
beforeEach(() => { api.get.mockReset(); api.get.mockResolvedValue(history(10)) })

it('displays persisted events oldest first with canonical labels and the fresh current status', async () => {
  const request = deferred()
  api.get.mockReturnValue(request.promise)
  render(<DocumentDetailModal {...props(10)} />)
  expect(screen.getByText('Loading status history…')).toBeTruthy()
  await act(async () => request.resolve(history(10)))
  const section = screen.getByRole('region', { name: 'Document status history' })
  const events = within(section).getAllByRole('listitem')
  expect(events.map((item) => item.textContent.toLowerCase())).toEqual([
    expect.stringContaining('pending'), expect.stringContaining('in progress'), expect.stringContaining('approved'),
  ])
  expect(screen.getAllByText('approved').length).toBe(2)
  expect(api.get.mock.calls[0][0]).toBe('/admin/documents/history')
  expect(api.get.mock.calls[0][1].params).toEqual({ request_id: 10 })
})

it('shows empty history without fabricating an event, retaining actual current status', async () => {
  api.get.mockResolvedValue(history(10, [], { current_status: 'released', history_matches_current_status: false }))
  render(<DocumentDetailModal {...props(10)} />)
  expect(await screen.findByText('No recorded status history is available for this request.')).toBeTruthy()
  expect(screen.queryAllByRole('listitem')).toHaveLength(0)
  expect(screen.getByText('Released')).toBeTruthy()
  expect(screen.getByRole('button', { name: 'Approve', exact: true }).disabled).toBe(true)
  expect(screen.getByRole('button', { name: 'Reject', exact: true }).disabled).toBe(true)
})

it('shows incomplete history honestly and never renders private fields', async () => {
  api.get.mockResolvedValue(history(10, [{ id: '1', status: 'pending', created_at: '2026-01-01 09:00:00', admin_notes: 'PRIVATE SENTINEL' }], { current_status: 'released', history_matches_current_status: false, metadata_json: 'PRIVATE SENTINEL' }))
  render(<DocumentDetailModal {...props(10)} />)
  expect(await screen.findByText(/Some status changes may not have been recorded/)).toBeTruthy()
  expect(screen.queryByText(/PRIVATE SENTINEL/)).toBeNull()
})

it.each([403, 404, 503])('offers retry after history failure %s', async (status) => {
  api.get.mockRejectedValueOnce({ response: { status, data: { message: 'Could not load this history.' } } })
  render(<DocumentDetailModal {...props(10)} />)
  expect(await screen.findByText('Could not load this history.')).toBeTruthy()
  fireEvent.click(screen.getByRole('button', { name: 'Retry status history' }))
  expect(await screen.findByRole('list')).toBeTruthy()
})

it.each(['success', 'failure'])('ignores stale history %s after changing request', async (outcome) => {
  const old = deferred()
  api.get.mockReturnValueOnce(old.promise).mockResolvedValue(history(20, [], { current_status: 'released' }))
  const view = render(<DocumentDetailModal {...props(10)} />)
  const signal = api.get.mock.calls[0][1].signal
  view.rerender(<DocumentDetailModal {...props(20)} />)
  await screen.findByText('No recorded status history is available for this request.')
  expect(signal.aborted).toBe(true)
  await act(async () => outcome === 'success' ? old.resolve(history(10)) : old.reject(new Error('Stale request failed.')))
  expect(screen.queryByRole('list')).toBeNull()
  expect(screen.queryByText('Stale request failed.')).toBeNull()
  expect(screen.getByText('Released')).toBeTruthy()
})

it('rejects a mismatched request payload and ignores completion after close', async () => {
  api.get.mockResolvedValueOnce(history(20))
  const view = render(<DocumentDetailModal {...props(10)} />)
  expect(await screen.findByText('Could not load status history for this request.')).toBeTruthy()
  const old = deferred()
  api.get.mockReturnValueOnce(old.promise)
  fireEvent.click(screen.getByRole('button', { name: 'Retry status history' }))
  view.rerender(<DocumentDetailModal {...props(10)} open={false} />)
  await act(async () => old.resolve(history(10)))
  expect(screen.queryByText('Request Details')).toBeNull()
})
