import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it, vi } from 'vitest'
import Residents from '../../pages/Residents.jsx'

const { api } = vi.hoisted(() => ({ api: { get: vi.fn(), post: vi.fn() } }))
vi.mock('../../api/axios.js', () => ({ default: api }))

// The real page and filter code run; network is mocked and globally denied
// by src/test/setup.js. No account or resident records are created.
const approved = {
  id: 100, user_id: 10, display_name: 'Synthetic Online Applicant',
  account_email: 'applicant@synthetic.invalid', record_source: 'online_registration',
  masterlist_status: 'active', verification_status: 'verified',
}
const official = {
  id: 101, user_id: null, display_name: 'Synthetic Official Resident',
  record_source: 'admin_entry', masterlist_status: 'active', verification_status: 'pending',
}
function mount(rows = [approved, official]) {
  api.get.mockReset().mockResolvedValue({ data: { success: true, data: { residents: rows } } })
  return render(<MemoryRouter><Residents /></MemoryRouter>)
}

describe('Approved online registration visibility in the actual masterlist page', () => {
  it('shows online registrations and official records with the default filters', async () => {
    mount()
    expect(await screen.findByText(approved.display_name)).toBeTruthy()
    expect(screen.getByText(official.display_name)).toBeTruthy()
    expect(api.get).toHaveBeenCalledExactlyOnceWith('/residents')
    expect(api.post).not.toHaveBeenCalled()
  })
  it('keeps an approved online resident visible when searching by account email', async () => {
    mount()
    await screen.findByText(approved.display_name)
    fireEvent.change(screen.getByRole('searchbox', { name: 'Search residents' }), { target: { value: approved.account_email } })
    expect(screen.getByText(approved.display_name)).toBeTruthy()
    expect(screen.queryByText(official.display_name)).toBeNull()
  })
  it('hides linked residents only when No Account is selected and restores them on reset', async () => {
    mount()
    await screen.findByText(approved.display_name)
    const filter = screen.getByRole('combobox', { name: 'Filter by account' })
    fireEvent.change(filter, { target: { value: 'unlinked' } })
    expect(screen.queryByText(approved.display_name)).toBeNull()
    fireEvent.change(filter, { target: { value: 'linked' } })
    expect(screen.getByText(approved.display_name)).toBeTruthy()
    fireEvent.change(filter, { target: { value: 'all' } })
    expect(screen.getByText(official.display_name)).toBeTruthy()
  })
  it('loads newly available residents on remount rather than retaining an earlier response', async () => {
    const view = mount([official])
    await screen.findByText(official.display_name)
    expect(screen.queryByText(approved.display_name)).toBeNull()
    view.unmount()
    mount()
    await waitFor(() => expect(screen.getByText(approved.display_name)).toBeTruthy())
  })
})
