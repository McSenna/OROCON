import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, waitFor } from '@testing-library/react'
import DocumentFinance from './DocumentFinance.jsx'
const auth = vi.hoisted(() => ({ user: null, loading: false }))
vi.mock('../context/useAuth.jsx', () => ({ useAuth: () => auth }))
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
import api from '../api/axios.js'

beforeEach(() => {
  auth.user = { role: 'admin', verification_status: 'unverified' }
  auth.loading = false
  api.get.mockImplementation(route => Promise.resolve({ data: { data: route === '/services/fees'
    ? { can_configure: false, services: [{ document_type: 'Barangay Certification', fee: null }] }
    : { receipts: [] } } }))
})
const receiptReads = () => api.get.mock.calls.filter(([route]) => route === '/services/receipts')

describe('financial access remains separate from core administrator compatibility', () => {
  it.each(['unverified', 'pending', 'suspended'])('shows read-only prices without requesting protected receipts for %s staff', async status => {
    auth.user.verification_status = status
    render(<DocumentFinance />)
    await screen.findByText('Barangay Certification', { selector: 'td' })
    expect(screen.getByText(/Payment records and financial actions are restricted/)).toBeTruthy()
    expect(receiptReads()).toHaveLength(0)
    expect(screen.queryByLabelText('Document request ID')).toBeNull()
    expect(screen.queryByRole('button', { name: 'Save document price' })).toBeNull()
    expect(api.post).not.toHaveBeenCalled()
  })
  it('preserves normal receipt loading for an eligible administrator', async () => {
    auth.user.verification_status = 'verified'
    render(<DocumentFinance />)
    await waitFor(() => expect(receiptReads()).toHaveLength(1))
    expect(screen.getByLabelText('Document request ID')).toBeTruthy()
    expect(screen.queryByText(/Payment records and financial actions are restricted/)).toBeNull()
    expect(api.post).not.toHaveBeenCalled()
  })
  it('honors a fresh server denial without retrying or offering financial operations', async () => {
    auth.user.verification_status = 'verified'
    const original = api.get.getMockImplementation()
    api.get.mockImplementation(route => route === '/services/receipts'
      ? Promise.reject({ response: { status: 403 } }) : original(route))
    render(<DocumentFinance />)
    await screen.findByText(/Payment records and financial actions are restricted/)
    expect(receiptReads()).toHaveLength(1)
    expect(screen.queryByLabelText('Document request ID')).toBeNull()
    expect(api.post).not.toHaveBeenCalled()
  })
  it('waits for authentication before requesting receipts', async () => {
    auth.loading = true
    const view = render(<DocumentFinance />)
    await screen.findByText('Checking account access.')
    expect(receiptReads()).toHaveLength(0)
    auth.user.verification_status = 'verified'; auth.loading = false
    view.rerender(<DocumentFinance />)
    await waitFor(() => expect(receiptReads()).toHaveLength(1))
  })
})
