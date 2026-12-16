import { expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import api from '../api/axios.js'
import ServiceAnalytics from './ServiceAnalytics.jsx'
import { analyticsFixture } from '../test/analyticsFixture.js'
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn() } }))
vi.mock('recharts', () => {
  const Container = ({ children }) => <div>{children}</div>, Empty = () => null
  return { ResponsiveContainer: Container, LineChart: Container, BarChart: Container, Line: Empty, Bar: Empty, CartesianGrid: Empty, Tooltip: Empty, XAxis: Empty, YAxis: Empty }
})
const snapshot = { snapshot_consistent: true, groups: { resident_verification: {} }, financial: { net_centavos: 12500 }, resident_records: { records: 0 }, financial_events: { net_recorded_centavos: -12500 }, definition: 'SYNTHETIC COHORT', resident_definition: 'SYNTHETIC RESIDENT RECORDS', financial_events_definition: 'SYNTHETIC EVENT PERIOD' }
it('renders separate cohorts/event totals and explicit empty groups', async () => {
  api.get.mockResolvedValue({ data: { success: true, data: snapshot } })
  render(<ServiceAnalytics />); fireEvent.submit(screen.getByRole('button', { name: 'Apply Filters' }).closest('form'))
  expect(await screen.findByText('SYNTHETIC COHORT')).toBeTruthy(); expect(screen.getByText('No rows in this cohort.')).toBeTruthy()
  expect(screen.getByText('-12500')).toBeTruthy(); expect(screen.getByText('12500')).toBeTruthy()
})
it('retired response after date change cannot show a misleading old report', async () => {
  let finish; api.get.mockImplementationOnce(() => new Promise(r => { finish = r }))
  render(<ServiceAnalytics />); fireEvent.submit(screen.getByRole('button', { name: 'Apply Filters' }).closest('form'))
  fireEvent.change(screen.getByLabelText('From (Manila)'), { target: { value: '2026-11-01' } })
  finish({ data: { success: true, data: snapshot } }); await waitFor(() => expect(screen.queryByText('SYNTHETIC COHORT')).toBeNull())
  expect(api.get.mock.calls.at(-1)[1].signal.aborted).toBe(true)
})
it('malformed/failed snapshot never becomes a zero-valued report', async () => {
  api.get.mockResolvedValue({ data: { success: false, data: {} } })
  render(<ServiceAnalytics />); fireEvent.submit(screen.getByRole('button', { name: 'Apply Filters' }).closest('form'))
  expect(await screen.findByText('Report unavailable. Please try again; no totals are shown.')).toBeTruthy(); expect(screen.queryByText('Receipt cohort (centavos)')).toBeNull()
})
it('prints the actual loaded dates and applied filters without substituting report data', async () => {
  const data = analyticsFixture(); data.details.filters = { purok: 'Purok 1', document_type: 'Barangay Certification' }
  api.get.mockImplementation(route => Promise.resolve({ data: { success: true, data: route.includes('analytics') ? data : { transactions: [], pagination: { total: 0, pages: 1 } } } }))
  const print = vi.spyOn(window, 'print').mockImplementation(() => {})
  render(<ServiceAnalytics />); fireEvent.submit(screen.getByRole('button', { name: 'Apply Filters' }).closest('form'))
  await screen.findByText(/Applied filters: purok: Purok 1; document type: Barangay Certification/)
  expect(screen.getByText(/Reporting period: 2026-12-01 through 2026-12-04/)).toBeTruthy()
  fireEvent.click(screen.getByRole('button', { name: 'Print selected report' })); expect(print).toHaveBeenCalledOnce()
})
it('renders valid PHP empty-group arrays while preserving required scalar results', async () => {
  const data = analyticsFixture()
  data.details.accounts_created = []; data.details.intake_states = []; data.details.payment_states = []
  data.details.documents.status = []; data.details.services.appointments = []; data.details.services.complaints = []
  api.get.mockImplementation(route => Promise.resolve({ data: { success: true, data: route.includes('analytics') ? data : { transactions: [], pagination: { total: 0, pages: 1 } } } }))
  render(<ServiceAnalytics autoLoad />)
  await screen.findByText('Total resident records (current)')
  expect(screen.queryByText('Report unavailable. Please try again; no totals are shown.')).toBeNull()
  expect(screen.getByText('Total resident records (current)').parentElement.querySelector('strong').textContent).toBe('360')
  expect(screen.getByRole('button', { name: 'Apply Filters' }).className).toContain('oc-btn-primary')
  expect(screen.getByLabelText('From (Manila)').closest('form').className).toContain('oc-report-filters')
})
it.each([undefined, [2]])('rejects missing or non-map grouping %s instead of fabricating totals', async bad => {
  const data=analyticsFixture(); data.details.accounts_created=bad
  api.get.mockResolvedValue({ data: { success:true, data } })
  render(<ServiceAnalytics autoLoad />)
  await screen.findByText('Report unavailable. Please try again; no totals are shown.')
  expect(screen.queryByText('Total resident records (current)')).toBeNull()
})
it('scopes print to the loaded report and restores unrelated dashboard panels after printing', async () => {
  const data=analyticsFixture()
  api.get.mockImplementation(route=>Promise.resolve({data:{success:true,data:route.includes('analytics')?data:{transactions:[],pagination:{total:0,pages:1}}}}))
  const print=vi.spyOn(window,'print').mockImplementation(()=>{
    expect(document.body.getAttribute('data-oc-print-report')).toBe('administrative')
    expect(screen.getByText('UNRELATED FICTIONAL PANEL').hasAttribute('data-oc-print-suppressed')).toBe(true)
    expect(document.querySelector('[data-oc-selected-report] h1').textContent).toBe('Service analytics')
  })
  render(<><aside>UNRELATED FICTIONAL PANEL</aside><ServiceAnalytics autoLoad/></>)
  await screen.findByText('Total resident records (current)')
  fireEvent.click(screen.getByRole('button',{name:'Print selected report'}))
  expect(print).toHaveBeenCalledOnce();window.dispatchEvent(new Event('afterprint'))
  expect(document.body.hasAttribute('data-oc-print-report')).toBe(false)
  expect(screen.getByText('UNRELATED FICTIONAL PANEL').hasAttribute('data-oc-print-suppressed')).toBe(false)
})
it('restores the page after a print failure without replacing the loaded database report',async()=>{
  const data=analyticsFixture()
  api.get.mockImplementation(route=>Promise.resolve({data:{success:true,data:route.includes('analytics')?data:{transactions:[],pagination:{total:0,pages:1}}}}))
  vi.spyOn(window,'print').mockImplementation(()=>{throw Error('PRINT_UNAVAILABLE')})
  render(<ServiceAnalytics autoLoad/>);await screen.findByText('Total resident records (current)')
  fireEvent.click(screen.getByRole('button',{name:'Print selected report'}))
  expect(screen.getByText('Print preview could not be opened. Report data has not changed.')).toBeTruthy()
  expect(document.body.hasAttribute('data-oc-print-report')).toBe(false)
  expect(screen.getByText('Total resident records (current)')).toBeTruthy()
})
it('loads once initially and submits edited filters together without partial requests', async () => {
  const data = analyticsFixture()
  api.get.mockImplementation(route => Promise.resolve({ data: { success:true, data:route.includes('analytics') ? data : { transactions:[], pagination:{ total:0, pages:1 } } } }))
  render(<ServiceAnalytics autoLoad overview><aside>FICTIONAL OPERATIONAL PANEL</aside></ServiceAnalytics>)
  await screen.findByText('Total residents')
  const analyticsCalls = () => api.get.mock.calls.filter(([route]) => route === '/admin/services/analytics')
  expect(analyticsCalls()).toHaveLength(1)
  fireEvent.click(screen.getByText('More filters'))
  fireEvent.change(screen.getByLabelText('Purok'), {target:{value:'P'}})
  fireEvent.change(screen.getByLabelText('Purok'), {target:{value:'Purok 1'}})
  fireEvent.change(screen.getByLabelText('Request status'), {target:{value:'pending'}})
  expect(analyticsCalls()).toHaveLength(1)
  expect(screen.queryByText('Total residents')).toBeNull()
  fireEvent.click(screen.getByRole('button',{name:'Apply Filters'}))
  await screen.findByText('Total residents')
  expect(analyticsCalls()).toHaveLength(2)
  expect(analyticsCalls()[1][1].params).toMatchObject({purok:'Purok 1',request_status:'pending'})
  expect(screen.getByText('Detailed statistics and applied filters').parentElement.open).toBe(false)
  const print = vi.spyOn(window,'print').mockImplementation(() => {
    expect(screen.getByText('FICTIONAL OPERATIONAL PANEL').closest('[data-oc-report-exclude]').hasAttribute('data-oc-print-suppressed')).toBe(true)
    expect(screen.getByText('Detailed statistics and applied filters').parentElement.open).toBe(true)
  })
  fireEvent.click(screen.getByRole('button',{name:'Print selected report'}))
  expect(print).toHaveBeenCalledOnce()
  window.dispatchEvent(new Event('afterprint'))
  expect(screen.getByText('Detailed statistics and applied filters').parentElement.open).toBe(false)
  expect(screen.getByText('FICTIONAL OPERATIONAL PANEL').closest('[data-oc-report-exclude]').hasAttribute('data-oc-print-suppressed')).toBe(false)
})
