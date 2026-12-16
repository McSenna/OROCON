import { render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, expect, it, vi } from 'vitest'
import Dashboard from './Dashboard.jsx'

const { api } = vi.hoisted(() => ({ api: { get: vi.fn() } }))
vi.mock('../api/axios.js', () => ({ default: api }))
vi.mock('../context/useAuth.jsx', () => ({ useAuth: () => ({ user: { name: 'Synthetic Administrator' } }) }))
vi.mock('recharts', () => {
  const Container = ({ children }) => <div>{children}</div>
  const Empty = () => null
  return { ResponsiveContainer: Container, AreaChart: Container, PieChart: Container, Pie: Container,
    Area: Empty, CartesianGrid: Empty, Cell: Empty, Tooltip: Empty, XAxis: Empty, YAxis: Empty }
})
const residents = Array.from({ length: 357 }, (_, i) => ({ id: i + 1, user_id: i + 1001, verification_status: 'verified' }))
const requests = residents.map((r, i) => ({ id: i + 2001, user_id: r.user_id, user_name: `Synthetic Resident ${i + 1}`,
  document_type: 'Barangay Certification', status: 'pending', created_at: '2026-11-20 09:00:00' }))
beforeEach(() => {
  api.get.mockReset()
  api.get.mockImplementation(async route => ({ data: { success: true, data: {
    '/documents': { requests }, '/residents': { residents }, '/appointments': { by_date: {} },
    '/complaints': { complaints: [] }, '/admin/announcements': { announcements: [] },
  }[route] } }))
})
it('renders actual dashboard counters from357 linked residents and requests', async () => {
  render(<MemoryRouter><Dashboard /></MemoryRouter>)
  await screen.findByText('357 verified')
  expect(within(screen.getByText('Total Residents').parentElement).getByText('357')).toBeTruthy()
  expect(within(screen.getAllByText('Document Requests')[0].parentElement).getByText('357')).toBeTruthy()
  expect(screen.getByText('Synthetic Resident 1')).toBeTruthy()
  expect(screen.queryByRole('alert')).toBeNull()
  expect(api.get.mock.calls.map(([route]) => route).sort()).toEqual(['/admin/announcements', '/appointments', '/complaints', '/documents', '/residents'])
})
it('displays a required API failure instead of asserting a successful populated dashboard', async () => {
  api.get.mockImplementation(async () => { throw new Error('Synthetic offline refusal') })
  render(<MemoryRouter><Dashboard /></MemoryRouter>)
  expect((await screen.findByRole('alert')).textContent).toContain('Could not load the document summary.')
  expect(screen.queryByText('357 verified')).toBeNull()
})
