import { beforeEach, describe, expect, it, vi } from 'vitest'
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import api from '../../api/axios.js'
import DocumentPdfReview from './DocumentPdfReview.jsx'
vi.mock('../../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
const artifact = { artifact_id: 'a'.repeat(32), reference: 'DOC-00000001', revision: 1, issue_date: '2026-12-10', pdf_sha256: 'b'.repeat(64), state: 'draft', fields: { full_name: 'FICTIONAL RESIDENT', purpose: 'FICTIONAL TEST' } }
const response = a => ({ data: { data: { artifact: a, history: [] } } })
const button = name => screen.getByRole('button', { name, exact: true })
describe('retained PDF review and issuance boundaries', () => {
  beforeEach(() => {
    vi.restoreAllMocks(); vi.clearAllMocks()
    api.get.mockImplementation(url => Promise.resolve(url.endsWith('pdf-file') ? { data: new Blob(['%PDF-FIXTURE']) } : response(artifact)))
    URL.createObjectURL = vi.fn(() => 'blob:fictional-retained-pdf'); URL.revokeObjectURL = vi.fn()
    vi.spyOn(window, 'open').mockReturnValue(null)
  })
  it('populates read-only information without granting draft printing', async () => {
    render(<DocumentPdfReview requestId={1} onClose={() => {}} />)
    expect(await screen.findByText('FICTIONAL RESIDENT')).toBeTruthy()
    expect(button('Approve PDF content').disabled).toBe(true)
    expect(screen.queryByRole('button', { name: 'Print approved PDF' })).toBeNull()
    expect(screen.queryByDisplayValue('FICTIONAL RESIDENT')).toBeNull()
    expect(api.post).not.toHaveBeenCalled()
  })
  it('requires an actual PDF, explicit review and reason, and submits one immediate double tap', async () => {
    render(<DocumentPdfReview requestId={1} onClose={() => {}} />)
    await screen.findByText('FICTIONAL RESIDENT')
    fireEvent.click(button('Review actual PDF'))
    await waitFor(() => expect(screen.getByLabelText('Actual retained document PDF')).toBeTruthy())
    fireEvent.click(screen.getByLabelText('I reviewed this exact PDF and verified its populated information.'))
    expect(button('Approve PDF content').disabled).toBe(true)
    fireEvent.change(screen.getByLabelText('Review or correction reason'), { target: { value: 'FICTIONAL REVIEW' } })
    api.post.mockImplementation(() => new Promise(() => {}))
    fireEvent.click(button('Approve PDF content')); fireEvent.click(button('Approve PDF content'))
    expect(api.post).toHaveBeenCalledTimes(1)
    expect(api.post.mock.calls[0][1]).toMatchObject({ request_id: 1, artifact_id: artifact.artifact_id, pdf_sha256: artifact.pdf_sha256, decision: 'approve', reason: 'FICTIONAL REVIEW' })
  })
  it('reports missing stored fields without silently generating or retrying', async () => {
    api.get.mockRejectedValue({ response: { data: { message: 'Correct stored information.', data: { missing_fields: ['birthdate', 'house_no'] } } } })
    render(<DocumentPdfReview requestId={1} onClose={() => {}} />)
    expect(await screen.findByText(/Missing: birthdate, house_no/)).toBeTruthy()
    expect(api.get).toHaveBeenCalledTimes(1); expect(api.post).not.toHaveBeenCalled()
  })
  it('aborts a closing preview and never creates its late blob URL', async () => {
    let resolve, signal
    api.get.mockImplementation((url, options) => url.endsWith('pdf-file') ? (signal = options.signal, new Promise(r => { resolve = r })) : Promise.resolve(response(artifact)))
    const mounted = render(<DocumentPdfReview requestId={1} onClose={() => {}} />)
    await screen.findByText('FICTIONAL RESIDENT'); fireEvent.click(button('Review actual PDF'))
    mounted.unmount(); expect(signal.aborted).toBe(true)
    await act(async () => { resolve({ data: new Blob(['%PDF-LATE']) }) })
    expect(URL.createObjectURL).not.toHaveBeenCalled()
  })
  it('rejects non-PDF preview responses', async () => {
    api.get.mockImplementation(url => Promise.resolve(url.endsWith('pdf-file') ? { data: new Blob(['<html>failure</html>']) } : response(artifact)))
    render(<DocumentPdfReview requestId={1} onClose={() => {}} />)
    await screen.findByText('FICTIONAL RESIDENT'); fireEvent.click(button('Review actual PDF'))
    expect(await screen.findByText(/PDF operation unconfirmed/)).toBeTruthy()
    expect(button('Approve PDF content').disabled).toBe(true); expect(URL.createObjectURL).not.toHaveBeenCalled()
  })
  it('does not record a print when the requested PDF window is blocked', async () => {
    api.get.mockResolvedValue(response({ ...artifact, state: 'approved' }))
    render(<DocumentPdfReview requestId={1} onClose={() => {}} />)
    await screen.findByText('FICTIONAL RESIDENT'); fireEvent.click(button('Print approved PDF'))
    expect(await screen.findByText(/PDF window was blocked/)).toBeTruthy(); expect(api.post).not.toHaveBeenCalled()
  })
  it('keeps an uncertain commit visible and requires deliberate reload', async () => {
    api.post.mockRejectedValue(new Error('CONNECTION_LOST'))
    render(<DocumentPdfReview requestId={1} onClose={() => {}} />)
    await screen.findByText('FICTIONAL RESIDENT'); fireEvent.click(button('Generate replacement draft'))
    expect(await screen.findByText(/Reload the retained state/)).toBeTruthy(); expect(api.post).toHaveBeenCalledTimes(1)
  })
})
