import { act, fireEvent, render, screen } from '@testing-library/react'
import { beforeEach, expect, it, vi } from 'vitest'
import RegistrationResolutionPanel from './RegistrationResolutionPanel.jsx'
import VerificationDetailModal from './VerificationDetailModal.jsx'
import VerificationQueue from './VerificationQueue.jsx'
import api from '../../api/axios.js'

vi.mock('../../api/axios.js', () => ({ default: { defaults: { baseURL: '/api' }, get: vi.fn(), post: vi.fn() } }))
const success = (data) => ({ data: { success: true, data } })
const context = (id) => success({ verification_id: id, revision: 'a'.repeat(64), current_classification: 'ambiguous_match', candidates: [
  { id: 101, first_name: 'Synthetic', last_name: 'Applicant', masterlist_status: 'active', record_source: 'admin_entry', linked: true, eligible: false },
  { id: 102, first_name: 'Synthetic', last_name: 'Applicant', masterlist_status: 'inactive', record_source: 'existing_system', linked: false, eligible: false },
  { id: 103, first_name: 'Synthetic', last_name: 'Applicant', masterlist_status: 'active', record_source: 'admin_entry', linked: false, eligible: true },
] })
const deferred = () => { let resolve; const promise = new Promise((yes) => { resolve = yes }); return { promise, resolve } }
beforeEach(() => { api.get.mockReset(); api.post.mockReset(); api.get.mockImplementation((_, opts) => Promise.resolve(context(opts.params.verification_id))) })

