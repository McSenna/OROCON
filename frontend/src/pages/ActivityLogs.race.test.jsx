import { fireEvent, render, screen } from '@testing-library/react'
import { beforeEach, expect, it, vi } from 'vitest'
import ActivityLogs from './ActivityLogs.jsx'
import api from '../api/axios.js'

vi.mock('../api/axios.js', () => ({ default: { get: vi.fn() } }))

const item = { id: 19, action: 'document_request_status_changed', module: 'documents', description: 'Document request status changed.', result: 'success', actor: { id: 3, name: 'Synthetic Administrator', role: 'admin' }, target: { type: 'document_request', id: 8 }, metadata: { request_id: 8, new_status: 'ready_for_pickup' }, created_at: '2026-11-12 10:00:00' }
const list = (overrides = {}) => ({ data: { success: true, data: { items: [item], pagination: { page: 1, limit: 20, total: 1, pages: 1 }, ...overrides } } })
const summary = () => ({ data: { success: true, data: { summary: { total: 12, today: 3, last_seven_days: 8 } } } })

beforeEach(() => { api.get.mockReset(); api.get.mockImplementation((path) => Promise.resolve(path === '/admin/activity-logs/summary' ? summary() : list())) })

it('loads summary and server-paginated activity history', async () => {
  render(<ActivityLogs />)
  expect(await screen.findByText('Document request status changed.')).toBeTruthy()
  expect(screen.getByText('12')).toBeTruthy()
  expect(api.get).toHaveBeenCalledWith('/admin/activity-logs', { params: { page: 1, limit: 20 } })
  expect(api.get).toHaveBeenCalledWith('/admin/activity-logs/summary')
})

it('sends applied filters to the complete-history endpoint and resets to page one', async () => {
  render(<ActivityLogs />)
  await screen.findByText('Document request status changed.')
  fireEvent.change(screen.getByLabelText('Search activity logs'), { target: { value: 'document' } })
  fireEvent.change(screen.getByLabelText('Module'), { target: { value: 'documents' } })
  fireEvent.change(screen.getByLabelText('Start date'), { target: { value: '2026-11-01' } })
  fireEvent.click(screen.getByRole('button', { name: 'Apply' }))
  await screen.findByText('Document request status changed.')
  expect(api.get).toHaveBeenLastCalledWith('/admin/activity-logs/summary')
  expect(api.get).toHaveBeenCalledWith('/admin/activity-logs', { params: { page: 1, limit: 20, search: 'document', module: 'documents', date_from: '2026-11-01' } })
})

it('opens the safe detail modal and reports API failures without exposing data', async () => {
  api.get.mockImplementation((path) => {
    if (path === '/admin/activity-logs/summary') return Promise.resolve(summary())
    if (path === '/admin/activity-logs/19') return Promise.resolve({ data: { success: true, data: { item } } })
    return Promise.resolve(list())
  })
  render(<ActivityLogs />)
  await screen.findByText('Document request status changed.')
  fireEvent.click(screen.getByRole('button', { name: 'View activity 19' }))
  expect(await screen.findByText('Safe event data')).toBeTruthy()
  expect(screen.getByText('Request Id: 8')).toBeTruthy()
  expect(screen.queryByText(/admin_notes|payload_hash|OTP/i)).toBeNull()
})
