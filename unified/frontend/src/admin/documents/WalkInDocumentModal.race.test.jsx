import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import api from '../../api/axios.js'
import WalkInDocumentModal from './WalkInDocumentModal.jsx'

vi.mock('../../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const typeRows = [
  { id: 1, name: 'Barangay Business Clearance', is_active: 1, purpose_options: [{ value: 'new_business_registration', label: 'New Business Registration' }, { value: 'other', label: 'Other (Specify)', custom: true }], purposes_provisional: true },
  { id: 2, name: 'Barangay Certification', is_active: 1, purpose_options: [{ value: 'employment_requirement', label: 'Employment Requirement' }, { value: 'other', label: 'Other (Specify)', custom: true }], purposes_provisional: true },
  { id: 3, name: 'Certificate of Indigency', is_active: 1, purpose_options: [{ value: 'medical_assistance', label: 'Medical Assistance' }, { value: 'other', label: 'Other (Specify)', custom: true }], purposes_provisional: true },
]

async function mountModal() {
  render(<WalkInDocumentModal open onClose={vi.fn()} onCreated={vi.fn()} />)
  await screen.findByRole('option', { name: 'Barangay Certification' })
}

beforeEach(() => {
  vi.clearAllMocks()
  api.get.mockImplementation((url) => Promise.resolve({ data: { success: true, data: url === '/residents'
    ? { residents: [{ id: 10, display_name: 'Synthetic Resident', masterlist_status: 'active' }] }
    : { document_types: typeRows.map(t => ({ ...t, fee: { id: 'f'.repeat(32), amount_centavos: 12500 }, policy: { configured: true, version: 'FICTIONAL', sha256: 'a'.repeat(64), supporting_requirements: [] } })) } } }))
})

describe('admin walk-in purpose compatibility', () => {
  it('loads canonical options, clears them on type change, and submits a selected purpose code', async () => {
    api.post.mockResolvedValue({ data: { success: true } })
    await mountModal()
    fireEvent.change(screen.getByLabelText('Active resident'), { target: { value: '10' } })
    const type = screen.getByLabelText('Document type')
    fireEvent.change(type, { target: { value: '2' } })
    fireEvent.change(screen.getByLabelText('Document request purpose'), { target: { value: 'employment_requirement' } })
    expect(screen.getByText(/Suggested purposes are provisional/)).toBeTruthy()
    fireEvent.change(type, { target: { value: '3' } })
    expect(screen.getByLabelText('Document request purpose').value).toBe('')
    fireEvent.change(screen.getByLabelText('Document request purpose'), { target: { value: 'medical_assistance' } })
    fireEvent.click(screen.getByRole('button', { name: 'Create Request' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(1))
    expect(api.post.mock.calls[0][1]).toMatchObject({ resident_id: 10, document_type_id: 3, purpose_code: 'medical_assistance' })
    expect(api.post.mock.calls[0][1].purpose).toBeUndefined()
  })

  it('requires custom Other text and prevents duplicate submits while pending', async () => {
    let finish
    api.post.mockReturnValue(new Promise((resolve) => { finish = resolve }))
    await mountModal()
    fireEvent.change(screen.getByLabelText('Active resident'), { target: { value: '10' } })
    fireEvent.change(screen.getByLabelText('Document type'), { target: { value: '2' } })
    const purpose = screen.getByLabelText('Document request purpose')
    fireEvent.change(purpose, { target: { value: 'other' } })
    expect(screen.getByRole('button', { name: 'Create Request' }).disabled).toBe(true)
    fireEvent.change(screen.getByLabelText('Specify purpose'), { target: { value: 'Synthetic custom purpose' } })
    const form = document.getElementById('walk-in-document-form')
    fireEvent.submit(form)
    fireEvent.submit(form)
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(1))
    expect(api.post.mock.calls[0][1]).toMatchObject({ purpose_code: 'other', custom_purpose: 'Synthetic custom purpose' })
    finish({ data: { success: true } })
  })
})
