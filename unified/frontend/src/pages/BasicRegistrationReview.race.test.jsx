import { beforeEach, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import BasicRegistrationReview from './BasicRegistrationReview.jsx'
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
import api from '../api/axios.js'
const id = 'a'.repeat(32), detail = { intake_id: id, revision: 2 }
const policy = { schema: 'oroconnect.basic-registration.v1', mode: 'ocr-assisted-manual', capabilities: { registration: true, manual_review: true }, automatic_identity_approval: false }
const context = { intake_id: id, revision: 2, registration_status: 'pending', manual_review_available: true, automatic_identity_approval: false,
  masterlist_classification: 'possible_match', candidate: { id: 7, first_name: 'FICTIONAL', last_name: 'RESIDENT', birthdate: '1990-01-23' }, evidence: [], history: [] }
const ok = data => ({ data: { success: true, data } })
beforeEach(() => { api.get.mockReset(); api.post.mockReset(); api.get.mockImplementation(p => Promise.resolve(ok(p.endsWith('/basic-capabilities') ? policy : context))) })
it('requires explicit reason and all staff attestations before an approval', async () => {
  render(<BasicRegistrationReview detail={detail} />)
  const approve = await screen.findByRole('button', { name: 'Approve basic registration' })
  expect(approve.disabled).toBe(true); expect(api.post).not.toHaveBeenCalled()
  fireEvent.change(screen.getByRole('textbox'), { target: { value: 'FICTIONAL staff verified document and residency.' } })
  expect(approve.disabled).toBe(true)
  for (const c of screen.getAllByRole('checkbox')) fireEvent.click(c)
  expect(approve.disabled).toBe(false)
  api.post.mockResolvedValue(ok({ ...detail, manual_decision: true, automatic_activation: false, biometric_verification_performed: false, registration_status: 'verified' }))
  fireEvent.click(approve); await screen.findByText(/Manual approval recorded/)
  expect(api.post).toHaveBeenCalledOnce()
  expect(api.post.mock.calls[0]).toEqual(['/admin/registration-intake/basic-decision', { ...detail, request_id: expect.stringMatching(/^[a-f0-9]{32}$/), decision: 'approve', reason: 'FICTIONAL staff verified document and residency.', resident_id: 7, identity_document_reviewed: true, residency_verified: true, masterlist_match_confirmed: true }])
})
it('cannot approve an ambiguous match, but can submit a reasoned rejection', async () => {
  api.get.mockImplementation(p => Promise.resolve(ok(p.endsWith('/basic-capabilities') ? policy : { ...context, candidate: null })))
  render(<BasicRegistrationReview detail={detail} />)
  await screen.findByText(/No single eligible/)
  fireEvent.change(screen.getByRole('textbox'), { target: { value: 'FICTIONAL identity does not match the approved Masterlist.' } })
  for (const c of screen.getAllByRole('checkbox')) fireEvent.click(c)
  expect(screen.getByRole('button', { name: 'Approve basic registration' }).disabled).toBe(true)
  api.post.mockResolvedValue(ok({ ...detail, manual_decision: true, automatic_activation: false, biometric_verification_performed: false, registration_status: 'rejected' }))
  fireEvent.click(screen.getByRole('button', { name: 'Reject registration' })); await screen.findByText(/Manual rejection recorded/)
  expect(api.post.mock.calls[0][1].resident_id).toBeNull()
})
it('does not infer review authority when capability access is denied', async () => {
  api.get.mockRejectedValue(new Error('PRIVATE'))
  render(<BasicRegistrationReview detail={detail} />)
  await screen.findByText(/unavailable for this session/)
  expect(screen.queryByRole('button', { name: 'Approve basic registration' })).toBeNull()
  expect(screen.queryByText('PRIVATE')).toBeNull(); expect(api.post).not.toHaveBeenCalled()
})
it('binds decisions to the selected revision and stops after an uncertain mutation', async () => {
  render(<BasicRegistrationReview detail={detail} />)
  await screen.findByRole('button', { name: 'Reject registration' })
  fireEvent.change(screen.getByRole('textbox'), { target: { value: 'FICTIONAL reviewed decision awaiting response.' } })
  api.post.mockRejectedValue(new Error('PRIVATE'))
  fireEvent.click(screen.getByRole('button', { name: 'Reject registration' })); await screen.findByText(/Decision unconfirmed/)
  expect(screen.queryByRole('button', { name: 'Reject registration' })).toBeNull(); expect(api.post).toHaveBeenCalledOnce()
})
it('ignores a previous intake context that resolves after selection changes', async () => {
  let resolveOld
  api.get.mockImplementation(p => p.endsWith('/basic-capabilities') ? Promise.resolve(ok(policy)) : new Promise(resolve => { resolveOld = resolve }))
  const view = render(<BasicRegistrationReview detail={detail} />)
  await waitFor(() => expect(resolveOld).toBeTypeOf('function'))
  api.get.mockRejectedValue(new Error('PRIVATE'))
  view.rerender(<BasicRegistrationReview detail={{ intake_id: 'b'.repeat(32), revision: 1 }} />)
  resolveOld(ok(context)); await screen.findByText(/unavailable for this session/)
  expect(screen.queryByRole('button', { name: 'Approve basic registration' })).toBeNull()
})
