import { fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { expect, it, vi } from 'vitest'
import Residents from '../../pages/Residents.jsx'
const { api } = vi.hoisted(() => ({ api: { get: vi.fn(), post: vi.fn() } }))
vi.mock('../../api/axios.js', () => ({ default: api }))
it('shows separate demo associations without changing or hiding real linked accounts', async () => {
  const residents = [
    { id: 11, user_id: null, display_name: 'Synthetic Demo Only', account_is_demo: false, has_demo_association: true, masterlist_status: 'active' },
    { id: 12, user_id: 22, display_name: 'Synthetic Normal Only', account_is_demo: false, account_email: 'normal@lab.invalid', masterlist_status: 'active' },
    { id: 13, user_id: 23, display_name: 'Synthetic Both', account_is_demo: false, has_demo_association: true, account_email: 'both@lab.invalid', masterlist_status: 'active' },
  ]
  api.get.mockResolvedValue({ data: { success: true, data: { residents } } })
  render(<MemoryRouter><Residents /></MemoryRouter>)
  expect(await screen.findByText('Synthetic Demo Only')).toBeTruthy()
  expect(screen.getAllByText('DEMO association · Login disabled')).toHaveLength(2)
  expect(screen.getAllByText('Real account linked')).toHaveLength(2)
  fireEvent.change(screen.getByLabelText('Filter by account'), { target: { value: 'real' } })
  expect(screen.queryByText('Synthetic Demo Only')).toBeNull()
  expect(screen.getByText('Synthetic Normal Only')).toBeTruthy()
  expect(screen.getByText('Synthetic Both')).toBeTruthy()
  fireEvent.change(screen.getByLabelText('Filter by account'), { target: { value: 'demo' } })
  expect(screen.getByText('Synthetic Demo Only')).toBeTruthy()
  expect(screen.queryByText('Synthetic Normal Only')).toBeNull()
  expect(screen.getByText('Synthetic Both')).toBeTruthy()
  expect(api.post).not.toHaveBeenCalled()
})
