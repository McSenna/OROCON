import { act, fireEvent, render, screen, within } from '@testing-library/react'
import { MemoryRouter, useLocation } from 'react-router-dom'
import { beforeEach, expect, it, vi } from 'vitest'
import LandingPage from '../pages/LandingPage.jsx'
import DownloadPage from '../pages/DownloadPage.jsx'
import api from '../api/axios.js'

vi.mock('../api/axios.js', () => ({ default: { get: vi.fn() } }))
const success = rows => ({ data: { success: true, data: { announcements: rows } } })
const deferred = () => { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no }); return { promise, resolve, reject } }
function Path() { const location = useLocation(); return <output data-testid="path">{location.pathname}</output> }
const mount = (page = <LandingPage />, path = '/') => render(<MemoryRouter initialEntries={[path]}>{page}<Path /></MemoryRouter>)
beforeEach(() => { api.get.mockReset(); api.get.mockResolvedValue(success([])) })

it('renders a semantic public homepage and only fetches the existing public feed', async () => {
  mount()
  expect(screen.getByRole('heading', { level: 1, name: 'OroConnect' })).toBeTruthy()
  expect(screen.getByRole('main').id).toBe('public-main')
  expect(screen.getByRole('link', { name: 'Skip to content' }).getAttribute('href')).toBe('#public-main')
  expect(await screen.findByText('No public announcements right now.')).toBeTruthy()
  expect(api.get).toHaveBeenCalledExactlyOnceWith('/announcements', { signal: expect.any(AbortSignal), skipAuthRedirect: true })
  expect(screen.queryByText('Resident Management')).toBeNull()
})

it('uses real branding assets and identifies the phone as an illustration without invented resident history', () => {
  mount()
  const official = screen.getAllByAltText('Barangay 34 Oro Site official logo')
  expect(official.every(img => img.getAttribute('src') === '/oro-site-logo-transparent.png')).toBe(true)
  expect(document.querySelector('.public-hero__background').getAttribute('src')).toBe('/login-bg-mayon.png')
  expect(screen.getByRole('img', { name: /Illustrative OroConnect Android interface/ })).toBeTruthy()
  expect(screen.getByText(/Illustrative interface · not a live account/)).toBeTruthy()
  expect(document.querySelector('.public-phone').textContent).not.toMatch(/Approved|Pending|Nov 24|Aaron/)
})

it('has working section anchors, service calls to the download page and a separate admin login', () => {
  mount()
  const navigation = screen.getByRole('navigation', { name: 'Main navigation' })
  for (const anchor of within(navigation).getAllByRole('link')) {
    expect(document.getElementById(anchor.getAttribute('href').slice(1))).toBeTruthy()
  }
  for (const name of ['Online Appointments', 'Barangay Documents', 'Complaints & Concerns']) {
    expect(screen.getByRole('link', { name: new RegExp(name) }).getAttribute('href')).toBe('/download')
  }
  expect(screen.getByRole('link', { name: 'Admin Login', exact: true }).getAttribute('href')).toBe('/login')
  const appLinks = screen.getAllByRole('link', { name: 'Get the Android App' })
  expect(appLinks).toHaveLength(2)
  expect(appLinks.every(link => link.getAttribute('href') === '/download')).toBe(true)
  expect(screen.queryByRole('link', { name: /^Download (Android )?App$/ })).toBeNull()
  expect(screen.getByRole('link', { name: 'Privacy information' }).getAttribute('href')).toBe('#privacy')
})

