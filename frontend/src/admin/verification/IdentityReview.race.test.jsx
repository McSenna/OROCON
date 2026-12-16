import { act, fireEvent, render, screen, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { VerificationReviewDialogs } from './VerificationReviewDialogs.jsx'
import VerificationDetailModal from './VerificationDetailModal.jsx'
import AutoApprovalReview from './AutoApprovalReview.jsx'
import EnrichmentReview from './EnrichmentReview.jsx'
import api from '../../api/axios.js'

vi.mock('../../api/axios.js', () => ({ default: { defaults: { baseURL: '/api' }, get: vi.fn(), post: vi.fn() } }))
const deferred = () => {
  let resolve, reject
  const promise = new Promise((yes, no) => { resolve = yes; reject = no })
  return { promise, resolve, reject }
}
const success = (data = {}) => ({ data: { success: true, data } })
const settle = async (request, value, reject = false) => act(async () => { request[reject ? 'reject' : 'resolve'](value) })
const detail = (id, extra = {}) => success({ verification: { id, user_id: id + 100, user_name: `Applicant ${id}`, ...extra } })

beforeEach(() => {
  vi.clearAllMocks()
  api.get.mockReset()
  api.post.mockReset()
  URL.createObjectURL = vi.fn(() => 'blob:secured')
  URL.revokeObjectURL = vi.fn()
})

describe('manual identity decision lifecycle', () => {
  it.each(['success', 'failure'])('ignores A decision %s after selecting B', async (outcome) => {
    const request = deferred()
    api.post.mockReturnValue(request.promise)
    const onClose = vi.fn(), onSuccess = vi.fn()
    const view = render(<VerificationReviewDialogs open mode="reject" verificationId={1} onClose={onClose} onSuccess={onSuccess} />)
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'A audit reason' } })
    fireEvent.click(screen.getByRole('button', { name: 'Reject', exact: true }))
    view.rerender(<VerificationReviewDialogs open mode="approve" verificationId={2} onClose={onClose} onSuccess={onSuccess} />)
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'B notes' } })
    await settle(request, outcome === 'success' ? success() : new Error('A denied'), outcome === 'failure')
    expect(screen.getByRole('textbox').value).toBe('B notes')
    expect(screen.queryByText('A denied')).toBeNull()
    expect(onClose).not.toHaveBeenCalled()
    expect(onSuccess).not.toHaveBeenCalled()
    expect(api.post).toHaveBeenCalledWith('/face/review/reject', { verification_id: 1, review_notes: 'A audit reason' })
  })

  it('does not close a reopened same-record dialog after the previous request finishes', async () => {
    const request = deferred()
    api.post.mockReturnValue(request.promise)
    const onClose = vi.fn()
    const view = render(<VerificationReviewDialogs open mode="approve" verificationId={1} onClose={onClose} />)
    fireEvent.click(screen.getByRole('button', { name: 'Approve', exact: true }))
    view.rerender(<VerificationReviewDialogs open={false} mode="approve" verificationId={1} onClose={onClose} />)
    view.rerender(<VerificationReviewDialogs open mode="approve" verificationId={1} onClose={onClose} />)
    await settle(request, success())
    expect(screen.getByRole('dialog')).toBeTruthy()
    expect(onClose).not.toHaveBeenCalled()
  })

  it('keeps a pending approval from racing a rejection of the same submission', async () => {
    const request = deferred()
    api.post.mockReturnValue(request.promise)
    const view = render(<VerificationReviewDialogs open mode="approve" verificationId={1} />)
    fireEvent.click(screen.getByRole('button', { name: 'Approve', exact: true }))
    view.rerender(<VerificationReviewDialogs open mode="reject" verificationId={1} />)
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'Conflicting decision' } })
    fireEvent.click(screen.getByRole('button', { name: 'Reject', exact: true }))
    expect(api.post).toHaveBeenCalledTimes(1)
    await settle(request, success())
  })

  it('preserves rejection notes and masterlist approval policy', () => {
    const view = render(<VerificationReviewDialogs open mode="reject" verificationId={1} />)
    fireEvent.click(screen.getByRole('button', { name: 'Reject', exact: true }))
    expect(screen.getByText('Review notes are required for rejection.')).toBeTruthy()
    expect(api.post).not.toHaveBeenCalled()
    view.rerender(<VerificationReviewDialogs open mode="approve" verificationId={1} approvalBlocked />)
    expect(screen.getByRole('button', { name: 'Approve', exact: true }).disabled).toBe(true)
    expect(api.post).not.toHaveBeenCalled()
  })

  it('keeps B pending when A finishes and commits only B callbacks', async () => {
    const a = deferred(), b = deferred()
    api.post.mockReturnValueOnce(a.promise).mockReturnValueOnce(b.promise)
    const onClose = vi.fn(), onSuccess = vi.fn()
    const view = render(<VerificationReviewDialogs open mode="approve" verificationId={1} onClose={onClose} onSuccess={onSuccess} />)
    fireEvent.click(screen.getByRole('button', { name: 'Approve', exact: true }))
    view.rerender(<VerificationReviewDialogs open mode="reject" verificationId={2} onClose={onClose} onSuccess={onSuccess} />)
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'B audit reason' } })
    fireEvent.click(screen.getByRole('button', { name: 'Reject', exact: true }))
    await settle(a, success())
    expect(screen.getByRole('button', { name: /Saving/ }).disabled).toBe(true)
    expect(onClose).not.toHaveBeenCalled()
    await settle(b, success())
    expect(onSuccess).toHaveBeenCalledExactlyOnceWith({ verificationId: 2, mode: 'reject' })
    expect(onClose).toHaveBeenCalledTimes(1)
    expect(api.post.mock.calls[1]).toEqual(['/face/review/reject', { verification_id: 2, review_notes: 'B audit reason' }])
  })

  it('does not notify a parent after unmount', async () => {
    const request = deferred()
    api.post.mockReturnValue(request.promise)
    const onClose = vi.fn(), onSuccess = vi.fn()
    const view = render(<VerificationReviewDialogs open mode="approve" verificationId={1} onClose={onClose} onSuccess={onSuccess} />)
    fireEvent.click(screen.getByRole('button', { name: 'Approve', exact: true }))
    view.unmount()
    await settle(request, success())
    expect(onClose).not.toHaveBeenCalled()
    expect(onSuccess).not.toHaveBeenCalled()
  })
})

