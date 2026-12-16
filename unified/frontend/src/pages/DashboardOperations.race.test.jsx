import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import DashboardOperations from './DashboardOperations.jsx'
import DashboardNotices from './DashboardNotices.jsx'
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn() } }))
import api from '../api/axios.js'
const ok = data => ({ data: { success: true, data } })
function show(component = <DashboardOperations />) { return render(<MemoryRouter>{component}</MemoryRouter>) }
beforeEach(() => { vi.useFakeTimers({ toFake: ['Date'] }); vi.setSystemTime(new Date('2026-12-08T18:00:00Z')) })
afterEach(() => vi.useRealTimers())

it('restores documents and Manila-day appointments without treating the previews as totals or enabling document actions', async () => {
  api.get.mockImplementation(route => Promise.resolve(ok(route.includes('documents')
    ? { requests: [{ id: 42, resident_name: 'Fixture Resident', document_type: 'Barangay Certification', status: 'pending', document_actions_available: false }] }
    : { by_date: { '2026-12-08': [{ id: 4, user_name: 'Yesterday Fixture' }], '2026-12-09': [{ id: 5, user_name: 'Today Fixture', reason: 'Fixture appointment', start_time: '09:00:00', status: 'approved' }] } })))
  show()
  await screen.findByText('Fixture Resident'); await screen.findByText('Today Fixture')
  expect(screen.queryByText('Yesterday Fixture')).toBeNull()
  expect(api.get.mock.calls.find(([route]) => route.includes('documents'))[1].params).toEqual({ status: 'all', page: 1, per_page: 5 })
  expect(screen.getByRole('link', { name: 'View all document requests' }).getAttribute('href')).toBe('/documents')
  expect(screen.queryByRole('button', { name: /approve|release|payment/i })).toBeNull()
})
it('handles the existing PHP empty by_date array as a genuinely empty schedule', async () => {
  api.get.mockImplementation(route => Promise.resolve(ok(route.includes('documents') ? { requests: [] } : { by_date: [] })))
  show(); await screen.findByText('No appointments scheduled for today.'); await screen.findByText('No document requests recorded.')
})
it('reports independent read failures without claiming no records or hiding a successful panel', async () => {
  api.get.mockImplementation(route => route.includes('documents') ? Promise.reject({ response: { status: 503 } }) : Promise.resolve(ok({ by_date: {} })))
  show(); await screen.findByText('Recent document requests unavailable.'); await screen.findByText('No appointments scheduled for today.')
  expect(screen.queryByText('No document requests recorded.')).toBeNull(); expect(api.get).toHaveBeenCalledTimes(2)
})
it('rejects incomplete response contracts rather than inferring an empty dashboard', async () => {
  api.get.mockResolvedValue(ok({}))
  show(); await screen.findByText('Recent document requests unavailable.'); await screen.findByText("Today's appointments unavailable.")
  expect(screen.queryByText('No appointments scheduled for today.')).toBeNull()
})
it('aborts both operational requests when navigation unmounts the dashboard', async () => {
  api.get.mockImplementation(() => new Promise(() => {}))
  const view = show(); await waitFor(() => expect(api.get).toHaveBeenCalledTimes(2))
  const signals = api.get.mock.calls.map(([, options]) => options.signal); view.unmount()
  expect(signals.every(signal => signal.aborted)).toBe(true)
})
it('preserves the original dashboard rule showing only the latest active announcements', async () => {
  api.get.mockResolvedValue(ok({ announcements: [
    { id: 1, title: 'Old active fixture', is_active: 1, created_at: '2026-01-01' },
    { id: 2, title: 'Inactive fixture', is_active: 0, created_at: '2026-12-09' },
    { id: 3, title: 'Newest fixture', is_active: 1, created_at: '2026-12-09' },
  ] }))
  show(<DashboardNotices />); await screen.findByText('Newest fixture')
  expect(screen.queryByText('Inactive fixture')).toBeNull()
  expect(screen.getAllByRole('heading', { level: 3 }).map(h => h.textContent)).toEqual(['Newest fixture', 'Old active fixture'])
})
