import { act, fireEvent, render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, expect, it, vi } from 'vitest'
import ScheduledNotifications from './ScheduledNotifications.jsx'
import api from '../api/axios.js'

vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
const success = (data, message) => ({ data: { success: true, data, message } })
const rows = ['pending', 'sent', 'failed', 'cancelled'].map((status, i) => ({
  id: i + 1, type: i % 2 ? 'sms' : 'email', recipient: `synthetic-${status}@example.invalid`,
  template_type: 'synthetic_history', scheduled_for: '2020-01-01 10:00:00', status,
}))
const history = () => success({ notifications: rows, capabilities: { dispatch_available: false, record_creation_supported: true, edit_supported: false, cancel_supported: false } })
const deferred = () => { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no }); return { promise, resolve, reject } }
const mount = () => render(<MemoryRouter><ScheduledNotifications /></MemoryRouter>)
const fill = () => {
  fireEvent.change(screen.getByLabelText('Recipient'), { target: { value: 'synthetic@example.invalid' } })
  fireEvent.change(screen.getByLabelText('Subject'), { target: { value: 'Synthetic subject' } })
  fireEvent.change(screen.getByLabelText('Message'), { target: { value: 'Synthetic message' } })
  fireEvent.change(screen.getByLabelText('Date'), { target: { value: '2099-01-01' } })
  fireEvent.change(screen.getByLabelText('Time'), { target: { value: '10:00' } })
}
beforeEach(() => { api.get.mockReset(); api.post.mockReset(); api.get.mockImplementation(path => Promise.resolve(path === '/notifications/scheduled/email'
  ? success({ configuration_available:false, enrollment_available:false, states:null }) : history())) })

it('shows dispatch unavailable during loading and when old responses lack capability metadata', async () => {
  const request = deferred()
  api.get.mockReturnValue(request.promise)
  mount()
  expect(screen.getByText('Scheduled delivery unavailable')).toBeTruthy()
  expect(screen.getByText(/Loading saved schedule records/)).toBeTruthy()
  await act(async () => request.resolve(success({ notifications: rows })))
  expect(screen.getByText('Scheduled delivery unavailable')).toBeTruthy()
  expect(screen.getByRole('button', { name: 'Save schedule record' })).toBeTruthy()
  expect(api.post).not.toHaveBeenCalled()
})

it('preserves historical statuses and exposes only implemented copy actions', async () => {
  mount()
  expect(await screen.findByText('synthetic-sent@example.invalid')).toBeTruthy()
  for (const row of rows) {
    const tableRow = screen.getByText(row.recipient).closest('tr')
    expect(tableRow.textContent.toLowerCase()).toContain(row.status)
  }
  expect(screen.getByText(/Editing and cancellation are unavailable/)).toBeTruthy()
  expect(screen.queryByText(/You can edit or cancel|Create and manage|before it is sent/)).toBeNull()
  fireEvent.click(screen.getByRole('button', { name: 'More actions for notification 1' }))
  const menu = screen.getByRole('menu')
  expect(within(menu).getAllByRole('menuitem').map((item) => item.textContent)).toEqual(['Copy recipient', 'Copy schedule info'])
  expect(api.post).not.toHaveBeenCalled()
})

it('confirms record storage without repeating a legacy delivery promise', async () => {
  api.post.mockResolvedValue(success({ id: 101, status: 'pending' }, 'Notification scheduled.'))
  mount()
  await screen.findByText('synthetic-pending@example.invalid')
  fill()
  fireEvent.click(screen.getByRole('button', { name: 'Save schedule record' }))
  expect(await screen.findByText(/Schedule record saved\./)).toBeTruthy()
  expect(screen.queryByText('Notification scheduled.')).toBeNull()
  expect(screen.getByLabelText('Message').value).toBe('')
  expect(api.post).toHaveBeenCalledExactlyOnceWith('/notifications/schedule', {
    type: 'email', recipient: 'synthetic@example.invalid', subject: 'Synthetic subject', message: 'Synthetic message', scheduled_for: '2099-01-01T10:00',
  })
  expect(api.get.mock.calls.every(([path]) => ['/notifications/scheduled','/notifications/scheduled/email'].includes(path))).toBe(true)
})

it('blocks duplicate form submissions while a record is being saved', async () => {
  const request = deferred()
  api.post.mockReturnValue(request.promise)
  mount()
  await screen.findByText('synthetic-pending@example.invalid')
  fill()
  const form = screen.getByRole('button', { name: 'Save schedule record' }).closest('form')
  fireEvent.submit(form)
  fireEvent.submit(form)
  expect(api.post).toHaveBeenCalledTimes(1)
  await act(async () => request.resolve(success({ id: 101, status: 'pending' })))
})

it('shows history errors with refresh recovery and retains the unavailable warning', async () => {
  api.get.mockRejectedValueOnce(new Error('History unavailable.'))
  mount()
  expect(await screen.findByText('History unavailable.')).toBeTruthy()
  expect(screen.getByText('Scheduled delivery unavailable')).toBeTruthy()
  fireEvent.click(screen.getByRole('button', { name: 'Refresh' }))
  expect(await screen.findByText('synthetic-sent@example.invalid')).toBeTruthy()
  expect(screen.queryByText('History unavailable.')).toBeNull()
})

it.each([401, 403])('shows authorization failure %s without loading resident data or dispatching', async (status) => {
  api.get.mockRejectedValue({ response: { status, data: { message: 'Administrator access required.' } } })
  mount()
  expect(await screen.findByText('Administrator access required.')).toBeTruthy()
  expect(api.get).toHaveBeenCalledExactlyOnceWith('/notifications/scheduled')
  expect(api.post).not.toHaveBeenCalled()
})

it('retains the form and shows a failed-save error without a success claim', async () => {
  api.post.mockRejectedValue({ response: { status: 500, data: { message: 'Could not save record.' } } })
  mount()
  await screen.findByText('synthetic-pending@example.invalid')
  fill()
  fireEvent.click(screen.getByRole('button', { name: 'Save schedule record' }))
  expect(await screen.findByText('Could not save record.')).toBeTruthy()
  expect(screen.getByLabelText('Message').value).toBe('Synthetic message')
  expect(screen.queryByText(/Schedule record saved\./)).toBeNull()
})
