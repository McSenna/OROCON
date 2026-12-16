import { fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { expect, it, vi } from 'vitest'
import Residents from '../../pages/Residents.jsx'

const { api } = vi.hoisted(() => ({ api: { get: vi.fn(), post: vi.fn() } }))
vi.mock('../../api/axios.js', () => ({ default: api }))

it('uses the existing Resident Management table and filters for 357 disabled fixture links', async () => {
  // Existing baseline fixture IDs 2..358; no production records or generated replacement names.
  const batch = '35700000000000000000000000000001'
  const residents = Array.from({ length: 357 }, (_, index) => {
    const id = index + 2
    const display_name = `Synthetic${String(id).padStart(4, '0')} Fixture Only`
    return { id, user_id: id + 1, first_name: `Synthetic${String(id).padStart(4, '0')}`,
      middle_name: 'Fixture', last_name: 'Only', display_name, account_name: display_name,
      account_email: `oc-demo.${batch}.${id}@demo.invalid`, account_is_demo: true,
      has_demo_association: false, masterlist_status: 'active', verification_status: 'pending' }
  })
  residents.push({ id: 2001, user_id: null, display_name: 'Unverified Test Label', account_is_demo: false,
    has_demo_association: false, masterlist_status: 'active' })
  residents.push({ id: 1005, user_id: 2, display_name: 'Unrelated Linked Fixture', account_is_demo: false,
    account_email: 'fixture-existing@defense.invalid', has_demo_association: false, masterlist_status: 'active' })
  api.get.mockResolvedValue({ data: { success: true, data: { residents } } })
  render(<MemoryRouter><Residents /></MemoryRouter>)
  expect(await screen.findByText('Synthetic0002 Fixture Only')).toBeTruthy()
  fireEvent.change(screen.getByLabelText('Filter by account'), { target: { value: 'demo' } })
  expect(screen.getAllByText('Legacy demo ownership · Login disabled')).toHaveLength(8)
  expect(screen.queryByText('Real account linked')).toBeNull()
  expect(screen.queryByText('Unverified Test Label')).toBeNull()
  fireEvent.change(screen.getByLabelText('Filter by account'), { target: { value: 'linked' } })
  expect(screen.queryByText('Unverified Test Label')).toBeNull()
  fireEvent.change(screen.getByLabelText('Filter by account'), { target: { value: 'real' } })
  expect(screen.getByText('Unrelated Linked Fixture')).toBeTruthy()
  expect(screen.queryByText('Synthetic0002 Fixture Only')).toBeNull()
  fireEvent.change(screen.getByLabelText('Filter by account'), { target: { value: 'unlinked' } })
  expect(screen.getByText('Unverified Test Label')).toBeTruthy()
  expect(screen.queryByText('Unrelated Linked Fixture')).toBeNull()
  expect(api.post).not.toHaveBeenCalled()
})
