import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import DocumentFinance from './DocumentFinance.jsx'
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('../context/useAuth.jsx', () => ({ useAuth: () => ({ user: { role: 'admin', verification_status: 'verified' }, loading: false }) }))
import api from '../api/axios.js'
beforeEach(() => {
  api.get.mockImplementation(path => Promise.resolve({ data: { data: path === '/services/fees'
    ? { can_configure: true, services: [{ document_type: 'Barangay Certification', fee: null }] }
    : path === '/services/request-summary' ? { request_id: 11, amount_centavos: 12500, requester_outcome: 'not_checked', receipt: null } : path === '/services/document-review' ? { policy: { configured: true, version: 'FICTIONAL', proof_codes: ['fixture_seen'], supporting_requirements: [{ id: 'fixture', label: 'Synthetic original' }] }, review_history: [], latest_checks: { processing: { id: 'c'.repeat(32), outcome: 'verified', current_context: true } } } : { receipts: [] } } }))
  api.post.mockResolvedValue({ data: { success: true } })
})
describe('document finance controls', () => {
  it('filters only the loaded authorized payment records without requests or mutations', async () => {
    api.get.mockImplementation(path => Promise.resolve({data:{data:path==='/services/fees'?{services:[]}:{receipts:[
      {id:'a'.repeat(32),receipt_number:'FICTIONAL-ONE',request_id:11,amount_centavos:12500,status:'issued'},
      {id:'b'.repeat(32),receipt_number:'FICTIONAL-TWO',request_id:12,amount_centavos:5000,status:'refunded'},
    ]}}}))
    render(<DocumentFinance />)
    await screen.findByText('FICTIONAL-ONE')
    const reads=api.get.mock.calls.length
    fireEvent.change(screen.getByLabelText('Record status'),{target:{value:'refunded'}})
    expect(screen.queryByText('FICTIONAL-ONE')).toBeNull()
    expect(screen.getByText('FICTIONAL-TWO')).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Search payment records'),{target:{value:'11'}})
    expect(screen.getByText('No payment records match this view.')).toBeTruthy()
    expect(api.get).toHaveBeenCalledTimes(reads);expect(api.post).not.toHaveBeenCalled()
  })
  it('keeps the same server-bound eligibility operation on an explicit pending observation without polling', async () => {
    render(<DocumentFinance />)
    await screen.findByText('Barangay Certification', { selector: 'td' })
    fireEvent.change(screen.getByLabelText('Document request ID'), { target: { value: '11' } })
    fireEvent.click(screen.getByRole('button', { name: 'Load request finance' }))
    await screen.findByLabelText('fixture_seen')
    api.post.mockRejectedValueOnce({ response: { status: 409, data: { message: 'Source result pending' } } })
    fireEvent.click(screen.getByRole('button', { name: 'Evaluate using approved eligibility source' }))
    await screen.findByText('Source result pending')
    expect(api.post).toHaveBeenCalledOnce()
    const first = api.post.mock.calls[0][1]
    expect(Object.keys(first).sort()).toEqual(['operation_id', 'request_id'])
    fireEvent.click(screen.getByRole('button', { name: 'Evaluate using approved eligibility source' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(2))
    expect(api.post.mock.calls[1][1]).toEqual(first)
  })
  it('requires explicit staff proof/requirement selections and binds a distinct pickup correction', async () => {
    render(<DocumentFinance />)
    await screen.findByText('Barangay Certification', { selector: 'td' })
    fireEvent.change(screen.getByLabelText('Document request ID'), { target: { value: '11' } })
    fireEvent.click(screen.getByRole('button', { name: 'Load request finance' }))
    await screen.findByLabelText('fixture_seen')
    expect(screen.getByLabelText('fixture_seen').checked).toBe(false)
    fireEvent.change(screen.getByLabelText('Review stage'), { target: { value: 'pickup' } })
    fireEvent.click(screen.getByLabelText('fixture_seen'))
    fireEvent.change(screen.getByLabelText('Synthetic original'), { target: { value: 'seen' } })
    fireEvent.change(screen.getByLabelText('Requester outcome'), { target: { value: 'verified' } })
    fireEvent.change(screen.getByLabelText('Requester policy reference'), { target: { value: 'SYNTHETIC-policy' } })
    fireEvent.click(screen.getByRole('button', { name: 'Record requester outcome' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledOnce())
    expect(api.post.mock.calls[0][1]).toMatchObject({ request_id: 11, stage: 'pickup', attendee_type: 'resident', proof_codes: ['fixture_seen'], requirements: { fixture: 'seen' }, expected_check_id: null })
    expect(api.post.mock.calls[0][1]).not.toHaveProperty('verified_identity')
  })
  it('shows unknown fees and denies implying that a service is free or payment is verified', async () => {
    render(<DocumentFinance />)
    expect(await screen.findByText('Barangay Certification', { selector: 'td' })).toBeTruthy()
    expect(screen.getByText('Not configured')).toBeTruthy()
    expect(screen.queryByText('PHP 0.00')).toBeNull()
    expect(screen.getByRole('button', { name: 'Issue verified payment record' }).disabled).toBe(true)
    expect(api.post).not.toHaveBeenCalled()
  })
  it('sends integer centavos and a new operation ID without privileged approval fields', async () => {
    render(<DocumentFinance />)
    await screen.findByText('Barangay Certification', { selector: 'td' })
    fireEvent.change(screen.getByLabelText('Document service'), { target: { value: 'Barangay Certification' } })
    fireEvent.change(screen.getByLabelText('Price in PHP'), { target: { value: '125.00' } })
    fireEvent.submit(screen.getByRole('button', { name: 'Save document price' }).closest('form'))
    await waitFor(() => expect(api.post).toHaveBeenCalledOnce())
    const [route, body] = api.post.mock.calls[0]
    expect(route).toBe('/admin/services/fees'); expect(body.amount_centavos).toBe(12500)
    expect(body.operation_id).toMatch(/^[a-f0-9]{32}$/)
    expect(Object.keys(body).sort()).toEqual(['amount_centavos', 'document_type', 'operation_id'])
  })
  it('keeps an uncertain mutation visible and never retries it automatically', async () => {
    api.post.mockRejectedValue(new Error('network uncertainty'))
    render(<DocumentFinance />)
    await screen.findByText('Barangay Certification', { selector: 'td' })
    fireEvent.change(screen.getByLabelText('Document request ID'), { target: { value: '11' } })
    fireEvent.click(screen.getByRole('button', { name: 'Load request finance' }))
    await screen.findByText(/Fee: PHP 125.00/)
    fireEvent.change(screen.getByLabelText('Trusted ledger reference'), { target: { value: 'SYNTHETIC-payment' } })
    fireEvent.click(screen.getByRole('button', { name: 'Issue verified payment record' }))
    await screen.findByText(/Operation unconfirmed/)
    expect(api.post).toHaveBeenCalledOnce()
    expect(api.post.mock.calls[0][1]).not.toHaveProperty('paid')
    expect(screen.getByRole('button', { name: 'Issue verified payment record' }).disabled).toBe(true)
    fireEvent.click(screen.getByRole('button', { name: 'Issue verified payment record' }))
    expect(api.post).toHaveBeenCalledOnce()
    expect(screen.getByRole('button', { name: 'Load request finance' }).disabled).toBe(false)
  })
  it('does not issue two mutations when submit events arrive before React renders busy state', async () => {
    api.post.mockImplementation(() => new Promise(() => {}))
    render(<DocumentFinance />)
    await screen.findByText('Barangay Certification', { selector: 'td' })
    fireEvent.change(screen.getByLabelText('Document service'), { target: { value: 'Barangay Certification' } })
    fireEvent.change(screen.getByLabelText('Price in PHP'), { target: { value: '125.00' } })
    const form = screen.getByRole('button', { name: 'Save document price' }).closest('form')
    fireEvent.submit(form); fireEvent.submit(form)
    expect(api.post).toHaveBeenCalledOnce()
  })
  it('downloads an authorized record through the existing credentialed API client without writing payment state', async () => {
    const id = 'a'.repeat(32)
    api.get.mockImplementation(path => Promise.resolve(path === '/services/receipt-pdf'
      ? { data: new Blob(['SYNTHETIC PDF transport fixture'], { type: 'application/pdf' }) }
      : { data: { data: path === '/services/fees' ? { services: [] } : { receipts: [{ id, receipt_number: 'SYNTHETIC-RECORD', request_id: 11, amount_centavos: 12500, status: 'issued' }] } } }))
    const clicked = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})
    render(<DocumentFinance />)
    fireEvent.click(await screen.findByRole('button', { name: 'Download payment PDF' }))
    await waitFor(() => expect(clicked).toHaveBeenCalledOnce())
    expect(api.get).toHaveBeenCalledWith('/services/receipt-pdf', { params: { receipt_id: id }, responseType: 'blob' })
    expect(api.post).not.toHaveBeenCalled()
    expect(URL.revokeObjectURL).toHaveBeenCalledOnce()
  })
})
