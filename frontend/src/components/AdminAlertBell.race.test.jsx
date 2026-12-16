import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, useLocation } from 'react-router-dom'
import { beforeEach, expect, it, vi } from 'vitest'
import AdminAlertBell from './AdminAlertBell.jsx'
import Navbar from './Navbar.jsx'
import Sidebar from './Sidebar.jsx'
import api from '../api/axios.js'

vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('../context/useAuth.jsx', () => ({ useAuth: () => ({ user: { id: 1, role: 'admin', name: 'Synthetic Admin' }, clearAuthenticatedUser: vi.fn() }) }))
const success = data => ({ data: { success: true, data } })
const destinations = { appointment: '/appointments', document: '/documents', complaint: '/complaints', verification: '/verification-queue' }
const snapshot = 'a'.repeat(64)
const alert = (type = 'appointment', read = false) => ({ type, id: 1, title: `New ${type} request`, message: 'Submission #1 — open the module to check its current status.', destination: destinations[type], created_at: '2026-01-01 01:00:00', age_seconds: 120, read })
const feed = (alerts = [], count = alerts.filter(item => !item.read).length) => success({ alerts, unread_count: count, snapshot })
const deferred = () => { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no }); return { promise, resolve, reject } }
function Route() { const path = useLocation(); return <output data-testid="path">{path.pathname}</output> }
const mount = (children = <AdminAlertBell />) => render(<MemoryRouter initialEntries={['/dashboard']}>{children}<Route /></MemoryRouter>)
const open = () => fireEvent.click(screen.getByRole('button', { name: /^Notifications,/ }))
beforeEach(() => { api.get.mockReset(); api.post.mockReset(); api.get.mockResolvedValue(feed()); api.post.mockResolvedValue(success({})) })

it('replaces Navbar redirect/static dot with a real bell and keeps delivery monitoring in the sidebar', async () => {
  mount(<><Navbar onMenu={vi.fn()} /><Sidebar open={false} onClose={vi.fn()} /></>)
  await screen.findByRole('button', { name: 'Notifications, 0 unread' })
  open()
  expect(screen.getByRole('dialog', { name: 'Administrative notifications' })).toBeTruthy()
  expect(screen.getByTestId('path').textContent).toBe('/dashboard')
  expect(screen.getByRole('link', { name: 'Notifications', exact: true }).getAttribute('href')).toBe('/notifications')
  expect(screen.queryByText('View all alerts')).toBeNull()
})

it('toggles the bell, closes on outside pointer and Escape, and returns keyboard focus', async () => {
  mount()
  await screen.findByRole('button', { name: 'Notifications, 0 unread' })
  open(); open()
  expect(screen.queryByRole('dialog')).toBeNull()
  open(); fireEvent.pointerDown(document.body)
  expect(screen.queryByRole('dialog')).toBeNull()
  open(); fireEvent.keyDown(document, { key: 'Escape' })
  expect(screen.queryByRole('dialog')).toBeNull()
  expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Notifications, 0 unread' }))
})

it('shows loading then genuine zero-alert state with no badge or mark-all action', async () => {
  const request = deferred(); api.get.mockReturnValue(request.promise)
  mount(); open()
  expect(screen.getByText('Loading alerts…')).toBeTruthy()
  expect(screen.getByRole('button', { name: 'Notifications, unread count unavailable' }).querySelector('span')).toBeNull()
  await act(async () => request.resolve(feed()))
  expect(screen.getByText('You’re all caught up')).toBeTruthy()
  expect(screen.queryByRole('button', { name: 'Mark all as read' })).toBeNull()
})

it('shows the actual count independently of the 30-item window and safe relative timestamp', async () => {
  api.get.mockResolvedValue(feed([alert()], 134))
  mount(); await screen.findByRole('button', { name: 'Notifications, 134 unread' }); open()
  expect(screen.getByText('134')).toBeTruthy()
  expect(screen.getByText('134 unread alerts')).toBeTruthy()
  expect(screen.getByText('2 min ago · Unread')).toBeTruthy()
})

for (const type of Object.keys(destinations)) {
  it(`marks ${type} read before navigating to its real existing module`, async () => {
    api.get.mockResolvedValue(feed([alert(type)]))
    const request = deferred(); api.post.mockReturnValue(request.promise)
    mount(); await screen.findByRole('button', { name: 'Notifications, 1 unread' }); open()
    fireEvent.click(screen.getByRole('button', { name: new RegExp(`New ${type} request`) }))
    expect(screen.getByTestId('path').textContent).toBe('/dashboard')
    expect(api.post).toHaveBeenCalledExactlyOnceWith('/admin/alerts/read', { type, id: 1 }, { signal: expect.any(AbortSignal) })
    api.get.mockResolvedValue(feed([alert(type, true)]))
    await act(async () => request.resolve(success({})))
    await screen.findByRole('button', { name: 'Notifications, 0 unread' })
    expect(screen.getByTestId('path').textContent).toBe(destinations[type])
    expect(screen.queryByRole('dialog')).toBeNull()
    open()
    expect(screen.getByText('2 min ago · Read')).toBeTruthy()
  })
}

