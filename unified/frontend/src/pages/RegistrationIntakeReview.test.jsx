import { beforeEach, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import RegistrationIntakeReview from './RegistrationIntakeReview.jsx'
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
import api from '../api/axios.js'
const id = 'a'.repeat(32), attempt = 'b'.repeat(32)
it('basic manual submissions do not request or depend on enhanced biometric review', async () => {
  api.get.mockImplementation(path => Promise.resolve({ data: { success: true, data: path.endsWith('/queue')
    ? [{ intake_id: id, registration_status: 'pending' }]
    : { intake_id: id, revision: 1, registration_status: 'pending', workflow_state: 'admin_review', biometric_status: 'not_required', revisions: [{ revision: 1, details: { first_name: 'FICTIONAL BASIC' } }] } } }))
  render(<RegistrationIntakeReview />)
  fireEvent.click(await screen.findByRole('button', { name: `Review intake ${id}` }))
  await screen.findByText('Manual identity and residency review. Facial comparison is not required.')
  expect(api.get.mock.calls.some(([path]) => path.endsWith('/kyc-detail'))).toBe(false)
  expect(screen.queryByRole('button', { name: 'Record manual-review task' })).toBeNull()
  expect(api.post).not.toHaveBeenCalled()
})
beforeEach(() => {
  api.get.mockImplementation(path => Promise.resolve({ data: { success: true, data: path.endsWith('/queue')
    ? [{ intake_id: id, registration_status: 'pending' }]
    : path.endsWith('/kyc-detail') ? { state: 'manual_review_required', attempt_id: attempt, attempt_version: 3, history: [{ event_code: 'provider_failed' }] }
      : { intake_id: id, revision: 1, registration_status: 'pending', workflow_state: 'awaiting_biometrics', revisions: [{ revision: 1, details: { first_name: 'FICTIONAL' } }] } } }))
  api.post.mockResolvedValue({ data: { success: true, data: { automatic_activation: false, state: 'manual_review_pending' } } })
})
it('loads the selected owned intake with no automatic mutation or approval control', async () => {
  render(<RegistrationIntakeReview />)
  fireEvent.click(await screen.findByRole('button', { name: `Review intake ${id}` }))
  await screen.findByText('FICTIONAL')
  expect(api.post).not.toHaveBeenCalled()
  expect(screen.queryByRole('button', { name: /^Approve|^Activate/ })).toBeNull()
  expect(await screen.findByText('provider_failed')).toBeTruthy()
})
it('records only a version-bound task outcome, never verified status or caller ownership', async () => {
  render(<RegistrationIntakeReview />)
  fireEvent.click(await screen.findByRole('button', { name: `Review intake ${id}` }))
  await waitFor(() => expect(screen.getByRole('button', { name: 'Record manual-review task' }).disabled).toBe(false))
  fireEvent.click(screen.getByRole('button', { name: 'Record manual-review task' }))
  await screen.findByText(/Manual-review task recorded/)
  expect(api.post).toHaveBeenCalledOnce()
  expect(api.post.mock.calls[0]).toEqual(['/admin/registration-intake/kyc-review', { attempt_id: attempt, expected_version: 3, outcome: 'additional_evidence_required', reason: 'uncertain_evidence' }])
})
it('a lost mutation response disables further writes until an explicit read reconciliation', async () => {
  api.post.mockRejectedValue(new Error('PRIVATE'))
  render(<RegistrationIntakeReview />)
  fireEvent.click(await screen.findByRole('button', { name: `Review intake ${id}` }))
  await waitFor(() => expect(screen.getByRole('button', { name: 'Record manual-review task' }).disabled).toBe(false))
  fireEvent.click(screen.getByRole('button', { name: 'Record manual-review task' }))
  await screen.findByText(/Review operation unconfirmed/)
  expect(screen.getByRole('button', { name: 'Record manual-review task' }).disabled).toBe(true)
  expect(api.post).toHaveBeenCalledOnce(); expect(screen.queryByText('PRIVATE')).toBeNull()
})
it('requests only an explicit correction scope and current revision without activation fields', async () => {
  api.post.mockResolvedValue({ data: { success: true, data: { workflow_state: 'correction_requested', automatic_activation: false } } })
  render(<RegistrationIntakeReview />)
  fireEvent.click(await screen.findByRole('button', { name: `Review intake ${id}` }))
  await screen.findByText('FICTIONAL')
  fireEvent.click(screen.getByLabelText('first_name'))
  fireEvent.change(screen.getByLabelText('Correction instruction (no ID number or sensitive evidence)'), { target: { value: 'FICTIONAL correction instruction' } })
  fireEvent.click(screen.getByRole('button', { name: 'Request same-account corrections' }))
  await screen.findByText(/Scoped corrections requested on the same account/)
  expect(api.post.mock.calls[0][0]).toBe('/admin/registration-intake/correction')
  expect(api.post.mock.calls[0][1]).toEqual({ intake_id: id, revision: 1, request_id: expect.stringMatching(/^[a-f0-9]{32}$/), fields: ['first_name'], sides: [], instruction: 'FICTIONAL correction instruction' })
})
