import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import FeesPayments from './FeesPayments.jsx'
import { presetRange } from './paymentFormat.js'
vi.mock('../../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
import api from '../../api/axios.js'

// Fictional fixture data only.
const services = [
  { document_type: 'Barangay Business Clearance', fee: { id: 1, amount_centavos: 15000, currency: 'PHP', policy_ref: 'FICTIONAL-ORD-1', created_at: '2026-01-02 01:00:00' } },
  { document_type: 'Barangay Certification', fee: { id: 2, amount_centavos: 7000, currency: 'PHP', policy_ref: 'FICTIONAL-ORD-1', created_at: '2026-01-02 01:00:00' } },
  { document_type: 'Certificate of Indigency', fee: { id: 3, amount_centavos: 0, currency: 'PHP', policy_ref: 'FICTIONAL-ORD-1', created_at: '2026-01-02 01:00:00' } },
]
const row = (over) => ({ request_id: 1, resident_id: 7, resident_name: 'Fictional Resident', document_type: 'Barangay Certification', release_status: 'ready_for_pickup', request_created_at: '2026-12-10 02:00:00', saved_fee_centavos: 7000, receipt_id: null, receipt_number: null, recorded_amount_centavos: null, payment_recorded_at: null, staff_name: null, reversal_kind: null, payment_status: 'unpaid', reference: 'DOC-1', ...over })
const rows = [
  row({ request_id: 3, reference: 'DOC-3', document_type: 'Barangay Business Clearance', saved_fee_centavos: 15000, receipt_id: 'r'.repeat(32), receipt_number: 'FICTIONAL-R-3', recorded_amount_centavos: 15000, payment_recorded_at: '2026-12-11 03:00:00', staff_name: 'Fictional Cashier', payment_status: 'paid', release_status: 'released' }),
  row({ request_id: 2, reference: 'DOC-2', document_type: 'Certificate of Indigency', saved_fee_centavos: 0, payment_status: 'free' }),
  row({}),
]
const summary = { total_transactions: 3, paid_transactions: 1, unpaid_transactions: 1, free_services_issued: 1, refunded_transactions: 0, voided_transactions: 0, fee_not_configured: 0, rejected_not_due: 0, collected_centavos: 15000, outstanding_centavos: 7000, currency: 'PHP' }
let requestSummary

beforeEach(() => {
  vi.clearAllMocks()
  requestSummary = { request_status: 'ready_for_pickup', amount_centavos: 7000, requester_outcome: 'verified', cashier_enabled: true, can_record_cash: true, receipt: null }
  api.get.mockImplementation((path) => Promise.resolve({ data: { data:
    path === '/services/fees' ? { services, can_configure: false }
      : path === '/admin/services/payment-summary' ? { summary }
        : path === '/services/request-summary' ? requestSummary
          : { transactions: rows, pagination: { page: 1, per_page: 10, total: 3, pages: 1 } } } }))
  api.post.mockResolvedValue({ data: { success: true, data: { receipt: { receipt_number: 'FICTIONAL-R-1' } } } })
})

const mount = () => render(<MemoryRouter><FeesPayments /></MemoryRouter>)
const lastParams = (path) => api.get.mock.calls.filter(([p]) => p === path).at(-1)[1].params

describe('Fees & Payment Records overview', () => {
  it('shows server summary, configured fees and records without any write', async () => {
    mount()
    await screen.findByText('DOC-3')
    const fees = screen.getByRole('heading', { name: 'Official Barangay Service Fees' }).closest('section')
    expect(within(fees).getByText('₱150.00')).toBeTruthy()
    expect(within(fees).getByText('₱70.00')).toBeTruthy()
    expect(within(fees).getAllByText('FREE').length).toBeGreaterThan(0)
    expect(screen.getByText(/These are the official fixed fees for barangay services/)).toBeTruthy()
    expect(screen.getByText('Total Revenue Collected')).toBeTruthy()
    await waitFor(() => expect(screen.getAllByText('₱150.00').length).toBeGreaterThan(1))
    expect(within(screen.getByRole('table')).getByText('Not Required')).toBeTruthy()
    expect(screen.getByText('Pay upon pickup')).toBeTruthy()
    const year = presetRange('year')
    expect(lastParams('/admin/services/payment-summary')).toEqual({ from: year.from, through: year.through })
    expect(lastParams('/services/transactions')).toEqual({ from: year.from, through: year.through, page: 1, per_page: 10 })
    expect(api.post).not.toHaveBeenCalled()
  })

  it('applies filters: status only to records, service to both, oldest sort, presets', async () => {
    mount()
    await screen.findByText('DOC-3')
    fireEvent.change(screen.getByLabelText('Payment status'), { target: { value: 'paid' } })
    fireEvent.change(screen.getByLabelText('Service type'), { target: { value: 'Barangay Certification' } })
    fireEvent.change(screen.getByLabelText('Sort order'), { target: { value: 'oldest' } })
    fireEvent.change(screen.getByLabelText('Search payment records'), { target: { value: '  Fictional ' } })
    fireEvent.click(screen.getByRole('button', { name: /Apply/ }))
    await waitFor(() => expect(lastParams('/services/transactions')).toMatchObject({ payment_status: 'paid', sort: 'oldest', document_type: 'Barangay Certification', q: 'Fictional' }))
    expect(lastParams('/admin/services/payment-summary')).not.toHaveProperty('payment_status')
    expect(lastParams('/admin/services/payment-summary')).toMatchObject({ document_type: 'Barangay Certification', q: 'Fictional' })
    fireEvent.click(screen.getByRole('button', { name: 'Today' }))
    const today = presetRange('today')
    await waitFor(() => expect(lastParams('/services/transactions')).toMatchObject({ from: today.from, through: today.through }))
  })

  it('rejects a reversed custom range locally', async () => {
    mount()
    await screen.findByText('DOC-3')
    const calls = api.get.mock.calls.length
    fireEvent.change(screen.getByLabelText('Start date'), { target: { value: '2026-12-10' } })
    fireEvent.change(screen.getByLabelText('End date'), { target: { value: '2026-12-01' } })
    expect(screen.getByText('Custom range')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /Apply/ }))
    await screen.findByText('The start date must be on or before the end date.')
    expect(api.get.mock.calls.length).toBe(calls)
  })

  it('shows the free-service notice and never offers payment for it', async () => {
    mount()
    fireEvent.click(await screen.findByRole('button', { name: 'View transaction DOC-2' }))
    await screen.findByText('FREE SERVICE – No payment required.')
    expect(screen.queryByRole('button', { name: 'Confirm cash received' })).toBeNull()
  })

  it('records cash only through the existing endpoint with the saved amount after confirmation', async () => {
    mount()
    fireEvent.click(await screen.findByRole('button', { name: 'View transaction DOC-1' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Confirm cash received' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Confirm ₱70.00 received' }))
    await screen.findByText(/Cash payment recorded · FICTIONAL-R-1/)
    expect(api.post).toHaveBeenCalledOnce()
    const [path, body] = api.post.mock.calls[0]
    expect(path).toBe('/admin/services/cash-payments')
    expect(Object.keys(body).sort()).toEqual(['amount_received_centavos', 'cash_received_confirmed', 'operation_id', 'request_id'])
    expect(body).toMatchObject({ request_id: 1, amount_received_centavos: 7000, cash_received_confirmed: true })
    expect(body.operation_id).toMatch(/^[0-9a-f]{32}$/)
  })

  it('explains blockers instead of offering payment when the requester is not verified', async () => {
    requestSummary = { ...requestSummary, requester_outcome: 'not_checked' }
    mount()
    fireEvent.click(await screen.findByRole('button', { name: 'View transaction DOC-1' }))
    await screen.findByText('The requester has not been verified for this request.')
    expect(screen.queryByRole('button', { name: 'Confirm cash received' })).toBeNull()
    expect(screen.getByRole('link', { name: /cashier & requester checks/i }).getAttribute('href')).toBe('/document-finance?request_id=1')
  })

  it('blocks further recording after an unconfirmed network failure', async () => {
    api.post.mockRejectedValueOnce(new Error('Network Error'))
    mount()
    fireEvent.click(await screen.findByRole('button', { name: 'View transaction DOC-1' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Confirm cash received' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Confirm ₱70.00 received' }))
    await screen.findByText(/Operation unconfirmed/)
    fireEvent.click(screen.getByRole('button', { name: 'View transaction DOC-1' }))
    await screen.findByText(/Recording is blocked in this view/)
    expect(screen.getByRole('button', { name: 'Confirm cash received' }).disabled).toBe(true)
    expect(api.post).toHaveBeenCalledOnce()
  })

  it('shows a restricted message on 403', async () => {
    api.get.mockImplementation((path) => (path === '/services/fees' ? Promise.resolve({ data: { data: { services } } }) : Promise.reject({ response: { status: 403, data: { message: 'Forbidden' } } })))
    mount()
    await screen.findByText(/Only authorized barangay administrators/)
  })
})
