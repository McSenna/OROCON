import { render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, expect, it, vi } from 'vitest'
import Dashboard from './Dashboard.jsx'
import { analyticsFixture } from '../test/analyticsFixture.js'

const { api } = vi.hoisted(() => ({ api: { get: vi.fn() } }))
vi.mock('../api/axios.js', () => ({ default: api }))
vi.mock('../context/useAuth.jsx', () => ({ useAuth: () => ({ user: { name: 'Synthetic Administrator' } }) }))
vi.mock('recharts', () => {
  const Container = ({ children }) => <div>{children}</div>
  const Empty = () => null
  return { ResponsiveContainer: Container, LineChart: Container, BarChart: Container, Line: Empty, Bar: Empty,
    CartesianGrid: Empty, Tooltip: Empty, XAxis: Empty, YAxis: Empty }
})
beforeEach(() => {
  api.get.mockReset()
  api.get.mockImplementation(async route => ({ data: { success: true, data: {
    '/admin/services/analytics': analyticsFixture(), '/services/transactions': { transactions: [], pagination: { page: 1, pages: 1, total: 0 } }, '/admin/announcements': { announcements: [] },
    '/admin/documents/queue': { requests: [] }, '/appointments': { by_date: [] },
  }[route] } }))
})
it('renders server aggregate357 with the restored operational previews', async () => {
  render(<MemoryRouter><Dashboard /></MemoryRouter>)
  await screen.findByText('Registered residents (current)')
  expect(within(screen.getByText('Registered residents (current)').parentElement).getByText('357')).toBeTruthy()
  expect(within(screen.getByText('Document requests').parentElement).getByText('357')).toBeTruthy()
  expect(screen.getByText('PHP -50.00')).toBeTruthy()
  expect(await screen.findByText('No document requests recorded.')).toBeTruthy()
  expect(await screen.findByText('No appointments scheduled for today.')).toBeTruthy()
  expect(screen.queryByRole('alert')).toBeNull()
  expect(api.get.mock.calls.map(([route]) => route).sort()).toEqual(['/admin/announcements', '/admin/documents/queue', '/admin/services/analytics', '/appointments', '/services/transactions'])
  expect(api.get.mock.calls.find(([route]) => route === '/admin/documents/queue')[1].params.per_page).toBe(5)
})
it('displays a required API failure instead of asserting a successful populated dashboard', async () => {
  api.get.mockImplementation(async () => { throw new Error('Synthetic offline refusal') })
  render(<MemoryRouter><Dashboard /></MemoryRouter>)
  expect(await screen.findByText('Report unavailable. Please try again; no totals are shown.')).toBeTruthy()
  expect(await screen.findByText('Recent document requests unavailable.')).toBeTruthy()
  expect(await screen.findByText("Today's appointments unavailable.")).toBeTruthy()
  expect(screen.queryByText('Registered residents (current)')).toBeNull()
})