describe('identity detail lifecycle', () => {
  it('rejects a detail payload for a different submission before fetching evidence', async () => {
    api.get.mockResolvedValue(detail(1))
    render(<VerificationDetailModal open logId={2} />)
    await screen.findByText(/Could not load|does not match|different submission/i)
    expect(screen.queryByText('Applicant 1')).toBeNull()
    expect(api.get).toHaveBeenCalledTimes(1)
  })

  it('ignores late A detail and evidence after switching to B', async () => {
    const old = deferred()
    api.get.mockImplementation((path) => path === '/face/detail/1' ? old.promise : path.startsWith('/face/detail/') ? Promise.resolve(detail(2)) : Promise.resolve({ data: new Blob(['B']) }))
    const view = render(<VerificationDetailModal open logId={1} />)
    view.rerender(<VerificationDetailModal open logId={2} />)
    await screen.findByText('Applicant 2')
    await settle(old, detail(1))
    expect(screen.queryByText('Applicant 1')).toBeNull()
    expect(screen.getByText('Applicant 2')).toBeTruthy()
    expect(api.get.mock.calls.some(([path]) => path === '/face/selfie/1')).toBe(false)
  })

  it('does not let an old account action refresh the newly opened submission', async () => {
    const request = deferred()
    api.post.mockReturnValue(request.promise)
    api.get.mockImplementation((path) => path.startsWith('/face/detail/') ? Promise.resolve(detail(Number(path.split('/').at(-1)), { verification_status: 'auto_approved' })) : Promise.resolve({ data: new Blob() }))
    const view = render(<VerificationDetailModal open logId={1} />)
    await screen.findByText('Applicant 1')
    fireEvent.click(screen.getByRole('button', { name: /Suspend/ }))
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'A dispute' } })
    fireEvent.click(screen.getByRole('button', { name: 'Confirm suspension' }))
    view.rerender(<VerificationDetailModal open logId={2} />)
    await screen.findByText('Applicant 2')
    fireEvent.click(screen.getByRole('button', { name: /Suspend/ }))
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'B dispute' } })
    await settle(request, success())
    expect(screen.getByRole('textbox').value).toBe('B dispute')
    expect(api.get.mock.calls.filter(([path]) => path === '/face/detail/2')).toHaveLength(1)
  })

  it.each([1, 2])('locks the same account through close/reopen on submission %s until its old action settles', async (nextId) => {
    const request = deferred()
    let accountStatus = 'active'
    api.post.mockReturnValueOnce(request.promise).mockResolvedValue(success())
    api.get.mockImplementation((path) => path.startsWith('/face/detail/')
      ? Promise.resolve(detail(Number(path.split('/').at(-1)), { user_id: 101, verification_status: 'auto_approved', account_verification_status: accountStatus, matched_resident_id: 501 }))
      : Promise.resolve({ data: new Blob() }))
    const view = render(<VerificationDetailModal open logId={1} />)
    await screen.findByText('Applicant 1')
    fireEvent.click(screen.getByRole('button', { name: /Suspend/ }))
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'Origin suspension reason' } })
    fireEvent.click(screen.getByRole('button', { name: 'Confirm suspension' }))
    view.rerender(<VerificationDetailModal open={false} logId={1} />)
    accountStatus = 'suspended'
    view.rerender(<VerificationDetailModal open logId={nextId} />)
    await screen.findByText(`Applicant ${nextId}`)
    fireEvent.click(screen.getByRole('button', { name: /Release disputed link/ }))
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'New release reason' } })
    fireEvent.click(screen.getByRole('button', { name: 'Confirm release' }))
    await act(async () => {})
    expect(api.post).toHaveBeenCalledTimes(1)
    await settle(request, success())
    expect(screen.getByRole('textbox').value).toBe('New release reason')
    fireEvent.click(screen.getByRole('button', { name: 'Confirm release' }))
    await act(async () => {})
    expect(api.post).toHaveBeenLastCalledWith('/admin/auto-approval/release', { user_id: 101, resident_id: 501, reason: 'New release reason' })
    expect(api.post).toHaveBeenCalledTimes(2)
  })

  it('ignores A secured image after switching and revokes only owned B previews on close', async () => {
    const selfieA = deferred()
    URL.createObjectURL.mockReturnValueOnce('blob:B-selfie').mockReturnValueOnce('blob:B-id')
    api.get.mockImplementation((path) => {
      if (path.startsWith('/face/detail/')) return Promise.resolve(detail(Number(path.split('/').at(-1))))
      if (path === '/face/selfie/1') return selfieA.promise
      return Promise.resolve({ data: new Blob(['B evidence']) })
    })
    const view = render(<VerificationDetailModal open logId={1} />)
    await act(async () => {})
    view.rerender(<VerificationDetailModal open logId={2} />)
    await screen.findByText('Applicant 2')
    expect(screen.getByAltText('Government ID preview').getAttribute('src')).toBe('blob:B-id')
    await settle(selfieA, { data: new Blob(['A evidence']) })
    expect(URL.createObjectURL).toHaveBeenCalledTimes(2)
    expect(screen.getByAltText('Submitted reference identity evidence').getAttribute('src')).toBe('blob:B-selfie')
    expect(URL.revokeObjectURL).not.toHaveBeenCalled()
    view.rerender(<VerificationDetailModal open={false} logId={2} />)
    expect(URL.revokeObjectURL.mock.calls).toEqual([['blob:B-selfie'], ['blob:B-id']])
  })

  it.each(['close', 'unmount'])('ignores a pending detail after %s even when the request ignores abort', async (action) => {
    const request = deferred()
    api.get.mockReturnValue(request.promise)
    const view = render(<VerificationDetailModal open logId={1} />)
    const signal = api.get.mock.calls[0][1].signal
    if (action === 'close') view.rerender(<VerificationDetailModal open={false} logId={1} />)
    else view.unmount()
    expect(signal.aborted).toBe(true)
    await settle(request, detail(1))
    expect(screen.queryByRole('dialog')).toBeNull()
    expect(URL.createObjectURL).not.toHaveBeenCalled()
    expect(api.get).toHaveBeenCalledTimes(1)
  })
})

