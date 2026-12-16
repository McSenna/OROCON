import { expect, it, vi } from 'vitest'
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import ResidentRecords, { TransactionRecords } from './ResidentRecords.jsx'
import api from '../../api/axios.js'
import { bucketTrend, periodDates, validAdministrativeReport } from '../../pages/reportingPeriod.js'
import { analyticsFixture } from '../../test/analyticsFixture.js'
import { DaySlotSummary } from '../../pages/DashboardNotices.jsx'
vi.mock('../../api/axios.js', () => ({ default: { get: vi.fn() } }))
const page = { total: 1, pages: 1, page: 1 }
it('does not infer resident activation; displays labelled recorded history only after owner action', async () => {
  api.get.mockImplementation(route => Promise.resolve({ data: { success: true, data: route.includes('resident-activity') ? { profile: { id: 7 }, definition: 'Recorded events, not inferred activation', pagination: page,
    activity: [{ source: 'account_record', reference: 1, recorded_at: '2026-12-04', state: 'verified', label: 'Current account record', basis: 'record_snapshot' }] } : { transactions: [], pagination: { ...page, total: 0 } } } }))
  render(<ResidentRecords residentId={7} />)
  expect(api.get).not.toHaveBeenCalled()
  fireEvent.click(screen.getByRole('button', { name: 'Load resident activity' }))
  await screen.findByText(/Current account record/)
  expect(screen.getByText('record_snapshot')).toBeTruthy()
  expect(api.get.mock.calls[0][1].params.resident_id).toBe(7)
  expect(screen.queryByText('Account activated')).toBeNull()
})
it('retires a late previous resident response without exposing its record', async () => {
  let finish
  api.get.mockImplementationOnce(() => new Promise(r => { finish = r }))
  const view = render(<ResidentRecords key="7" residentId={7} />)
  fireEvent.click(screen.getByRole('button', { name: 'Load resident activity' }))
  const signal = api.get.mock.calls.at(-1)[1].signal
  view.rerender(<ResidentRecords key="8" residentId={8} />)
  await act(async () => finish({ data: { data: { profile: { address: 'OLD PRIVATE VALUE' }, pagination: page, activity: [] } } }))
  expect(signal.aborted).toBe(true); expect(screen.queryByText('OLD PRIVATE VALUE')).toBeNull()
})
it('shows unavailable transactions rather than inventing an empty or paid record', async () => {
  api.get.mockRejectedValue(new Error('private SQL detail'))
  render(<TransactionRecords from="2026-12-01" through="2026-12-04" />)
  expect(await screen.findByRole('alert')).toHaveProperty('textContent', 'Records unavailable. No empty history inferred.')
  expect(screen.queryByText('No matching transactions in this period.')).toBeNull()
})
it('transaction payment states and saved fee are distinct from release and reversed amount', async () => {
  api.get.mockResolvedValue({ data: { data: { transactions: [{ request_id: 1, reference: 'DOC-1', resident_name: 'FICTIONAL SAMPLE', document_type: 'Barangay Certification', saved_fee_centavos: 15000, recorded_amount_centavos: 15000, payment_status: 'refunded', receipt_number: 'INTERNAL-1', release_status: 'ready_for_pickup', reversal_kind: 'refund', reversal_reason: 'cancelled_request', reversal_recorded_at: '2026-12-04' }], pagination: page } } })
  render(<TransactionRecords from="2026-12-01" through="2026-12-04" />)
  await screen.findByText('refunded'); expect(screen.getByText('ready_for_pickup')).toBeTruthy(); expect(screen.getAllByText('PHP 150.00')).toHaveLength(2)
  fireEvent.change(screen.getByLabelText('Search transaction records'), { target: { value: 'FICTIONAL' } })
  await waitFor(() => expect(api.get.mock.calls.at(-1)[1].params.q).toBe('FICTIONAL'))
})
it('Monday/week/year periods and zero-filled chart buckets preserve exact totals', () => {
  expect(periodDates('week', '2026-12-06')).toEqual({ from: '2026-11-30', through: '2026-12-06' })
  expect(periodDates('year', '2026-12-04').from).toBe('2026-01-01')
  const rows = bucketTrend([{ day: '2026-12-02', total: 2 }], 'day', '2026-12-01', '2026-12-03')
  expect(rows.map(r => r.total)).toEqual([0, 2, 0])
  expect(bucketTrend(rows, 'week')).toEqual([{ day: '2026-11-30', total: 2 }])
})
it('reads actual available/occupied slots from the existing date-specific booking API', async () => {
  api.get.mockResolvedValue({ data: { success: true, data: { date: '2026-12-04', available_count: 3, settings: { existing_bookings: 2 } } } })
  render(<DaySlotSummary date="2026-12-04" />)
  fireEvent.click(screen.getByRole('button', { name: 'Read available and occupied slots' }))
  await screen.findByText(/Available slots: 3; occupied bookings: 2/)
  expect(api.get.mock.calls.at(-1)[0]).toBe('/appointment/availability')
})
it('rejects a partially missing aggregate contract instead of rendering NaN or fabricated zeros', () => {
  const d = analyticsFixture().details
  expect(validAdministrativeReport(d)).toBe(true)
  delete d.residents
  expect(validAdministrativeReport(d)).toBe(false)
  expect(validAdministrativeReport({ contract: 'administrative-analytics.v1' })).toBe(false)
})
