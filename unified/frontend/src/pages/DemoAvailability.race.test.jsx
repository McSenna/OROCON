import { expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import DemoAccounts from './DemoAccounts.jsx'
vi.mock('../api/axios.js', () => ({ default: { get: vi.fn() } }))
import api from '../api/axios.js'
it('reports optional synthetic data unavailable without implying zero operational records or creating a batch', async () => {
  api.get.mockResolvedValue({ data: { success:true, data:{ configuration_available:false, code:'DEMO_DATA_NOT_INSTALLED', batches:[], items:[], total:null, summary:null, page:1, pages:0 } } })
  render(<MemoryRouter><DemoAccounts /></MemoryRouter>)
  await screen.findByText(/Synthetic demonstration data is not installed/)
  expect(screen.queryByText(/Demo accounts: 0/)).toBeNull()
  expect(screen.getByLabelText('Search demo accounts').disabled).toBe(true)
  expect(api.get).toHaveBeenCalledTimes(1)
})
