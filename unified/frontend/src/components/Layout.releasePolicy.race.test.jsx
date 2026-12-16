import { afterEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import Layout from './Layout.jsx'
vi.mock('./Sidebar.jsx', () => ({ default: () => null }))
vi.mock('./Navbar.jsx', () => ({ default: () => null }))
afterEach(() => vi.unstubAllEnvs())
const mount = path => render(<MemoryRouter initialEntries={[path]}><Routes><Route element={<Layout />}><Route path="*" element={<p>AUTHENTICATED CHILD SCREEN</p>} /></Route></Routes></MemoryRouter>)
describe('official release policy visibility', () => {
  it('keeps restricted identity screens behind the genuine policy notice', () => {
    vi.stubEnv('VITE_RELEASE_SCOPE', 'core-services-kyc-disabled'); mount('/verification-queue')
    expect(screen.getByText(/Identity workflow.*authorization pending/)).toBeTruthy()
    expect(screen.getByText('AUTHENTICATED CHILD SCREEN')).toBeTruthy()
    expect(screen.getByRole('group', { name: 'Identity workflow locked pending authorization' }).disabled).toBe(true)
  })
  it('preserves independently authorized core screens', () => {
    vi.stubEnv('VITE_RELEASE_SCOPE', 'core-services-kyc-disabled'); mount('/documents')
    expect(screen.getByText('AUTHENTICATED CHILD SCREEN')).toBeTruthy()
  })
})