it('opens/closes mobile navigation with click, outside pointer and Escape; restores toggle focus', () => {
  mount()
  const toggle = screen.getByRole('button', { name: 'Open navigation' })
  fireEvent.click(toggle)
  expect(toggle.getAttribute('aria-expanded')).toBe('true')
  const mobile = screen.getByRole('navigation', { name: 'Mobile navigation' })
  const adminLogin = within(mobile).getByRole('link', { name: 'Admin Login' })
  expect(adminLogin.textContent).toBe('Admin Login')
  expect(adminLogin.getAttribute('href')).toBe('/login')
  fireEvent.click(within(mobile).getByRole('link', { name: 'Services' }))
  expect(screen.queryByRole('navigation', { name: 'Mobile navigation' })).toBeNull()
  fireEvent.click(toggle); fireEvent.pointerDown(document.body)
  expect(screen.queryByRole('navigation', { name: 'Mobile navigation' })).toBeNull()
  fireEvent.click(toggle); fireEvent.keyDown(document, { key: 'Escape' })
  expect(screen.queryByRole('navigation', { name: 'Mobile navigation' })).toBeNull()
  expect(document.activeElement).toBe(toggle)
})

it('reports manual review accurately and never suggests name-only automatic approval', () => {
  mount()
  const steps = document.querySelector('.public-steps')
  expect(within(steps).getAllByRole('listitem')).toHaveLength(5)
  expect(steps.textContent).toContain('Verify your email')
  expect(steps.textContent).toContain('Administrator review')
  expect(screen.getByText(/A matching Master List name does not automatically approve/)).toBeTruthy()
})

it('handles loading and then only the three latest public announcement rows, as text', async () => {
  const request = deferred(); api.get.mockReturnValue(request.promise)
  mount()
  expect(screen.getByText('Loading public announcements…')).toBeTruthy()
  const rows = Array.from({ length: 4 }, (_, i) => ({ id: i + 1, title: `Public notice ${i + 1}`, message: i === 0 ? '<img src=x onerror=alert(1)>' : 'A synthetic public update for local testing.', created_at: '2026-11-25 10:00:00' }))
  await act(async () => request.resolve(success(rows)))
  expect(screen.getByText('Public notice 1')).toBeTruthy()
  expect(screen.getByText('<img src=x onerror=alert(1)>')).toBeTruthy()
  expect(document.querySelector('img[src="x"]')).toBeNull()
  expect(screen.queryByText('Public notice 4')).toBeNull()
  expect(document.querySelectorAll('.public-announcement')).toHaveLength(3)
})

it('shows fixed public errors rather than raw API responses or private values', async () => {
  api.get.mockRejectedValue({ response: { status: 503, data: { secret: 'DO_NOT_DISPLAY_PRIVATE_DATA' } } })
  mount()
  expect(await screen.findByText('Public updates are temporarily unavailable.')).toBeTruthy()
  expect(screen.queryByText(/DO_NOT_DISPLAY_PRIVATE_DATA/)).toBeNull()
  expect(screen.getByRole('heading', { level: 1, name: 'OroConnect' })).toBeTruthy()
})

it('rejects a private/unexpected response shape without publishing any of it', async () => {
  api.get.mockResolvedValue({ data: { success: true, data: { residents: [{ name: 'NEVER_RENDER' }] } } })
  mount()
  expect(await screen.findByText('Public updates are temporarily unavailable.')).toBeTruthy()
  expect(screen.queryByText('NEVER_RENDER')).toBeNull()
})

it('aborts pending announcement reads on unmount', async () => {
  const request = deferred(); api.get.mockReturnValue(request.promise)
  const view = mount()
  const signal = api.get.mock.calls[0][1].signal
  view.unmount()
  await act(async () => request.resolve(success([{ id: 1, title: 'Late notice', message: 'Synthetic' }])))
  expect(signal.aborted).toBe(true)
  expect(screen.queryByText('Late notice')).toBeNull()
})

it('provides honest download instructions without an APK URL, version, QR or store claims', () => {
  mount(<DownloadPage />, '/download')
  expect(screen.getByRole('heading', { name: 'Download availability pending' })).toBeTruthy()
  expect(screen.getByText(/Version, release date and minimum Android requirements will be published after verification/)).toBeTruthy()
  expect(document.querySelector('a[download],a[href$=".apk"]')).toBeNull()
  expect(api.get).not.toHaveBeenCalled()
  expect(screen.getByRole('link', { name: 'See how registration works' }).getAttribute('href')).toBe('/#how-it-works')
  expect(screen.getByRole('link', { name: 'Privacy information' }).getAttribute('href')).toBe('/#privacy')
})
