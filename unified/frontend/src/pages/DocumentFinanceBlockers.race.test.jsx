import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import DocumentFinance from './DocumentFinance.jsx'
import { cashCollectionBlockers } from '../admin/payments/financeBlockers.js'
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('../context/useAuth.jsx', () => ({ useAuth: () => ({ user: { role: 'admin', verification_status: 'verified' }, loading: false }) }))
import api from '../api/axios.js'

// Every disabled finance control must say why it is disabled. The server stays
// authoritative; these reasons only mirror the conditions the page already applies.
let summary, processing
beforeEach(() => {
  summary = { request_id: 11, request_status: 'ready_for_pickup', amount_centavos: 12500, cashier_enabled: true, can_record_cash: true, receipt: null, requester_outcome: 'verified' }
  processing = { outcome: 'verified', current_context: true }
  api.get.mockReset(); api.post.mockReset()
  api.get.mockImplementation(path => Promise.resolve({ data: { data: path === '/services/fees'
    ? { can_configure: false, services: [{ document_type: 'Barangay Certification', fee: { amount_centavos: 12500, policy_ref: 'FICTIONAL' } }] }
    : path === '/services/request-summary' ? summary
      : path === '/services/document-review' ? { policy: { configured: true }, latest_checks: { processing } }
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
const cashButton = () => screen.getByRole('button', { name: 'Confirm physical payment and issue digital receipt' })
const reasons = () => {
  const id = cashButton().getAttribute('aria-describedby')
  return id ? [...document.getElementById(id).querySelectorAll('li')].map(li => li.textContent) : []
}

describe('cashCollectionBlockers', () => {
  const ready = { summary: { request_status: 'ready_for_pickup', can_record_cash: true, receipt: null }, processingReady: true, cashAmount: '125.00', cashConfirmed: true, mutationBlocked: false }
  it('returns no reasons when every condition is met', () => {
    expect(cashCollectionBlockers(ready)).toEqual([])
  })
  it('names each unmet condition independently', () => {
    expect(cashCollectionBlockers({ ...ready, summary: { ...ready.summary, can_record_cash: false } })).toEqual(['This account does not have cashier and receipt permissions.'])
    expect(cashCollectionBlockers({ ...ready, summary: { ...ready.summary, request_status: 'processing' } })).toEqual(['The document is processing; cash is recorded when it is ready for pickup.'])
    expect(cashCollectionBlockers({ ...ready, summary: { ...ready.summary, receipt: { id: 'r1' } } })).toEqual(['A payment record already exists for this request.'])
    expect(cashCollectionBlockers({ ...ready, processingReady: false })).toEqual(['Record a verified requester check for processing first.'])
    expect(cashCollectionBlockers({ ...ready, cashAmount: '' })).toEqual(['Enter the cash received.'])
    expect(cashCollectionBlockers({ ...ready, cashConfirmed: false })).toEqual(['Tick the confirmation that you actually received the cash.'])
    expect(cashCollectionBlockers({ ...ready, mutationBlocked: true })).toEqual(['An earlier operation is unconfirmed; reconcile it first.'])
  })
})

describe('explained disabled finance controls', () => {
  it('lists the missing staff steps beside the disabled cash button, then clears them', async () => {
    await load()
    expect(cashButton().disabled).toBe(true)
    expect(reasons()).toEqual(['Enter the cash received.', 'Tick the confirmation that you actually received the cash.'])
    fireEvent.change(screen.getByLabelText('Cash received in PHP'), { target: { value: '125.00' } })
    fireEvent.click(screen.getByRole('checkbox', { name: /I actually received/ }))
    expect(cashButton().disabled).toBe(false)
    expect(cashButton().hasAttribute('aria-describedby')).toBe(false)
  })
  it('explains a missing cashier permission instead of a silent disabled button', async () => {
    summary.can_record_cash = false
    await load()
    fireEvent.change(screen.getByLabelText('Cash received in PHP'), { target: { value: '125.00' } })
    fireEvent.click(screen.getByRole('checkbox', { name: /I actually received/ }))
    expect(cashButton().disabled).toBe(true)
    expect(reasons()).toEqual(['This account does not have cashier and receipt permissions.'])
  })
  it('explains document status and requester-check prerequisites', async () => {
    summary.request_status = 'approved'; processing = { outcome: 'manual_review', current_context: true }
    await load()
    expect(reasons()).toContain('The document is approved; cash is recorded when it is ready for pickup.')
    expect(reasons()).toContain('Record a verified requester check for processing first.')
  })
  it('gives the requester policy reference a visible label and explains the eligibility prerequisite', async () => {
    processing = { outcome: 'manual_review', current_context: true }
    await load()
    expect(screen.getByText('Approved requester policy reference', { selector: 'label, label *' })).toBeTruthy()
    const evaluate = screen.getByRole('button', { name: 'Evaluate using approved eligibility source' })
    expect(evaluate.disabled).toBe(true)
    expect(document.getElementById(evaluate.getAttribute('aria-describedby')).textContent).toMatch(/verified requester check for processing/)
    const record = screen.getByRole('button', { name: 'Record requester outcome' })
    expect(record.disabled).toBe(true)
    expect(document.getElementById(record.getAttribute('aria-describedby')).textContent).toMatch(/policy reference/)
  })
})
