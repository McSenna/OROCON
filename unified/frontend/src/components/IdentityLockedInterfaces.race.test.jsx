import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { IdentityPolicyBoundary } from './IdentityPolicyContext.jsx'
import OcrAnalytics from '../admin/ocr/OcrAnalytics.jsx'
import VerificationAnalytics from '../admin/verification/VerificationAnalytics.jsx'
import VerificationQueuePage from '../pages/VerificationQueuePage.jsx'
import RegistrationIntakeReview from '../pages/RegistrationIntakeReview.jsx'
import Sidebar from './Sidebar.jsx'
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
import api from '../api/axios.js'

beforeEach(() => vi.clearAllMocks())
afterEach(() => vi.unstubAllEnvs())
function mount(child) {
  return render(<MemoryRouter><IdentityPolicyBoundary restricted>{child}</IdentityPolicyBoundary></MemoryRouter>)
}
it('retains OCR cards, chart panels and extraction-history columns without queries or fabricated counts', async () => {
  mount(<OcrAnalytics />)
  await screen.findByText('Recent OCR Scans')
  expect(screen.getByText('Confidence Distribution')).toBeTruthy()
  expect(screen.getByRole('columnheader', { name: 'Processing Time' })).toBeTruthy()
  expect(screen.getByText(/Extraction history is restricted/)).toBeTruthy()
  expect(screen.getAllByText('—').length).toBeGreaterThan(0)
  expect(api.get).not.toHaveBeenCalled()
  expect(api.post).not.toHaveBeenCalled()
})
it('retains genuine facial-review analytics panels but renders no synthetic scores or requests', async () => {
  mount(<VerificationAnalytics />)
  await screen.findByText('Queue Aging')
  expect(screen.getByText('Verification Trend')).toBeTruthy()
  expect(screen.getByText('Recent Verification Activity')).toBeTruthy()
  expect(screen.getAllByText('—').length).toBeGreaterThan(0)
  expect(screen.queryByText(/Queue is clear/)).toBeNull()
  expect(api.get).not.toHaveBeenCalled()
})
it('retains queue search, filters and review layout without evidence or account requests', async () => {
  mount(<VerificationQueuePage />)
  await screen.findByText('Submission totals unavailable pending authorization')
  const badge=screen.getByText('Pending Review').parentElement
  expect(within(badge).getByText('—')).toBeTruthy()
  expect(within(badge).queryByText('0')).toBeNull()
  expect(screen.getByRole('group', { name: 'Identity workflow locked pending authorization' }).disabled).toBe(true)
  await waitFor(() => expect(api.get).not.toHaveBeenCalled())
  expect(api.post).not.toHaveBeenCalled()
})
it('retains intake status, correction and manual-review controls without an invented intake', async () => {
  mount(<RegistrationIntakeReview />)
  expect(screen.getByText('Registration submissions')).toBeTruthy()
  expect(screen.getByText('Gmail OTP status')).toBeTruthy()
  expect(screen.getByRole('button', { name: 'Record manual-review task' }).matches(':disabled')).toBe(true)
  expect(screen.getByRole('button', { name: 'Request same-account corrections' }).matches(':disabled')).toBe(true)
  expect(api.get).not.toHaveBeenCalled()
  expect(api.post).not.toHaveBeenCalled()
})
it('keeps normal resident and operational navigation while excluding private synthetic tools', () => {
  render(<MemoryRouter><Sidebar /></MemoryRouter>)
  expect(screen.queryByText('DEMO Linked Accounts')).toBeNull()
  expect(screen.getByRole('link', { name: 'Residents' })).toBeTruthy()
  const longLabel=screen.getByRole('link', { name: 'Appointment Announcements' }).querySelector('span')
  expect(longLabel.classList.contains('truncate')).toBe(false)
})
