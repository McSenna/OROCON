import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { MemoryRouter } from 'react-router-dom'
import ResidentFormModal from './ResidentFormModal.jsx'
import Residents from '../../pages/Residents.jsx'

const { residentApi } = vi.hoisted(() => ({ residentApi: { get: vi.fn(), post: vi.fn() } }))
vi.mock('../../api/axios.js', () => ({ default: residentApi }))

afterEach(cleanup)
const namesake = { id: 77, name: 'Synthetic Existing Resident', purok: 'Synthetic zone' }
function mount(extra = {}) {
  const props = { open: true, resident: {}, onClose: vi.fn(), onSubmit: vi.fn(), onAllowDuplicate: vi.fn(), ...extra }
  render(<ResidentFormModal {...props} />)
  return props
}
function required() {
  for (const [label, value] of [['First name', 'Synthetic'], ['Last name', 'Applicant'], ['Address', 'Synthetic address'], ['Purok', 'Synthetic zone']]) {
    fireEvent.change(screen.getByRole('textbox', { name: new RegExp(`^${label}`) }), { target: { value } })
  }
}
describe('Resident creation and explicit namesake override', () => {
  it('requires a safe reason before a namesake can be added', () => {
    const props = mount({ duplicateCandidate: namesake })
    required()
    const button = screen.getByRole('button', { name: 'Continue without merging' })
    expect(button.disabled).toBe(true)
    fireEvent.change(screen.getByRole('combobox', { name: /Namesake reason/ }), { target: { value: 'different_person_same_name' } })
    fireEvent.click(button)
    expect(props.onAllowDuplicate).toHaveBeenCalledExactlyOnceWith(expect.objectContaining({ duplicate_reason: 'different_person_same_name', first_name: 'Synthetic' }))
  })
  it('rechecks required fields when confirming an override', () => {
    const props = mount({ duplicateCandidate: namesake })
    fireEvent.change(screen.getByRole('combobox', { name: /Namesake reason/ }), { target: { value: 'different_person_same_name' } })
    fireEvent.click(screen.getByRole('button', { name: 'Continue without merging' }))
    expect(props.onAllowDuplicate).not.toHaveBeenCalled()
    expect(screen.getAllByText('Required for a new resident.')).toHaveLength(4)
  })
  it('clears namesake confirmation when any submitted field changes', () => {
    const props = mount({ duplicateCandidate: namesake })
    required()
    const choice = screen.getByRole('combobox', { name: /Namesake reason/ })
    fireEvent.change(choice, { target: { value: 'different_person_same_name' } })
    fireEvent.change(screen.getByRole('textbox', { name: /^Last name/ }), { target: { value: 'Changed' } })
    expect(choice.value).toBe('')
    expect(screen.getByRole('button', { name: 'Continue without merging' }).disabled).toBe(true)
    expect(props.onAllowDuplicate).not.toHaveBeenCalled()
  })
  it('does not resubmit either action while saving', () => {
    const props = mount({ duplicateCandidate: namesake, loading: true })
    required()
    fireEvent.submit(document.getElementById('resident-form'))
    fireEvent.change(screen.getByRole('combobox', { name: /Namesake reason/ }), { target: { value: 'different_person_same_name' } })
    fireEvent.click(screen.getByRole('button', { name: 'Continue without merging' }))
    expect(props.onSubmit).not.toHaveBeenCalled()
    expect(props.onAllowDuplicate).not.toHaveBeenCalled()
  })
  it('keeps ordinary add and blank middle/suffix submission intact', () => {
    const props = mount()
    required()
    fireEvent.submit(document.getElementById('resident-form'))
    expect(props.onSubmit).toHaveBeenCalledExactlyOnceWith(expect.objectContaining({ middle_name: '', suffix: '', masterlist_status: 'active' }), false)
    expect(screen.queryByRole('combobox', { name: /Namesake reason/ })).toBeNull()
  })
  it('preserves protected edit fields and existing edit submission', () => {
    const props = mount({ resident: { id: 9, first_name: 'Synthetic', last_name: 'Resident', address: 'Synthetic address', purok: 'Synthetic zone' } })
    expect(screen.getByRole('textbox', { name: /^First name/ }).readOnly).toBe(true)
    expect(screen.getByRole('textbox', { name: /^Purok/ }).readOnly).toBe(true)
    fireEvent.submit(document.getElementById('resident-form'))
    expect(props.onSubmit).toHaveBeenCalledOnce()
    expect(screen.queryByRole('combobox', { name: /Namesake reason/ })).toBeNull()
  })
  it('sends the explicit reason and override through the real Residents page API boundary', async () => {
    residentApi.get.mockResolvedValue({ data: { success: true, data: { residents: [] } } })
    residentApi.post.mockRejectedValueOnce({ response: { data: { message: 'Synthetic duplicate warning', data: { duplicate_warning: true, candidate: namesake } } } })
      .mockResolvedValueOnce({ data: { success: true, data: { resident: { id: 78 } } } })
    render(<MemoryRouter><Residents /></MemoryRouter>)
    fireEvent.click(screen.getByRole('button', { name: 'Add Resident' }))
    required()
    fireEvent.submit(document.getElementById('resident-form'))
    await screen.findByText('Synthetic duplicate warning')
    fireEvent.change(screen.getByRole('combobox', { name: /Namesake reason/ }), { target: { value: 'different_person_same_name' } })
    fireEvent.click(screen.getByRole('button', { name: 'Continue without merging' }))
    await waitFor(() => expect(residentApi.post).toHaveBeenCalledTimes(2))
    expect(residentApi.post).toHaveBeenNthCalledWith(1, '/admin/resident/create', expect.objectContaining({ allow_duplicate: false }))
    expect(residentApi.post).toHaveBeenNthCalledWith(2, '/admin/resident/create', expect.objectContaining({ allow_duplicate: true, duplicate_reason: 'different_person_same_name' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  })
})
