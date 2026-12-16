import { fireEvent, render, screen } from '@testing-library/react'
import { beforeEach, expect, it, vi } from 'vitest'
import Router from './Router.jsx'
import { Outlet } from 'react-router-dom'
import api from '../api/axios.js'

const { auth } = vi.hoisted(() => ({ auth: { user: null, loading: false, setAuthenticatedUser: vi.fn(), clearAuthenticatedUser: vi.fn() } }))
vi.mock('../context/useAuth.jsx', () => ({ useAuth: () => auth }))
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('../components/Layout.jsx', () => ({ default: () => <div data-testid="protected-admin-layout"><Outlet /></div> }))
vi.mock('../pages/Dashboard.jsx', () => ({ default: () => <h1>Existing protected dashboard</h1> }))
beforeEach(() => {
  auth.user = null; auth.loading = false
  auth.setAuthenticatedUser.mockReset()
  api.get.mockReset(); api.post.mockReset()
  api.get.mockResolvedValue({ data: { success: true, data: { announcements: [] } } })
  window.history.replaceState({}, '', '/')
})

it('makes / public while authentication is unresolved or unavailable', async () => {
  auth.loading = true
  render(<Router />)
  expect(screen.getByRole('heading', { level: 1, name: 'OroConnect' })).toBeTruthy()
  expect(await screen.findByText('No public announcements right now.')).toBeTruthy()
  expect(screen.queryByTestId('protected-admin-layout')).toBeNull()
})

it('keeps the public homepage available to signed-in administrators', () => {
  auth.user = { id: 1, role: 'admin' }
  render(<Router />)
  expect(screen.getByRole('heading', { level: 1, name: 'OroConnect' })).toBeTruthy()
})

it('opens the real existing login and preserves its two-factor submission flow', async () => {
  render(<Router />)
  fireEvent.click(screen.getByRole('link', { name: 'Admin Login', exact: true }))
  expect(screen.getByRole('heading', { name: 'OroConnect Admin' })).toBeTruthy()
  api.post.mockResolvedValue({ data: { success: true, data: { otp_required: true, user_id: 1, masked_email: 's*****n@example.invalid' } } })
  fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'synthetic-admin@example.invalid' } })
  fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'Synthetic-password-not-real' } })
  fireEvent.submit(screen.getByLabelText('Email').closest('form'))
  expect(await screen.findByRole('heading', { name: 'Verification required' })).toBeTruthy()
  expect(api.post).toHaveBeenCalledExactlyOnceWith('/login', { email: 'synthetic-admin@example.invalid', password: 'Synthetic-password-not-real' })
  expect(auth.setAuthenticatedUser).not.toHaveBeenCalled()
})

for (const role of [null, 'resident']) {
  it(`keeps /dashboard protected from ${role || 'unauthenticated'} visitors`, () => {
    window.history.replaceState({}, '', '/dashboard')
    auth.user = role ? { id: 2, role } : null
    render(<Router />)
    expect(screen.getByRole('heading', { name: 'OroConnect Admin' })).toBeTruthy()
    expect(screen.queryByText('Existing protected dashboard')).toBeNull()
    expect(api.get).not.toHaveBeenCalled()
  })
}

it('keeps the administrator dashboard nested behind the existing guard', () => {
  auth.user = { id: 1, role: 'admin' }
  window.history.replaceState({}, '', '/dashboard')
  render(<Router />)
  expect(screen.getByRole('heading', { name: 'Existing protected dashboard' })).toBeTruthy()
  expect(screen.getByTestId('protected-admin-layout')).toBeTruthy()
  expect(api.get).not.toHaveBeenCalled()
})

it('navigates download CTAs to the real public information page', () => {
  render(<Router />)
  fireEvent.click(screen.getAllByRole('link', { name: 'Get the Android App' })[1])
  expect(screen.getByRole('heading', { name: 'Download availability pending' })).toBeTruthy()
  expect(window.location.pathname).toBe('/download')
  expect(screen.queryByTestId('protected-admin-layout')).toBeNull()
})
