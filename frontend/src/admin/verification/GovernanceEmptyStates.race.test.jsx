import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import AutoApprovalReview from './AutoApprovalReview.jsx'
import EnrichmentReview from './EnrichmentReview.jsx'
import api from '../../api/axios.js'

vi.mock('../../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('./VerificationDetailModal.jsx', () => ({ default: () => null }))
afterEach(cleanup)
beforeEach(() => vi.clearAllMocks())

describe.each([
  ['automatic approvals', AutoApprovalReview, 'approvals', 'No automatic approvals on file.'],
  ['enrichment proposals', EnrichmentReview, 'proposals', 'No proposals in this state.'],
])('%s response handling', (_label, Component, key, empty) => {
  it('shows a real empty state only for a successful empty array', async () => {
    api.get.mockResolvedValue({ data: { success: true, data: { [key]: [] } } })
    render(<Component />)
    expect(await screen.findByText(empty)).toBeTruthy()
    expect(api.post).not.toHaveBeenCalled()
  })
  it.each([{}, null, 'invalid'])('reports malformed data %j as an error rather than an empty queue', async rows => {
    api.get.mockResolvedValue({ data: { success: true, data: { [key]: rows } } })
    render(<Component />)
    expect(await screen.findByText(/Invalid response/)).toBeTruthy()
    expect(screen.queryByText(empty)).toBeNull()
    expect(api.post).not.toHaveBeenCalled()
  })
  it('can refresh after a failed request without fabricating queue entries', async () => {
    api.get.mockRejectedValueOnce(new Error('Synthetic network failure'))
      .mockResolvedValueOnce({ data: { success: true, data: { [key]: [] } } })
    render(<Component />)
    expect(await screen.findByText('Synthetic network failure')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Refresh' }))
    expect(await screen.findByText(empty)).toBeTruthy()
    expect(api.post).not.toHaveBeenCalled()
  })
})

it('nonblank enrichment conflicts preserve the official value and cannot submit an apply action', async () => {
  api.get.mockResolvedValue({ data: { success: true, data: { proposals: [
    { id: 1, first_name: 'Synthetic', last_name: 'Conflict', status: 'conflict', field_name: 'address', previous_value: 'Synthetic official value', proposed_value: 'Synthetic proposed value' },
    { id: 2, first_name: 'Synthetic', last_name: 'Blank', status: 'pending', field_name: 'address', previous_value: null, proposed_value: 'Synthetic proposed value' },
  ] } } })
  render(<EnrichmentReview />)
  await waitFor(() => expect(screen.getAllByRole('listitem')).toHaveLength(2))
  const [conflict, blank] = screen.getAllByRole('listitem')
  expect(within(conflict).getByRole('button', { name: /Approve/ }).disabled).toBe(true)
  expect(within(conflict).getByRole('button', { name: /Reject/ }).disabled).toBe(false)
  expect(within(blank).getByRole('button', { name: /Approve/ }).disabled).toBe(false)
  fireEvent.click(within(conflict).getByRole('button', { name: /Approve/ }))
  expect(api.post).not.toHaveBeenCalled()
})
