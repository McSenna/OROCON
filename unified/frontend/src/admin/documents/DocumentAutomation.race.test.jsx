import { describe, it, expect, vi } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/react'
import DocumentDetailModal from './DocumentDetailModal.jsx'

vi.mock('./DocumentStatusHistory.jsx', () => ({ default: () => <span>Status history retained</span> }))
const base = { id: 9, resident_id: 1, document_type: 'Barangay Certification', status: 'approved', automatic_approval_required: true,
  applicant_information: { full_name: 'FICTIONAL SAMPLE', address: 'FICTIONAL TEST ADDRESS', civil_status: null } }
function mount(request = base) {
  const actions = vi.fn(), preview = vi.fn(), pdf = vi.fn(), print = vi.fn()
  render(<DocumentDetailModal open request={request} onAction={actions} onPreview={preview} onPdfPreview={pdf} onPdfPrint={print} />)
  return { actions, preview, pdf, print }
}
describe('automated document preparation', () => {
  it('shows saved identity and preparation controls without routine approve/reject', () => {
    const h = mount()
    expect(screen.getByLabelText('Saved applicant information').textContent).toContain('FICTIONAL SAMPLE')
    expect(screen.queryByRole('button', { name: 'Approve', exact: true })).toBeNull()
    expect(screen.queryByRole('button', { name: 'Reject', exact: true })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Mark Ready for Pickup' }))
    expect(h.actions).toHaveBeenCalledWith('status', 'ready_for_pickup', '')
    fireEvent.click(screen.getByRole('button', { name: 'Preview PDF', exact: true }))
    expect(h.pdf).toHaveBeenCalledOnce()
    fireEvent.click(screen.getByRole('button', { name: 'Print', exact: true }))
    expect(h.print).toHaveBeenCalledOnce()
  })
  it('keeps exceptional rejection but does not offer a manual automatic-policy approval bypass', () => {
    const h = mount({ ...base, status: 'pending' })
    expect(screen.queryByRole('button', { name: 'Approve', exact: true })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Reject', exact: true }))
    expect(h.actions).toHaveBeenCalledWith('reject', '', '')
    expect(screen.getByText(/Pending requests need the recorded eligibility issue resolved/)).toBeTruthy()
  })
})
