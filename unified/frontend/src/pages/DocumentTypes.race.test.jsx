import { beforeEach, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import api from '../api/axios.js'
import DocumentTypes from './DocumentTypes.jsx'

vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const supported = ['Barangay Business Clearance', 'Barangay Certification', 'Certificate of Indigency']
const rows = [
  { id: 11, name: supported[0], description: 'Business description', is_active: 1, is_supported: true, is_requestable: true, name_editable: false },
  { id: 12, name: supported[1], description: 'Certification description', is_active: 0, is_supported: true, is_requestable: false, name_editable: false },
  { id: 70, name: 'Barangay Clearance', description: 'Legacy description', is_active: 1, is_supported: false, is_requestable: false, name_editable: false },
]
beforeEach(() => {
  api.get.mockResolvedValue({ data: { success: true, data: { document_types: rows, supported_services: supported } } })
  api.post.mockResolvedValue({ data: { success: true } })
})
async function mount() {
  render(<MemoryRouter><DocumentTypes /></MemoryRouter>)
  await screen.findByText('Business description')
}

it('offers only the supported services for creation and explains new-request availability', async () => {
  await mount()
  const choices = screen.getByRole('combobox', { name: /document type name/i })
  expect(within(choices).getAllByRole('option').map((option) => option.value)).toEqual(['', ...supported])
  const legacy = screen.getByText('Legacy description').closest('tr')
  expect(within(legacy).getByText('Historical type only')).toBeTruthy()
  expect(within(screen.getByText('Certification description').closest('tr')).getByText('Hidden from new requests')).toBeTruthy()
  expect(within(screen.getByText('Business description').closest('tr')).getByText('Available for new requests')).toBeTruthy()
})

it('locks an existing name while allowing a description-only save', async () => {
  await mount()
  fireEvent.click(within(screen.getByText('Business description').closest('tr')).getByRole('button', { name: 'Edit', exact: true }))
  const name = screen.getByLabelText(/document type name/i)
  expect(name.value).toBe(supported[0])
  expect(name.readOnly).toBe(true)
  fireEvent.change(screen.getByLabelText(/description/i), { target: { value: 'Updated description' } })
  fireEvent.click(screen.getByRole('button', { name: 'Save changes' }))
  await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/document-type/update', { id: 11, description: 'Updated description' }))
})

it('creates a selected canonical service and permits legacy description maintenance', async () => {
  await mount()
  const add = screen.getByRole('button', { name: 'Add Document Type' })
  expect(add.disabled).toBe(true)
  fireEvent.change(screen.getByLabelText(/document type name/i), { target: { value: supported[2] } })
  fireEvent.change(screen.getByLabelText(/description/i), { target: { value: 'Indigency description' } })
  fireEvent.click(add)
  await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/document-type/create', { name: supported[2], description: 'Indigency description' }))
  await waitFor(() => expect(screen.getByLabelText(/document type name/i).value).toBe(''))
  fireEvent.click(within(screen.getByText('Legacy description').closest('tr')).getByRole('button', { name: 'Edit', exact: true }))
  expect(screen.getByLabelText(/document type name/i).readOnly).toBe(true)
  fireEvent.change(screen.getByLabelText(/description/i), { target: { value: 'Historical description' } })
  fireEvent.click(screen.getByRole('button', { name: 'Save changes' }))
  await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/document-type/update', { id: 70, description: 'Historical description' }))
})

it('retains supported activation/deactivation actions and reports server rejection', async () => {
  await mount()
  fireEvent.click(within(screen.getByText('Business description').closest('tr')).getByRole('button', { name: 'Deactivate' }))
  await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/document-type/status', { id: 11, is_active: false }))
  api.post.mockRejectedValueOnce({ response: { data: { message: 'This change was refused.' } } })
  fireEvent.click(within(screen.getByText('Certification description').closest('tr')).getByRole('button', { name: 'Activate' }))
  expect(await screen.findByRole('alert')).toHaveProperty('textContent', 'This change was refused.')
})
