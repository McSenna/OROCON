import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import api from '../api/axios.js'
import DocumentPricing from './DocumentPricing.jsx'

vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const typesResponse = {
  data: {
    success: true,
    data: {
      document_types: [
        { id: 1, name: 'Barangay Clearance', is_active: true, fee_centavos: 5000, fee_policy_ref: 'ORD-2024-01' },
        { id: 2, name: 'Barangay Certification', is_active: true, fee_centavos: null, fee_policy_ref: null },
        { id: 3, name: 'Certificate of Indigency', is_active: true, fee_centavos: 0, fee_policy_ref: 'ORD-2024-02' },
      ],
      supported_services: ['Barangay Clearance', 'Barangay Certification', 'Certificate of Indigency'],
    },
  },
}

describe('DocumentPricing', () => {
  beforeEach(() => { vi.clearAllMocks(); api.get.mockResolvedValue(typesResponse) })

  it('renders current prices distinguishing priced, free, and not set', async () => {
    render(<MemoryRouter><DocumentPricing /></MemoryRouter>)
    await screen.findByText('PHP 50.00')
    expect(screen.getAllByText('Free').length).toBeGreaterThanOrEqual(1)
    expect(screen.getAllByText('Not set').length).toBeGreaterThanOrEqual(1)
    expect(screen.getAllByText('Priced').length).toBeGreaterThanOrEqual(1)
  })

  it('submits a fee and reloads', async () => {
    api.post.mockResolvedValue({ data: { success: true } })
    render(<MemoryRouter><DocumentPricing /></MemoryRouter>)
    await screen.findByText('PHP 50.00')

    fireEvent.change(screen.getByLabelText('Document type'), { target: { value: 'Barangay Clearance' } })
    fireEvent.change(screen.getByLabelText('Price (PHP)'), { target: { value: '75.00' } })
    fireEvent.change(screen.getByLabelText('Policy reference'), { target: { value: 'ORD-2024-03' } })
    fireEvent.click(screen.getByRole('button', { name: /save/i }))

    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/document-type/fee', {
      document_type: 'Barangay Clearance',
      amount_centavos: 7500,
      policy_ref: 'ORD-2024-03',
    }))
    expect(api.get).toHaveBeenCalledTimes(2)
  })
})
