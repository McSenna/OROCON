import { expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import DocumentDetailModal from './DocumentDetailModal.jsx'

vi.mock('../../api/axios.js', () => ({ default: { get: vi.fn(async (_, options) => ({ data: { success: true, data: {
  request_id: options.params.request_id, current_status: options.params.request_id === 78 ? 'ready_for_pickup' : 'pending',
  history: [], history_matches_current_status: false,
} } })) } }))

it('shows canonical purpose while preserving pending status actions for new service requests', () => {
  const onAction = vi.fn()
  render(<DocumentDetailModal
    open
    request={{ id: 77, resident_id: 12, document_type: 'Barangay Certification', purpose: 'Employment Requirement', status: 'pending', request_source: 'online' }}
    processing={false}
    actionError=""
    previewLoading={false}
    previewError=""
    pdfLoading={false}
    pdfError=""
    onClose={vi.fn()}
    onAction={onAction}
    onPreview={undefined}
    onPdfPreview={vi.fn()}
    onPdfPrint={vi.fn()}
  />)
  expect(screen.getByText('Employment Requirement')).toBeTruthy()
  expect(screen.getByText('pending')).toBeTruthy()
  expect(screen.getByRole('button', { name: 'Mark In Progress' })).toBeTruthy()
  expect(screen.queryByRole('button', { name: 'Generate / Preview Clearance' })).toBeNull()
  fireEvent.click(screen.getByRole('button', { name: 'Mark In Progress' }))
  expect(onAction).toHaveBeenCalledWith('status', 'in_progress', '')
})

it('continues displaying historical free-text purposes without rewriting them', () => {
  render(<DocumentDetailModal
    open
    request={{ id: 78, resident_id: 13, document_type: 'Barangay Clearance', purpose: 'Legacy free text purpose', status: 'ready_for_pickup' }}
    processing={false}
    actionError=""
    previewLoading={false}
    previewError=""
    pdfLoading={false}
    pdfError=""
    onClose={vi.fn()}
    onAction={vi.fn()}
    onPreview={vi.fn()}
    onPdfPreview={vi.fn()}
    onPdfPrint={vi.fn()}
  />)
  expect(screen.getByText('Legacy free text purpose')).toBeTruthy()
  expect(screen.getByText('Ready for Pickup')).toBeTruthy()
})
