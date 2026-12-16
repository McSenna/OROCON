import { afterEach, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import Layout from './Layout.jsx'
vi.mock('./Sidebar.jsx', () => ({ default: () => null }))
vi.mock('./Navbar.jsx', () => ({ default: ({ title }) => <header>{title}</header> }))
afterEach(() => vi.unstubAllEnvs())
function show(path) { return render(<MemoryRouter initialEntries={[path]}><Routes><Route element={<Layout />}><Route path="*" element={<p>PROTECTED_OUTLET_FIXTURE</p>} /></Route></Routes></MemoryRouter>) }
it.each(['/ocr', '/identity-verification', '/verification-queue', '/registration-intake'])('retains the actual identity interface with all controls disabled at %s', path => {
  vi.stubEnv('VITE_RELEASE_SCOPE', 'core-services-kyc-disabled'); show(path)
  expect(screen.getByText('PROTECTED_OUTLET_FIXTURE')).toBeTruthy()
  expect(screen.getByRole('group', { name: 'Identity workflow locked pending authorization' }).disabled).toBe(true)
  expect(screen.getByText(/Real identity records, evidence, processing and approval actions are locked/)).toBeTruthy()
  expect(screen.getByText(/not automatic approval or validated anti-spoofing/)).toBeTruthy()
})
it('keeps independent core screens available while identity processing is restricted', () => {
  vi.stubEnv('VITE_RELEASE_SCOPE', 'core-services-kyc-disabled'); show('/service-analytics')
  expect(screen.getByText('PROTECTED_OUTLET_FIXTURE')).toBeTruthy()
  expect(screen.getByRole('banner').textContent).toBe('Service analytics')
})
it('opens only manual intake presentation in the independent basic scope', () => {
  vi.stubEnv('VITE_RELEASE_SCOPE', 'basic-ocr-manual-registration'); show('/registration-intake')
  expect(screen.getByText('PROTECTED_OUTLET_FIXTURE')).toBeTruthy()
  expect(screen.queryByRole('group', { name: 'Identity workflow locked pending authorization' })).toBeNull()
})
it.each(['/ocr', '/identity-verification', '/verification-queue'])('keeps enhanced interfaces locked in basic scope at %s', path => {
  vi.stubEnv('VITE_RELEASE_SCOPE', 'basic-ocr-manual-registration'); show(path)
  expect(screen.getByRole('group', { name: 'Identity workflow locked pending authorization' }).disabled).toBe(true)
})
