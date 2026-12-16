import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, act, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import api from '../../api/axios.js'
import DocumentQueue from './DocumentQueue.jsx'

vi.mock('../../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const requests = [
  { id: 101, resident_id: 1, resident_name: 'Resident A', user_email: 'a@example.test', document_type: 'Barangay Clearance', status: 'pending', purpose: 'A purpose' },
  { id: 202, resident_id: 2, resident_name: 'Resident B', user_email: 'b@example.test', document_type: 'Barangay Certification', status: 'pending', purpose: 'Employment Requirement' },
]
const queueResponse = { data: { success: true, data: { requests, counts: { all: 2, pending: 2 }, pagination: { page: 1, total: 2, total_pages: 1 } } } }

function deferred() {
  let resolve, reject
  const promise = new Promise((yes, no) => { resolve = yes; reject = no })
  return { promise, resolve, reject }
}

const blobResponse = (text = 'document', type = 'application/pdf') => ({ data: text, headers: { 'content-type': type } })
async function settle(task, value = blobResponse()) {
  await act(async () => { task.resolve(value); await task.promise })
}
async function fail(task, error = new Error('Old request failed')) {
  await act(async () => { task.reject(error); await task.promise.catch(() => {}) })
}
async function mountQueue() {
  const view = render(<MemoryRouter><DocumentQueue /></MemoryRouter>)
  await screen.findByText('Resident A')
  return view
}
function openRequest(index = 0) {
  fireEvent.click(screen.getAllByRole('button', { name: 'View', exact: true })[index])
}
function closeDetails() {
  const details = screen.getByText('Request Details').parentElement.parentElement.parentElement
  fireEvent.click(within(details).getByRole('button', { name: 'Close', exact: true }))
}

