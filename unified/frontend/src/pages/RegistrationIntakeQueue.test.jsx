import { beforeEach, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import RegistrationIntakeReview from './RegistrationIntakeReview.jsx'
import { IdentityPolicyBoundary } from '../components/IdentityPolicyContext.jsx'
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
import api from '../api/axios.js'

beforeEach(() => vi.clearAllMocks())

it('distinguishes an unfinished queue read from a confirmed empty queue', async () => {
  let finish
  api.get.mockImplementationOnce(() => new Promise(resolve => { finish = resolve }))
  render(<RegistrationIntakeReview />)
  expect(screen.getByText('Loading registration submissions…')).toBeTruthy()
  expect(screen.queryByText(/No registration submissions are available/)).toBeNull()
  expect(screen.getByRole('button', { name: 'Refresh registration queue' }).disabled).toBe(true)
  finish({ data: { success: true, data: [] } })
  await screen.findByText('No registration submissions are available for this review queue.')
  expect(screen.queryByText('Loading registration submissions…')).toBeNull()
  expect(api.post).not.toHaveBeenCalled()
})

it.each([
  { success: false, data: [] },
  { success: true, data: {} },
  { success: true, data: [null] },
  { success: true, data: [{ intake_id: 'invalid', registration_status: 'pending' }] },
])('does not infer an empty queue from an invalid server response: %j', async payload => {
  api.get.mockResolvedValueOnce({ data: payload })
  render(<RegistrationIntakeReview />)
  await screen.findByRole('alert')
  expect(screen.queryByText(/No registration submissions are available/)).toBeNull()
  expect(api.post).not.toHaveBeenCalled()
})

it('only repeats a failed read after an explicit refresh and renders the returned intake', async () => {
  api.get.mockRejectedValueOnce(new Error('PRIVATE RESPONSE MUST NOT DISPLAY'))
    .mockResolvedValueOnce({ data: { success: true, data: [{ intake_id: 'a'.repeat(32), registration_status: 'pending' }] } })
  render(<RegistrationIntakeReview />)
  await screen.findByRole('alert')
  expect(api.get).toHaveBeenCalledTimes(1)
  expect(screen.queryByText('PRIVATE RESPONSE MUST NOT DISPLAY')).toBeNull()
  fireEvent.click(screen.getByRole('button', { name: 'Refresh registration queue' }))
  await screen.findByRole('button', { name: `Review intake ${'a'.repeat(32)}` })
  expect(api.get).toHaveBeenCalledTimes(2)
  expect(screen.queryByRole('alert')).toBeNull()
  expect(api.post).not.toHaveBeenCalled()
})

it('keeps restricted registration views closed without fetching the queue', () => {
  render(<IdentityPolicyBoundary restricted><RegistrationIntakeReview /></IdentityPolicyBoundary>)
  expect(api.get).not.toHaveBeenCalled()
  expect(screen.queryByRole('button', { name: 'Refresh registration queue' })).toBeNull()
  expect(screen.getByText(/Submissions are restricted pending institutional authorization/)).toBeTruthy()
  expect(api.post).not.toHaveBeenCalled()
})
