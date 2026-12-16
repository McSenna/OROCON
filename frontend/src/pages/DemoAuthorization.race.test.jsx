import { render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { beforeEach, expect, it, vi } from 'vitest'
import ProtectedRoute from '../components/ProtectedRoute.jsx'
import DemoAccounts from './DemoAccounts.jsx'
import { SIDEBAR_SECTIONS } from '../constants/sidebarSections.js'

const { auth, api } = vi.hoisted(() => ({ auth: { user: null, loading: false }, api: { get: vi.fn() } }))
vi.mock('../context/useAuth.jsx', () => ({ useAuth: () => auth }))
vi.mock('../api/axios.js', () => ({ default: api }))

beforeEach(() => {
  auth.user = null
  auth.loading = false
  api.get.mockReset()
  api.get.mockResolvedValue({ data: { success: true, data: { batches: [], items: [], total: 0, pages: 0, page: 1, summary: null } } })
})

const mount = () => render(<MemoryRouter initialEntries={['/demo-accounts']}><Routes>
  <Route path="/login" element={<p>Sign in required</p>} />
  <Route element={<ProtectedRoute />}><Route path="/demo-accounts" element={<DemoAccounts />} /></Route>
</Routes></MemoryRouter>)

for (const role of [null, 'resident']) {
  it(`does not fetch DEMO data for ${role || 'missing'} authority`, async () => {
    auth.user = role ? { id: 2, role } : null
    mount()
    expect(await screen.findByText('Sign in required')).toBeTruthy()
    expect(api.get).not.toHaveBeenCalled()
  })
}

it('waits for authentication resolution before fetching', () => {
  auth.loading = true
  mount()
  expect(api.get).not.toHaveBeenCalled()
  expect(screen.queryByRole('heading', { name: 'DEMO Linked Accounts' })).toBeNull()
})

it('uses only the read endpoint for an administrator and labels the navigation DEMO', async () => {
  auth.user = { id: 1, role: 'admin' }
  mount()
  expect(await screen.findByText('No demo records found.')).toBeTruthy()
  expect(api.get).toHaveBeenCalledTimes(1)
  expect(api.get.mock.calls[0][0]).toBe('/admin/demo-batches')
  expect(screen.getByText(/Login is disabled/)).toBeTruthy()
  const links = SIDEBAR_SECTIONS.flatMap(section => section.items).filter(item => item.to === '/demo-accounts')
  expect(links).toHaveLength(1)
  expect(links[0].label).toBe('DEMO Linked Accounts')
})
