import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import api from '../api/axios.js'
import Payments from './Payments.jsx'

vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const listResponse = {
  data: {
    success: true,
    data: {
      items: [
        { id: 1, user_name: 'Juan Cruz', document_type: 'Barangay Clearance', status: 'approved', amount_centavos: 5000, receipt_number: null, user_id: 10 },
        { id: 2, user_name: 'Maria Santos', document_type: 'Barangay Certification', status: 'approved', amount_centavos: 3000, receipt_number: 'OR-2026-000001', user_id: 11 },
        { id: 3, user_name: 'Pedro Reyes', document_type: 'Certificate of Indigency', status: 'approved', amount_centavos: 0, receipt_number: null, user_id: 12 },
        { id: 4, user_name: 'Ana Lim', document_type: 'Barangay Clearance', status: 'pending', amount_centavos: null, receipt_number: null, user_id: 13 },
      ],
      total: 4,
    },
  },
}

describe('Payments', () => {
  beforeEach(() => { vi.clearAllMocks(); api.get.mockResolvedValue(listResponse) })

  it('renders payment status for each request', async () => {
    render(<MemoryRouter><Payments /></MemoryRouter>)
    await screen.findByText('Juan Cruz')
    expect(screen.getByText('Unpaid')).toBeTruthy()
    expect(screen.getByText('OR-2026-000001')).toBeTruthy()
    expect(screen.getAllByText('Free').length).toBeGreaterThanOrEqual(1)
    expect(screen.getAllByText('No fee').length).toBeGreaterThanOrEqual(1)
  })

  it('shows record-payment form when clicking Record Payment on an unpaid row', async () => {
    render(<MemoryRouter><Payments /></MemoryRouter>)
    await screen.findByText('Juan Cruz')
    fireEvent.click(screen.getAllByRole('button', { name: /record payment/i })[0])
    expect(screen.getByLabelText('Payment reference')).toBeTruthy()
  })

  it('submits receipt with SHA-256 evidence hash', async () => {
    const fakeHash = new Uint8Array(32).fill(0xab)
    vi.stubGlobal('crypto', { subtle: { digest: vi.fn().mockResolvedValue(fakeHash.buffer) } })
    api.post.mockResolvedValue({ data: { success: true, data: { receipt_number: 'OR-2026-000002' } } })

    render(<MemoryRouter><Payments /></MemoryRouter>)
    await screen.findByText('Juan Cruz')
    fireEvent.click(screen.getAllByRole('button', { name: /record payment/i })[0])
    fireEvent.change(screen.getByLabelText('Payment reference'), { target: { value: 'RB-001' } })
    fireEvent.click(screen.getByRole('button', { name: /confirm/i }))

    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/document-request/receipt', expect.objectContaining({
      request_id: 1,
      payment_ref: 'RB-001',
    })))
    vi.unstubAllGlobals()
  })
})