it('shows current candidates with reasons why linking remains blocked', async () => {
  render(<RegistrationResolutionPanel logId={30} />)
  expect(await screen.findByText(/Record #101/)).toBeTruthy()
  expect(screen.getByText(/Already linked/)).toBeTruthy()
  expect(screen.getByText(/Inactive/)).toBeTruthy()
  expect(screen.getByText(/Active and unlinked/)).toBeTruthy()
  expect(screen.queryByRole('button', { name: /approve|link candidate/i })).toBeNull()
  fireEvent.click(screen.getByRole('button', { name: 'Keep under review' }))
  expect(api.post).not.toHaveBeenCalled()
  expect(screen.getByRole('alert').textContent).toMatch(/reason/i)
})

it.each(['Keep under review', 'Reject registration'])('records %s once with the inspected revision and explicit reason', async (label) => {
  const request = deferred(), onResolved = vi.fn()
  api.post.mockReturnValue(request.promise)
  render(<RegistrationResolutionPanel logId={30} onResolved={onResolved} />)
  await screen.findByText(/Record #101/)
  fireEvent.change(screen.getByRole('textbox', { name: 'Resolution reason' }), { target: { value: 'Reviewed synthetic evidence.' } })
  fireEvent.click(screen.getByRole('button', { name: label }))
  fireEvent.click(screen.getByRole('button', { name: label }))
  expect(api.post).toHaveBeenCalledExactlyOnceWith('/face/review/resolve-registration', {
    verification_id: 30, revision: 'a'.repeat(64), reason: 'Reviewed synthetic evidence.',
    action: label === 'Keep under review' ? 'retain_under_review' : 'reject_registration',
  })
  await act(async () => request.resolve(success({ verification_id: 30, verification_status: 'under_review' })))
  expect(onResolved).toHaveBeenCalledTimes(1)
})

it('requires an explicit reload after stale or failed decisions', async () => {
  api.post.mockRejectedValue({ response: { status: 409, data: { message: 'This review changed. Reload.' } } })
  render(<RegistrationResolutionPanel logId={30} />)
  await screen.findByText(/Record #101/)
  fireEvent.change(screen.getByRole('textbox'), { target: { value: 'Reviewed evidence.' } })
  fireEvent.click(screen.getByRole('button', { name: 'Keep under review' }))
  expect((await screen.findByRole('alert')).textContent).toMatch(/review changed/)
  expect(screen.getByRole('button', { name: 'Keep under review' }).disabled).toBe(true)
  fireEvent.click(screen.getByRole('button', { name: 'Reload candidates' }))
  await screen.findByText(/Record #101/)
  expect(screen.getByRole('textbox').value).toBe('')
})

it('ignores an old candidate response after switching submissions', async () => {
  const request = deferred()
  api.get.mockReturnValueOnce(request.promise)
  const view = render(<RegistrationResolutionPanel logId={30} />)
  view.rerender(<RegistrationResolutionPanel logId={31} />)
  await screen.findByText(/Record #101/)
  await act(async () => request.resolve(context(30)))
  fireEvent.change(screen.getByRole('textbox'), { target: { value: 'Reviewed B.' } })
  api.post.mockResolvedValue(success({ verification_id: 31 }))
  fireEvent.click(screen.getByRole('button', { name: 'Keep under review' }))
  expect(api.post.mock.calls[0][1].verification_id).toBe(31)
})

it('ignores an old decision completion after switching submissions', async () => {
  const request = deferred(), onResolved = vi.fn()
  api.post.mockReturnValue(request.promise)
  const view = render(<RegistrationResolutionPanel logId={30} onResolved={onResolved} />)
  await screen.findByText(/Record #101/)
  fireEvent.change(screen.getByRole('textbox'), { target: { value: 'Reviewed A.' } })
  fireEvent.click(screen.getByRole('button', { name: 'Keep under review' }))
  view.rerender(<RegistrationResolutionPanel logId={31} onResolved={onResolved} />)
  await screen.findByText(/Record #101/)
  await act(async () => request.resolve(success({ verification_id: 30 })))
  expect(onResolved).not.toHaveBeenCalled()
})

function mockDetailApi() {
  api.get.mockImplementation((path, options) => {
    if (path === '/face/review/registration-context') return Promise.resolve(context(options.params.verification_id))
    if (path.startsWith('/face/detail/')) return Promise.resolve(success({ verification: {
      id: Number(path.split('/').at(-1)), user_id: 10, user_name: 'Synthetic Applicant',
      verification_status: 'pending', masterlist_match_status: 'ambiguous_match',
    } }))
    if (path === '/face/queue') return Promise.resolve(success({ total: 1, items: [{
      id: 30, user_id: 10, user_name: 'Synthetic Applicant', verification_status: 'pending', masterlist_match_status: 'ambiguous_match',
    }] }))
    if (path.startsWith('/face/selfie/') || path.startsWith('/face/id-image/')) return Promise.resolve({ data: new Blob(['synthetic']) })
    throw new Error(`Unexpected mocked request: ${path}`)
  })
}

it('keeps an in-flight resolution locked through closing and reopening the detail modal', async () => {
  mockDetailApi()
  const request = deferred(), onUpdated = vi.fn()
  api.post.mockReturnValue(request.promise)
  const view = render(<VerificationDetailModal open logId={30} onUpdated={onUpdated} />)
  await screen.findByText(/Record #101/)
  fireEvent.change(screen.getByRole('textbox', { name: 'Resolution reason' }), { target: { value: 'Reviewed A.' } })
  fireEvent.click(screen.getByRole('button', { name: 'Keep under review' }))
  view.rerender(<VerificationDetailModal open={false} logId={30} onUpdated={onUpdated} />)
  view.rerender(<VerificationDetailModal open logId={30} onUpdated={onUpdated} />)
  await screen.findByText(/Record #101/)
  fireEvent.change(screen.getByRole('textbox', { name: 'Resolution reason' }), { target: { value: 'Reopened reason.' } })
  fireEvent.click(screen.getByRole('button', { name: 'Reject registration' }))
  await act(async () => {})
  expect(api.post).toHaveBeenCalledTimes(1)
  await act(async () => request.resolve(success({ verification_id: 30 })))
  expect(onUpdated).not.toHaveBeenCalled()
  expect(screen.getByRole('textbox', { name: 'Resolution reason' }).value).toBe('Reopened reason.')
})

it('routes unresolved queue decisions through the candidate review and refreshes after resolution', async () => {
  mockDetailApi()
  api.post.mockResolvedValue(success({ verification_id: 30 }))
  render(<VerificationQueue />)
  fireEvent.click(await screen.findByRole('button', { name: 'More actions' }))
  expect(screen.getByRole('button', { name: 'Approval blocked' }).disabled).toBe(true)
  expect(screen.queryByRole('button', { name: 'Reject', exact: true })).toBeNull()
  fireEvent.click(screen.getByRole('button', { name: 'Resolve registration' }))
  await screen.findByText(/Record #101/)
  const before = api.get.mock.calls.filter(([path]) => path === '/face/queue').length
  fireEvent.change(screen.getByRole('textbox', { name: 'Resolution reason' }), { target: { value: 'Queue decision reason.' } })
  fireEvent.click(screen.getByRole('button', { name: 'Keep under review' }))
  await act(async () => {})
  expect(api.post.mock.calls[0][0]).toBe('/face/review/resolve-registration')
  expect(api.get.mock.calls.filter(([path]) => path === '/face/queue').length).toBeGreaterThan(before)
})
