import { fireEvent, render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Residents from '../../pages/Residents.jsx'

const { api } = vi.hoisted(() => ({ api: { get: vi.fn(), post: vi.fn() } }))
vi.mock('../../api/axios.js', () => ({ default: api }))

// These are component-test fixtures, not database rows or evidence of human use.
// Existing src/test/setup.js also denies live fetch/XMLHttpRequest globally.
const residents = Array.from({ length: 357 }, (_, index) => {
  const key = String(index + 1).padStart(3, '0')
  return {
    id: 1001 + index,
    user_id: 2001 + index,
    display_name: `Synthetic Defense Resident ${key}`,
    account_email: `defense${key}@synthetic.invalid`,
    record_source: 'admin_entry',
    masterlist_status: 'active',
    verification_status: 'verified',
    address: `Synthetic Defense Lot ${key}`,
    purok: `Purok ${index % 7 + 1}`,
  }
})

beforeEach(() => {
  api.get.mockReset()
  api.post.mockReset()
  api.get.mockImplementation(path => path === '/residents'
    ? Promise.resolve({ data: { success: true, data: { residents } } })
    : Promise.reject(new Error('Unexpected mocked API route.')))
})

async function mount() {
  render(<MemoryRouter><Residents /></MemoryRouter>)
  await screen.findByText(residents[0].display_name)
}

describe('357 synthetic resident fixtures in the actual admin masterlist page', () => {
  it('shows eight linked first-page records and the full count without claiming app usage', async () => {
    await mount()
    expect(residents).toHaveLength(357)
    expect(new Set(residents.map(row => row.id)).size).toBe(357)
    expect(new Set(residents.map(row => row.user_id)).size).toBe(357)
    expect(screen.getByText('Showing 1 to 8 of 357 residents')).toBeTruthy()
    expect(screen.getAllByRole('row')).toHaveLength(9)
    expect(screen.getAllByText('Real account linked', { exact: true })).toHaveLength(8)
    expect(screen.getByText(residents[7].display_name)).toBeTruthy()
    expect(screen.queryByText(residents[8].display_name)).toBeNull()
    expect(screen.queryByText(/used app|SUS respondent|usability participant/i)).toBeNull()
    expect(api.get).toHaveBeenCalledExactlyOnceWith('/residents')
    expect(api.post).not.toHaveBeenCalled()
  })

  it('paginates to the final five records and back using the existing controls', async () => {
    await mount()
    fireEvent.click(screen.getByRole('button', { name: 'Page 45', exact: true }))
    expect(screen.getByText('Showing 353 to 357 of 357 residents')).toBeTruthy()
    expect(screen.getAllByRole('row')).toHaveLength(6)
    expect(screen.getByText(residents[356].display_name)).toBeTruthy()
    expect(screen.queryByText(residents[0].display_name)).toBeNull()
    expect(screen.getByRole('button', { name: 'Next page' }).disabled).toBe(true)
    fireEvent.click(screen.getByRole('button', { name: 'Previous page' }))
    expect(screen.getByText('Showing 345 to 352 of 357 residents')).toBeTruthy()
    expect(screen.getByText(residents[344].display_name)).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Next page' }).disabled).toBe(false)
    expect(api.post).not.toHaveBeenCalled()
  })

  it('finds the exact linked account by email and displays its synthetic account in details', async () => {
    await mount()
    const resident = residents[356]
    fireEvent.change(screen.getByRole('searchbox', { name: 'Search residents' }), {
      target: { value: resident.account_email.toUpperCase() },
    })
    expect(screen.getByText('Showing 1 to 1 of 1 residents')).toBeTruthy()
    expect(screen.getByText(resident.display_name)).toBeTruthy()
    expect(screen.queryByText(residents[0].display_name)).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: `View resident ${resident.display_name}` }))
    const dialog = screen.getByRole('dialog')
    expect(within(dialog).getByText(`Real account linked · ${resident.account_email}`)).toBeTruthy()
    expect(within(dialog).getByText(resident.address)).toBeTruthy()
    expect(screen.queryByText(/used app|SUS respondent|usability participant/i)).toBeNull()
    expect(api.post).not.toHaveBeenCalled()
  })

  it('keeps all linked active fixtures under matching filters and shows zero for nonmatching filters', async () => {
    await mount()
    const accounts = screen.getByRole('combobox', { name: 'Filter by account' })
    fireEvent.change(accounts, { target: { value: 'linked' } })
    expect(screen.getByText('Showing 1 to 8 of 357 residents')).toBeTruthy()
    fireEvent.change(accounts, { target: { value: 'unlinked' } })
    expect(screen.getByText('Showing 0 to 0 of 0 residents')).toBeTruthy()
    expect(screen.getByText('No residents match your search.')).toBeTruthy()
    fireEvent.change(accounts, { target: { value: 'all' } })
    const status = screen.getByRole('combobox', { name: 'Filter by status' })
    fireEvent.change(status, { target: { value: 'inactive' } })
    expect(screen.getByText('Showing 0 to 0 of 0 residents')).toBeTruthy()
    fireEvent.change(status, { target: { value: 'active' } })
    expect(screen.getByText('Showing 1 to 8 of 357 residents')).toBeTruthy()
    expect(screen.getAllByText('Real account linked', { exact: true })).toHaveLength(8)
    expect(api.get).toHaveBeenCalledExactlyOnceWith('/residents')
    expect(api.post).not.toHaveBeenCalled()
  })
})