describe('mounted document selection ownership', () => {
  let pending
  beforeEach(() => {
    vi.restoreAllMocks()
    vi.clearAllMocks()
    pending = []
    api.get.mockImplementation((url, options) => {
      if (url === '/admin/documents/queue') return Promise.resolve(queueResponse)
      if (url === '/admin/documents/history') return Promise.resolve({ data: { success: true, data: { request_id: options.params.request_id, current_status: 'pending', history: [], history_matches_current_status: false } } })
      const request = deferred()
      pending.push({ ...request, url })
      return request.promise
    })
    let serial = 0
    URL.createObjectURL = vi.fn(() => `blob:document-${++serial}`)
    URL.revokeObjectURL = vi.fn()
    vi.spyOn(window, 'open').mockImplementation(() => null)
  })

  it('opens authorized document pricing inside the existing Document Management queue', async () => {
    const originalGet = api.get.getMockImplementation()
    api.get.mockImplementation((url, options) => url === '/services/fees'
      ? Promise.resolve({ data: { data: { can_configure: true, services: [{ document_type: 'Certificate of Indigency', fee: { amount_centavos: 0, policy_ref: 'FICTIONAL' } }] } } })
      : originalGet(url, options))
    await mountQueue()
    expect(api.get.mock.calls.some(([url]) => url === '/services/fees')).toBe(false)
    fireEvent.click(screen.getByRole('button', { name: 'Manage document prices' }))
    expect(await screen.findByText('PHP 0.00')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Save document price' })).toBeTruthy()
    expect(api.post).not.toHaveBeenCalled()
  })
  it('keeps existing requests readable while missing policy blocks decisions and generation', async () => {
    const originalGet = api.get.getMockImplementation()
    api.get.mockImplementation((url, options) => url === '/admin/documents/queue'
      ? Promise.resolve({ data: { success: true, data: { ...queueResponse.data.data,
        document_policy_configured: false,
        requests: requests.map(row => ({ ...row, document_actions_available: false, document_policy_configured: false })) } } })
      : originalGet(url, options))
    await mountQueue()
    expect(screen.getByText(/Existing requests are available for review/)).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Approve', exact: true })).toBeNull()
    openRequest()
    const details = screen.getByText('Request Details').parentElement.parentElement.parentElement
    await waitFor(() => expect(within(details).getByRole('button', { name: 'Approve', exact: true }).disabled).toBe(true))
    expect(within(details).getByRole('button', { name: 'Preview PDF', exact: true }).disabled).toBe(true)
    expect(within(details).getByRole('button', { name: 'Print', exact: true }).disabled).toBe(true)
    expect(within(details).getByRole('button', { name: 'Close', exact: true }).disabled).toBe(false)
    expect(api.post).not.toHaveBeenCalled()
  })

  it('keeps B certification PDF when B succeeds first and A succeeds last', async () => {
    const buttonName = 'Preview PDF'
    const artifactLabel = 'Barangay Clearance PDF'
    const contentType = 'application/pdf'
    await mountQueue()
    openRequest()
    fireEvent.click(screen.getByRole('button', { name: buttonName, exact: true }))
    openRequest(1)
    expect(screen.queryByRole('button', { name: 'Generate / Preview Clearance' })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: buttonName, exact: true }))
    expect(pending.map(({ url }) => url)).toEqual(['/admin/document-request/101/clearance-pdf', '/admin/document-request/202/certification-pdf'])
    await settle(pending[1], blobResponse('B document', contentType))
    const currentArtifact = screen.getByLabelText(artifactLabel, { selector: 'object' })
    expect(currentArtifact.getAttribute('data')).toBe('blob:document-1')
    await settle(pending[0], blobResponse('A document', contentType))
    expect(screen.getByLabelText(artifactLabel, { selector: 'object' })).toBe(currentArtifact)
    expect(currentArtifact.getAttribute('data')).toBe('blob:document-1')
    expect(URL.createObjectURL).toHaveBeenCalledTimes(1)
    expect(URL.revokeObjectURL).not.toHaveBeenCalledWith('blob:document-1')
    expect(screen.getByRole('link', { name: 'Open PDF' }).getAttribute('href')).toBe('blob:document-1')
  })

  function startOverlappingPdfs() {
    const button = screen.getByRole('button', { name: 'Preview PDF', exact: true })
    // Dispatch both events in one batch, before the next render disables the
    // control. The API deliberately ignores abort to exercise generation guards.
    act(() => {
      button.dispatchEvent(new MouseEvent('click', { bubbles: true }))
      button.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    })
    expect(pending.map(({ url }) => url)).toEqual([
      '/admin/document-request/101/clearance-pdf',
      '/admin/document-request/101/clearance-pdf',
    ])
  }

  it.each(['success', 'error'])('ignores older same-selection PDF %s while its replacement is loading', async (result) => {
    await mountQueue()
    openRequest()
    startOverlappingPdfs()
    if (result === 'success') await settle(pending[0], blobResponse('older PDF'))
    else await fail(pending[0], new Error('Older PDF denied'))
    expect(screen.getByRole('button', { name: /Generating PDF/ }).disabled).toBe(true)
    expect(screen.queryByText('Older PDF denied')).toBeNull()
    expect(screen.queryByLabelText('Barangay Clearance PDF', { selector: 'object' })).toBeNull()
    expect(URL.createObjectURL).not.toHaveBeenCalled()
    await settle(pending[1], blobResponse('newer PDF'))
    expect(screen.getByLabelText('Barangay Clearance PDF', { selector: 'object' }).getAttribute('data')).toBe('blob:document-1')
    expect(screen.getByRole('button', { name: 'Preview PDF', exact: true }).disabled).toBe(false)
    expect(URL.createObjectURL).toHaveBeenCalledTimes(1)
  })

  it('keeps the newer same-selection PDF when the older generation succeeds last', async () => {
    await mountQueue()
    openRequest()
    startOverlappingPdfs()
    await settle(pending[1], blobResponse('newer PDF'))
    const artifact = screen.getByLabelText('Barangay Clearance PDF', { selector: 'object' })
    const downloadLink = screen.getByRole('link', { name: 'Open PDF' })
    await settle(pending[0], blobResponse('older PDF'))
    expect(screen.getByLabelText('Barangay Clearance PDF', { selector: 'object' })).toBe(artifact)
    expect(artifact.getAttribute('data')).toBe('blob:document-1')
    expect(screen.getByRole('link', { name: 'Open PDF' })).toBe(downloadLink)
    expect(downloadLink.getAttribute('href')).toBe('blob:document-1')
    expect(URL.createObjectURL).toHaveBeenCalledTimes(1)
    expect(URL.revokeObjectURL).not.toHaveBeenCalledWith('blob:document-1')
  })

  it('discards a pending clearance preview after selecting a certification request', async () => {
    await mountQueue()
    openRequest()
    fireEvent.click(screen.getByRole('button', { name: 'Generate / Preview Clearance' }))
    openRequest(1)
    expect(screen.queryByRole('button', { name: 'Generate / Preview Clearance' })).toBeNull()
    expect(pending.map(({ url }) => url)).toEqual(['/admin/document-request/101/clearance-preview'])
    await settle(pending[0], blobResponse('A svg', 'image/svg+xml'))
    expect(screen.queryByLabelText('Barangay Clearance preview', { selector: 'object' })).toBeNull()
    expect(screen.getAllByText('Barangay Certification')).toHaveLength(2)
  })

  it('does not show a stale error or clear B PDF loading when A rejects', async () => {
    await mountQueue()
    openRequest()
    fireEvent.click(screen.getByRole('button', { name: 'Preview PDF' }))
    openRequest(1)
    fireEvent.click(screen.getByRole('button', { name: 'Preview PDF' }))
    await fail(pending[0])
    expect(screen.queryByText('Old request failed')).toBeNull()
    expect(screen.getByRole('button', { name: /Generating PDF/ }).disabled).toBe(true)
    await settle(pending[1])
    expect(screen.getByRole('link', { name: 'Open PDF' }).getAttribute('href')).toBe('blob:document-1')
  })

  it('discards an error whose JSON decoding finishes after selecting B', async () => {
    const decoded = deferred()
    const errorBlob = new Blob(['{}'], { type: 'application/json' })
    errorBlob.text = vi.fn(() => decoded.promise)
    await mountQueue()
    openRequest()
    fireEvent.click(screen.getByRole('button', { name: 'Preview PDF' }))
    await fail(pending[0], { response: { data: errorBlob, headers: { 'content-type': 'application/json' } } })
    openRequest(1)
    await act(async () => { decoded.resolve(JSON.stringify({ message: 'A decoded error', data: { missing_fields: ['A address'] } })); await decoded.promise })
    expect(screen.queryByText(/A decoded error/)).toBeNull()
    expect(screen.getByRole('button', { name: 'Preview PDF' }).disabled).toBe(false)
  })

  it.each(['preview', 'pdf', 'print'])('invalidates pending %s on close and reopening the same request', async (mode) => {
    await mountQueue()
    openRequest()
    fireEvent.click(screen.getByRole('button', { name: mode === 'preview' ? 'Generate / Preview Clearance' : mode === 'pdf' ? 'Preview PDF' : 'Print', exact: true }))
    closeDetails()
    openRequest()
    await settle(pending[0])
    expect(screen.queryByLabelText('Barangay Clearance preview', { selector: 'object' })).toBeNull()
    expect(screen.queryByLabelText('Barangay Clearance PDF', { selector: 'object' })).toBeNull()
    expect(window.open).not.toHaveBeenCalled()
    expect(URL.createObjectURL).not.toHaveBeenCalled()
    expect(screen.getByRole('button', { name: 'Preview PDF' }).disabled).toBe(false)
  })

  it('cannot print A cached PDF under B details and revokes the old URL', async () => {
    await mountQueue()
    openRequest()
    fireEvent.click(screen.getByRole('button', { name: 'Preview PDF' }))
    await settle(pending[0])
    const priorLink = screen.getByRole('link', { name: 'Open PDF' })
    expect(priorLink.getAttribute('href')).toBe('blob:document-1')
    openRequest(1)
    expect(screen.queryByRole('link', { name: 'Open PDF' })).toBeNull()
    expect(priorLink.isConnected).toBe(false)
    // A saved anchor cannot retain a live blob after its owner is dismissed.
    expect(URL.revokeObjectURL).toHaveBeenCalledWith(priorLink.getAttribute('href'))
    fireEvent.click(screen.getByRole('button', { name: 'Print', exact: true }))
    expect(pending[1].url).toBe('/admin/document-request/202/certification-pdf')
    expect(window.open).not.toHaveBeenCalled()
    await settle(pending[1])
    expect(window.open).toHaveBeenCalledWith('blob:document-2', '_blank', 'noopener,noreferrer')
  })

  it('does not open a completed print after switching to B', async () => {
    await mountQueue()
    openRequest()
    fireEvent.click(screen.getByRole('button', { name: 'Print', exact: true }))
    openRequest(1)
    await settle(pending[0])
    expect(window.open).not.toHaveBeenCalled()
    expect(screen.queryByLabelText('Barangay Clearance PDF', { selector: 'object' })).toBeNull()
  })

  it('clears previous resident content before a replacement PDF fails', async () => {
    await mountQueue()
    openRequest()
    fireEvent.click(screen.getByRole('button', { name: 'Preview PDF' }))
    await settle(pending[0])
    fireEvent.click(screen.getByRole('button', { name: 'Preview PDF' }))
    expect(screen.queryByRole('link', { name: 'Open PDF' })).toBeNull()
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:document-1')
    await fail(pending[1], new Error('PDF denied'))
    expect(screen.queryByLabelText('Barangay Clearance PDF', { selector: 'object' })).toBeNull()
    expect(screen.getByText('PDF denied')).toBeTruthy()
  })

  it('revokes URLs on close and unmount, without creating URLs from unmounted responses', async () => {
    const view = await mountQueue()
    openRequest()
    fireEvent.click(screen.getByRole('button', { name: 'Generate / Preview Clearance' }))
    await settle(pending[0], blobResponse('svg', 'image/svg+xml'))
    closeDetails()
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:document-1')
    openRequest()
    fireEvent.click(screen.getByRole('button', { name: 'Preview PDF' }))
    view.unmount()
    await settle(pending[1])
    expect(URL.createObjectURL).toHaveBeenCalledTimes(1)
    expect(window.open).not.toHaveBeenCalled()
  })

  it('releases both displayed URLs on unmount', async () => {
    const view = await mountQueue()
    openRequest()
    fireEvent.click(screen.getByRole('button', { name: 'Generate / Preview Clearance' }))
    await settle(pending[0], blobResponse('svg', 'image/svg+xml'))
    fireEvent.click(screen.getByRole('button', { name: 'Preview PDF' }))
    await settle(pending[1])
    view.unmount()
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:document-1')
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:document-2')
  })

  it('does not close a reopened same-ID selection after an old action succeeds', async () => {
    const action = deferred()
    api.post.mockReturnValue(action.promise)
    await mountQueue()
    openRequest()
    const details = screen.getByText('Request Details').parentElement.parentElement.parentElement
    fireEvent.click(within(details).getByRole('button', { name: 'Approve', exact: true }))
    closeDetails()
    openRequest()
    await settle(action, { data: { success: true } })
    expect(screen.getByText('Request #101')).toBeTruthy()
  })

  it('keeps B details open when an inline action for A succeeds', async () => {
    const action = deferred()
    api.post.mockReturnValue(action.promise)
    await mountQueue()
    openRequest(1)
    const rowA = screen.getAllByRole('row')[1]
    fireEvent.click(within(rowA).getByRole('button', { name: 'Approve', exact: true }))
    await settle(action, { data: { success: true } })
    expect(screen.getByText('Request #202')).toBeTruthy()
  })

  it.each(['success', 'conflict'])('late A action %s never closes B details', async (result) => {
    const action = deferred()
    api.post.mockReturnValue(action.promise)
    await mountQueue()
    openRequest()
    const details = screen.getByText('Request Details').parentElement.parentElement.parentElement
    fireEvent.click(within(details).getByRole('button', { name: 'Approve', exact: true }))
    expect(api.post).toHaveBeenCalledWith('/admin/documents/101/approve', { expected_status: 'pending', admin_notes: '' })
    closeDetails()
    openRequest(1)
    if (result === 'success') await settle(action, { data: { success: true } })
    else await fail(action, { response: { status: 409, data: { message: 'A changed elsewhere' } } })
    await waitFor(() => expect(screen.getByText('Request #202')).toBeTruthy())
    expect(screen.queryByText('A changed elsewhere')).toBeNull()
  })
})
