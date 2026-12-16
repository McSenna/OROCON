import { beforeEach, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import BasicRegistrationReview from './BasicRegistrationReview.jsx'
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
import api from '../api/axios.js'
const id = 'a'.repeat(32), photo = 'b'.repeat(32), evidence = 'c'.repeat(32)
const detail = { intake_id: id, revision: 1 }
const context = { ...detail, registration_status: 'pending', manual_review_available: true, automatic_identity_approval: false,
  candidate: { id: 7, first_name: 'FICTIONAL', last_name: 'RESIDENT', birthdate: '1990-01-23' },
  evidence: [{ evidence_id: evidence, side: 'front', retention_state: 'retained' }], history: [], manual_photo: { photo_id: photo } }
const ok = data => ({ data: { success: true, data } })
beforeEach(() => {
  api.get.mockReset(); api.post.mockReset()
  api.get.mockImplementation(p => Promise.resolve(ok(p.endsWith('/basic-capabilities')
    ? { schema: 'oroconnect.basic-registration.v1', mode: 'ocr-assisted-manual', automatic_identity_approval: false, capabilities: { registration: true, manual_review: true } } : context)))
})
it('renders authorized ID and face previews together and releases both private object URLs', async () => {
  const view = render(<BasicRegistrationReview detail={detail} />)
  await screen.findByRole('button', { name: 'View authorized manual face photo' })
  api.get.mockImplementation(p => Promise.resolve({ data: new Blob(['synthetic-image'], { type: p.endsWith('basic-manual-photo') ? 'image/jpeg' : 'image/png' }) }))
  fireEvent.click(screen.getByRole('button', { name: 'View authorized front evidence' }))
  await screen.findByAltText('Authorized front identity evidence')
  fireEvent.click(screen.getByRole('button', { name: 'View authorized manual face photo' }))
  await screen.findByAltText('Authorized face photo for manual visual review')
  expect(screen.getByAltText('Authorized front identity evidence')).toBeTruthy()
  expect(api.get.mock.calls.at(-1)[1].params).toEqual({ intake_id: id, photo_id: photo })
  view.unmount(); expect(URL.revokeObjectURL).toHaveBeenCalledTimes(2)
})
it('requires the manual photo attestation and sends it only for this photo-bearing revision', async () => {
  render(<BasicRegistrationReview detail={detail} />)
  const approve = await screen.findByRole('button', { name: 'Approve basic registration' })
  fireEvent.change(screen.getByRole('textbox'), { target: { value: 'Fictional staff reviewed identity, residency and photo.' } })
  const checks = screen.getAllByRole('checkbox'); expect(checks).toHaveLength(4)
  for (const check of checks.slice(0, 3)) fireEvent.click(check)
  expect(approve.disabled).toBe(true)
  fireEvent.click(checks[3]); expect(approve.disabled).toBe(false)
  api.post.mockResolvedValue(ok({ ...detail, manual_decision: true, automatic_activation: false, biometric_verification_performed: false, registration_status: 'verified' }))
  fireEvent.click(approve); await screen.findByText(/Manual approval recorded/)
  expect(api.post.mock.calls[0][1].manual_photo_reviewed).toBe(true)
  expect(api.post).toHaveBeenCalledOnce()
})
it('denies an invalid photo response without rendering or disclosing response content', async () => {
  render(<BasicRegistrationReview detail={detail} />)
  await screen.findByRole('button', { name: 'View authorized manual face photo' })
  api.get.mockResolvedValue({ data: new Blob(['PRIVATE'], { type: 'text/html' }) })
  fireEvent.click(screen.getByRole('button', { name: 'View authorized manual face photo' }))
  await waitFor(() => expect(screen.queryByText(/Manual face photo is unavailable/i)).toBeTruthy())
  expect(screen.queryByAltText('Authorized face photo for manual visual review')).toBeNull()
  expect(URL.createObjectURL).not.toHaveBeenCalled(); expect(screen.queryByText('PRIVATE')).toBeNull()
})