it('persists mark-all through the backend, sends only its opaque snapshot token, and suppresses duplicate clicks', async () => {
  api.get.mockResolvedValue(feed([alert(), alert('document')], 2))
  const request = deferred(); api.post.mockReturnValue(request.promise)
  mount(); await screen.findByRole('button', { name: 'Notifications, 2 unread' }); open()
  const button = screen.getByRole('button', { name: 'Mark all as read' })
  fireEvent.click(button); fireEvent.click(button)
  expect(api.post).toHaveBeenCalledExactlyOnceWith('/admin/alerts/read', { all: true, snapshot }, { signal: expect.any(AbortSignal) })
  api.get.mockResolvedValue(feed([alert('appointment', true), alert('document', true)]))
  await act(async () => request.resolve(success({})))
  await screen.findByRole('button', { name: 'Notifications, 0 unread' })
  expect(screen.queryByRole('button', { name: 'Mark all as read' })).toBeNull()
})

it('reloads read status on remount instead of resetting to local unread', async () => {
  api.get.mockResolvedValue(feed([alert('document', true)], 0))
  const view = mount(); await screen.findByRole('button', { name: 'Notifications, 0 unread' }); view.unmount()
  mount(); await screen.findByRole('button', { name: 'Notifications, 0 unread' }); open()
  expect(screen.getByText('2 min ago · Read')).toBeTruthy()
  expect(api.post).not.toHaveBeenCalled()
})

it('does not navigate or claim a successful read after a failed POST', async () => {
  api.get.mockResolvedValue(feed([alert()]))
  api.post.mockRejectedValue(new Error('synthetic failure'))
  mount(); await screen.findByRole('button', { name: 'Notifications, 1 unread' }); open()
  fireEvent.click(screen.getByRole('button', { name: /New appointment request/ }))
  expect(await screen.findByRole('alert')).toBeTruthy()
  expect(screen.getByTestId('path').textContent).toBe('/dashboard')
  expect(screen.queryByRole('button', { name: 'Notifications, 1 unread' })).toBeNull()
})

it('shows a safe error for expired sessions without logging response bodies', async () => {
  api.get.mockRejectedValue({ response: { status: 401, data: { secret: 'NEVER_DISPLAY' } } })
  mount(); open()
  expect(await screen.findByRole('alert')).toBeTruthy()
  expect(screen.queryByText(/NEVER_DISPLAY/)).toBeNull()
  api.get.mockResolvedValue(feed())
  fireEvent.click(screen.getByRole('button', { name: 'Refresh alerts' }))
  expect(await screen.findByText('You’re all caught up')).toBeTruthy()
})

it('rejects arbitrary destinations and duplicate/malformed feed items', async () => {
  api.get.mockResolvedValue(feed([{ ...alert(), destination: 'https://evil.invalid' }]))
  mount(); open()
  expect(await screen.findByRole('alert')).toBeTruthy()
  expect(screen.queryByText('New appointment request')).toBeNull()
  api.get.mockResolvedValue(feed([alert(), alert()]))
  fireEvent.click(screen.getByRole('button', { name: 'Refresh alerts' }))
  await waitFor(() => expect(api.get).toHaveBeenCalledTimes(2))
  expect(screen.getByRole('alert')).toBeTruthy()
  expect(screen.getByTestId('path').textContent).toBe('/dashboard')
})

it('supports keyboard traversal with bounded responsive layout and wrapping text', async () => {
  api.get.mockResolvedValue(feed([alert()]))
  mount(); await screen.findByRole('button', { name: 'Notifications, 1 unread' }); open()
  const dialog = screen.getByRole('dialog')
  expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Close notifications' }))
  fireEvent.keyDown(dialog, { key: 'ArrowDown' })
  expect(document.activeElement).toBe(screen.getByRole('button', { name: /New appointment request/ }))
  fireEvent.keyDown(dialog, { key: 'End' })
  expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Mark all as read' }))
  fireEvent.keyDown(dialog, { key: 'Home' })
  expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Close notifications' }))
  expect(dialog.className).toContain('left-3 right-3')
  expect(dialog.className).toContain('sm:w-96')
  expect(screen.getByText('New appointment request').className).toContain('break-words')
})

it('uses one non-overlapping polling loop and cancels it on unmount', async () => {
  vi.useFakeTimers()
  try {
    const request = deferred(); api.get.mockReturnValue(request.promise)
    const view = mount()
    expect(api.get).toHaveBeenCalledTimes(1)
    await act(async () => vi.advanceTimersByTime(90000))
    expect(api.get).toHaveBeenCalledTimes(1)
    await act(async () => request.resolve(feed()))
    api.get.mockResolvedValue(feed())
    await act(async () => vi.advanceTimersByTime(45000))
    expect(api.get).toHaveBeenCalledTimes(2)
    const signal = api.get.mock.calls[1][1].signal
    view.unmount()
    expect(signal.aborted).toBe(true)
    await act(async () => vi.advanceTimersByTime(90000))
    expect(api.get).toHaveBeenCalledTimes(2)
  } finally { vi.useRealTimers() }
})

it('ignores a fetch that finishes after unmount', async () => {
  const request = deferred(); api.get.mockReturnValue(request.promise)
  const view = mount()
  const signal = api.get.mock.calls[0][1].signal
  view.unmount()
  await act(async () => request.resolve(feed([alert()], 123)))
  expect(signal.aborted).toBe(true)
  expect(screen.queryByText('123')).toBeNull()
})