describe('related identity action panels', () => {
  it('clears a pending enrichment editor on filter change without stranding or overwriting the next editor', async () => {
    const request = deferred()
    api.post.mockReturnValueOnce(request.promise).mockResolvedValue(success())
    api.get.mockResolvedValue(success({ proposals: [{ id: 1, first_name: 'Person 1', field_name: 'address', status: 'pending' }] }))
    render(<EnrichmentReview />)
    await screen.findByRole('listitem')
    fireEvent.click(screen.getByRole('button', { name: /Approve/ }))
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'Before filter' } })
    fireEvent.click(screen.getByRole('button', { name: 'Confirm apply' }))
    fireEvent.change(screen.getByRole('combobox', { name: 'Proposal status filter' }), { target: { value: '' } })
    await screen.findByRole('listitem')
    expect(screen.queryByRole('button', { name: /Working/ })).toBeNull()
    expect(screen.queryByRole('textbox')).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: /Reject/ }))
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'After filter' } })
    await settle(request, success())
    expect(screen.getByRole('textbox').value).toBe('After filter')
    expect(screen.getByRole('button', { name: 'Confirm reject' }).disabled).toBe(false)
    fireEvent.click(screen.getByRole('button', { name: 'Confirm reject' }))
    await act(async () => {})
    expect(api.post).toHaveBeenLastCalledWith('/admin/enrichment/reject', { history_id: 1, reason: 'After filter' })
  })

  it.each([['automatic', 'success'], ['automatic', 'failure'], ['enrichment', 'success'], ['enrichment', 'failure']])('keeps the newer %s reason when A completes with %s', async (kind, outcome) => {
    const request = deferred()
    api.post.mockReturnValue(request.promise)
    const automatic = kind === 'automatic'
    api.get.mockResolvedValue(success(automatic ? { approvals: [1, 2].map((id) => ({ user_id: id, user_name: `Person ${id}` })) } : { proposals: [1, 2].map((id) => ({ id, first_name: `Person ${id}`, field_name: 'address', status: 'pending' })) }))
    render(automatic ? <AutoApprovalReview /> : <EnrichmentReview />)
    const panels = await screen.findAllByRole('listitem')
    fireEvent.click(within(panels[0]).getByRole('button', { name: automatic ? /Suspend/ : /Approve/ }))
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'A reason' } })
    fireEvent.click(screen.getByRole('button', { name: automatic ? 'Confirm suspension' : 'Confirm apply' }))
    fireEvent.click(within(panels[1]).getByRole('button', { name: automatic ? /Suspend/ : /Approve/ }))
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'B reason' } })
    await settle(request, outcome === 'success' ? success() : new Error('A action failed'), outcome === 'failure')
    expect(screen.getByRole('textbox').value).toBe('B reason')
    expect(screen.queryByText('A action failed')).toBeNull()
    expect(screen.getByRole('button', { name: automatic ? 'Confirm suspension' : 'Confirm apply' }).disabled).toBe(false)
  })
})
