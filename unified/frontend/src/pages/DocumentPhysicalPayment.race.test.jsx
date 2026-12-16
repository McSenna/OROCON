import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import DocumentFinance from './DocumentFinance.jsx'
import { documentCentavos } from '../admin/documents/documentMoney.js'
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('../context/useAuth.jsx', () => ({ useAuth: () => ({ user: { role: 'admin', verification_status: 'verified' }, loading: false }) }))
import api from '../api/axios.js'

let summary, granted
beforeEach(() => {
  granted = true
  summary = { request_id: 11, request_status: 'ready_for_pickup', amount_centavos: 12500, cashier_enabled: true, can_record_cash: true, receipt: null }
  api.get.mockImplementation(path => Promise.resolve({ data: { data: path === '/services/fees'
    ? { can_configure: granted, services: [{ document_type: 'Barangay Certification', fee: { amount_centavos: 12500, policy_ref: 'FICTIONAL' } }, { document_type: 'Certificate of Indigency', fee: { amount_centavos: 0, policy_ref: 'FICTIONAL' } }] }
    : path === '/services/request-summary' ? summary
      : path === '/services/document-review' ? { policy: { configured: true }, latest_checks: { processing: { outcome: 'verified', current_context: true } } }
        : { receipts: [] } } }))
  api.post.mockResolvedValue({ data: { success: true } })
})
const load = async () => {
  render(<DocumentFinance />)
  await screen.findByText('Barangay Certification', { selector: 'td' })
  fireEvent.change(screen.getByLabelText('Document request ID'), { target: { value: '11' } })
  fireEvent.click(screen.getByRole('button', { name: 'Load request finance' }))
  await screen.findByText(/Fee: PHP/)
}
describe('physical hall collection and pricing', () => {
  it('parses PHP prices exactly without blank, rounding, exponent, negative or unsafe values', () => {
    for (const [s, n] of [['0', 0], ['0.00', 0], ['0.01', 1], ['125.5', 12550], ['21474836.47', 2147483647]]) expect(documentCentavos(s)).toBe(n)
    for (const s of ['', ' ', '-1', '1e3', '1.001', '.5', '21474836.48', '99999999', 'NaN', '0x10']) expect(() => documentCentavos(s)).toThrow()
  })
  it('requires actual staff confirmation, then sends only the collection contract once', async () => {
    await load()
    const button = screen.getByRole('button', { name: 'Confirm physical payment and issue digital receipt' })
    expect(button.disabled).toBe(true)
    fireEvent.change(screen.getByLabelText('Cash received in PHP'), { target: { value: '125.00' } })
    expect(button.disabled).toBe(true)
    fireEvent.click(screen.getByRole('checkbox', { name: /I actually received/ }))
    fireEvent.click(button); fireEvent.click(button)
    await waitFor(() => expect(api.post).toHaveBeenCalledOnce())
    const [route, body] = api.post.mock.calls[0]
    expect(route).toBe('/admin/services/cash-payments')
    expect(body).toMatchObject({ request_id: 11, amount_received_centavos: 12500, cash_received_confirmed: true })
    expect(Object.keys(body).sort()).toEqual(['amount_received_centavos', 'cash_received_confirmed', 'operation_id', 'request_id'])
    expect(body.operation_id).toMatch(/^[a-f0-9]{32}$/)
    expect(screen.queryByLabelText('Trusted ledger reference')).toBeNull()
  })
  it('rejects a different cash amount locally without locking valid correction or making a request', async () => {
    await load()
    fireEvent.change(screen.getByLabelText('Cash received in PHP'), { target: { value: '1.00' } })
    fireEvent.click(screen.getByRole('checkbox', { name: /I actually received/ }))
    fireEvent.click(screen.getByRole('button', { name: 'Confirm physical payment and issue digital receipt' }))
    expect(await screen.findByText('Cash received must equal the saved total amount due.')).toBeTruthy()
    expect(api.post).not.toHaveBeenCalled()
    expect(screen.getByRole('button', { name: 'Confirm physical payment and issue digital receipt' }).disabled).toBe(false)
  })
  it('does not offer a paid receipt or waiver import for a zero-priced document', async () => {
    summary.amount_centavos = 0
    await load()
    expect(screen.getByText(/This document is free/)).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Confirm physical payment and issue digital receipt' })).toBeNull()
    expect(screen.queryByRole('button', { name: 'Issue verified payment record' })).toBeNull()
    expect(api.post).not.toHaveBeenCalled()
  })
  it('allows authorized pricing in PHP including explicit zero; it never records a payment', async () => {
    render(<DocumentFinance />)
    await screen.findByText('Certificate of Indigency', { selector: 'td' })
    fireEvent.change(screen.getByLabelText('Document service'), { target: { value: 'Certificate of Indigency' } })
    expect(screen.getByLabelText('Price in PHP').value).toBe('0.00')
    fireEvent.click(screen.getByRole('button', { name: 'Save document price' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledOnce())
    expect(api.post.mock.calls[0][0]).toBe('/admin/services/fees')
    expect(api.post.mock.calls[0][1].amount_centavos).toBe(0)
  })
  it('shows read-only prices without an editing form when permission is absent', async () => {
    granted = false
    render(<DocumentFinance />)
    await screen.findByText('Barangay Certification', { selector: 'td' })
    expect(screen.queryByRole('button', { name: 'Save document price' })).toBeNull()
    expect(api.post).not.toHaveBeenCalled()
  })
  it('blocks a second collection after network uncertainty and does not retry automatically', async () => {
    api.post.mockRejectedValueOnce(Error('FICTIONAL interrupted response'))
    await load()
    fireEvent.change(screen.getByLabelText('Cash received in PHP'), { target: { value: '125.00' } })
    fireEvent.click(screen.getByRole('checkbox', { name: /I actually received/ }))
    fireEvent.click(screen.getByRole('button', { name: 'Confirm physical payment and issue digital receipt' }))
    await screen.findByText(/Operation unconfirmed/)
    expect(screen.getByRole('button', { name: 'Confirm physical payment and issue digital receipt' }).disabled).toBe(true)
    expect(api.post).toHaveBeenCalledOnce()
  })
  it('requires a fresh explicit confirmation for an internal full reversal without an external ledger', async () => {
    const oldGet = api.get.getMockImplementation(), id = 'a'.repeat(32)
    api.get.mockImplementation(path => path === '/services/receipts'
      ? Promise.resolve({ data: { data: { receipts: [{ id, payment_method: 'Cash', receipt_number: 'FICTIONAL', request_id: 11, amount_centavos: 12500, status: 'issued' }] } } }) : oldGet(path))
    render(<DocumentFinance />)
    await screen.findByRole('button', { name: 'Download payment PDF' })
    fireEvent.change(screen.getByLabelText('Receipt ID for reconciliation'), { target: { value: id } })
    const checkbox = screen.getByRole('checkbox', { name: /actual authorized full refund or void/ })
    expect(checkbox.checked).toBe(false)
    expect(screen.getByRole('button', { name: 'Record physical payment reversal' }).disabled).toBe(true)
    fireEvent.click(checkbox)
    fireEvent.click(screen.getByRole('button', { name: 'Record physical payment reversal' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledOnce())
    expect(api.post.mock.calls[0][0]).toBe('/admin/services/cash-payments/reconcile')
    expect(api.post.mock.calls[0][1]).toMatchObject({ receipt_id: id, kind: 'refund', physical_action_confirmed: true })
    expect(api.post.mock.calls[0][1]).not.toHaveProperty('ledger_reference')
  })
})
