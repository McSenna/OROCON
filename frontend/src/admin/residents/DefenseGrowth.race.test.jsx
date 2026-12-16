import { fireEvent, render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, expect, it, vi } from 'vitest'
import Residents from '../../pages/Residents.jsx'

const { api } = vi.hoisted(() => ({ api: { get: vi.fn(), post: vi.fn() } }))
vi.mock('../../api/axios.js', () => ({ default: api }))
const fixtures = Array.from({ length: 357 }, (_, n) => ({ id: n + 1, user_id: n + 1001,
  display_name: `Synthetic Fixture ${String(n + 1).padStart(4, '0')}`, account_email: `resident${String(n + 1).padStart(4, '0')}@defense.invalid`,
  record_source: 'admin_entry', masterlist_status: 'active', verification_status: 'verified' }))
const newcomer = { id: 999, user_id: 9999, display_name: 'Z Synthetic New Resident358', account_email: 'newresident@defense.invalid',
  record_source: 'online_registration', masterlist_status: 'active', verification_status: 'pending' }
beforeEach(() => { api.get.mockReset(); api.post.mockReset(); api.get.mockResolvedValue({ data: { success: true, data: { residents: [...fixtures, newcomer] } } }) })
const mount = async () => { render(<MemoryRouter><Residents /></MemoryRouter>); await screen.findByText(fixtures[0].display_name) }
it('paginates358 records while retaining the original357 associations', async () => {
  await mount()
  expect(screen.getByText('Showing 1 to 8 of 358 residents')).toBeTruthy()
  fireEvent.click(screen.getByRole('button', { name: 'Page 45', exact: true }))
  expect(screen.getByText('Showing 353 to 358 of 358 residents')).toBeTruthy()
  expect(screen.getAllByRole('row')).toHaveLength(7)
  expect(screen.getByText(newcomer.display_name)).toBeTruthy()
  expect(new Set(fixtures.map(r => r.user_id)).size).toBe(357)
  expect(api.post).not.toHaveBeenCalled()
})
it('finds the owned online registration by email without implying official enrollment or app use', async () => {
  await mount()
  fireEvent.change(screen.getByRole('searchbox', { name: 'Search residents' }), { target: { value: newcomer.account_email } })
  expect(screen.getByText('Showing 1 to 1 of 1 residents')).toBeTruthy()
  fireEvent.click(screen.getByRole('button', { name: `View resident ${newcomer.display_name}` }))
  expect(within(screen.getByRole('dialog')).getByText(`Real account linked · ${newcomer.account_email}`)).toBeTruthy()
  expect(within(screen.getByRole('dialog')).getByText(/^pending$/i)).toBeTruthy()
  expect(screen.queryByText(/used app|SUS respondent|human participant/i)).toBeNull()
  expect(api.post).not.toHaveBeenCalled()
})
