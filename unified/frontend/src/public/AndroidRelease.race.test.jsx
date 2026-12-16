import { act, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { expect, it, vi } from 'vitest'
import DownloadPage from '../pages/DownloadPage.jsx'
import LandingPage from '../pages/LandingPage.jsx'
import { androidRelease, ANDROID_STARTUP_FAILURE_NOTICE } from './androidRelease.js'

vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(async () => ({ data: { success: true, data: { announcements: [] } } })) } }))
const fixture = { schema: 'oroconnect.android-release.v1', status: 'VERIFIED', package: 'com.oroconnect.mobile',
  version_code: 11, version_name: '1.0.0', bytes: 104857600, sha256: 'a'.repeat(64),
  signer_sha256: 'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
  download_url: '/downloads/OroConnect.apk', api_base_url: 'https://oroconnect.tech/api/index.php',
  verified_at: '2026-12-08T16:00:00Z' }
function respond(value = fixture) {
  fetch.mockResolvedValue({ ok: true, headers: { get: () => 'application/json' }, text: async () => JSON.stringify(value) })
}
const mount = page => render(<MemoryRouter>{page}</MemoryRouter>)

it('offers an anonymous same-origin direct download with real publication metadata', async () => {
  respond(); mount(<DownloadPage />)
  const link = await screen.findByRole('link', { name: 'Download APK' })
  expect(link.getAttribute('href')).toBe('/downloads/OroConnect.apk')
  expect(link.getAttribute('download')).toBe('OroConnect.apk')
  expect(screen.getByText(/Version 1.0.0/).textContent).toContain('100.0 MB')
  expect(screen.getByText('a'.repeat(64))).toBeTruthy()
  expect(fetch).toHaveBeenCalledWith('/downloads/android-release.json', expect.objectContaining({ credentials: 'omit', redirect: 'error', cache: 'no-cache' }))
})

it('connects both existing homepage buttons without replacing the layout', async () => {
  respond(); mount(<LandingPage />)
  expect(await screen.findAllByRole('link', { name: 'Download APK' })).toHaveLength(2)
  expect(document.querySelector('.public-hero')).toBeTruthy()
  expect(document.querySelector('#get-the-app .public-download-strip__inner')).toBeTruthy()
  expect(screen.queryByText(/Android release availability pending verification/)).toBeNull()
})

it.each([
  ['unfinished build', { status: 'IN_PROGRESS' }],
  ['wrong signer', { signer_sha256: 'b'.repeat(64) }],
  ['wrong package', { package: 'com.oroconnect.mobile.kycdev' }],
  ['external redirect', { download_url: 'https://expo.dev/unverified.apk' }],
  ['wrong backend', { api_base_url: 'http://127.0.0.1:33939/api/index.php' }],
  ['missing checksum', { sha256: null }],
])('keeps the download unavailable for %s', async (_, change) => {
  const value = { ...fixture, ...change }
  expect(androidRelease(value)).toBeNull()
  respond(value); mount(<DownloadPage />)
  await act(async () => {})
  expect(screen.getByRole('heading', { name: 'Download availability pending' })).toBeTruthy()
  expect(screen.queryByRole('link', { name: 'Download APK' })).toBeNull()
})

it('does not publish a link for a missing metadata file or SPA HTML response', async () => {
  fetch.mockResolvedValue({ ok: true, headers: { get: () => 'text/html' }, text: async () => '<html>SPA fallback</html>' })
  mount(<DownloadPage />); await act(async () => {})
  expect(screen.queryByRole('link', { name: 'Download APK' })).toBeNull()
})

it('aborts the metadata request and ignores a response arriving after unmount', async () => {
  let finish
  fetch.mockReturnValue(new Promise(resolve => { finish = resolve }))
  const view = mount(<DownloadPage />)
  const signal = fetch.mock.calls[0][1].signal
  view.unmount()
  await act(async () => finish({ ok: true, headers: { get: () => 'application/json' }, text: async () => JSON.stringify(fixture) }))
  expect(signal.aborted).toBe(true)
  expect(screen.queryByRole('link', { name: 'Download APK' })).toBeNull()
})

it('withdraws the exact failed signed v11 from ordinary installation without offering a replacement', async () => {
  respond({...fixture,sha256:'a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925'})
  mount(<DownloadPage />)
  expect(await screen.findByRole('heading',{name:'Android update in preparation'})).toBeTruthy()
  expect(screen.getByText(ANDROID_STARTUP_FAILURE_NOTICE)).toBeTruthy()
  expect(screen.queryByRole('link',{name:'Download APK'})).toBeNull()
  expect(screen.getByText(/Keep your app data/)).toBeTruthy()
})

it('removes both homepage installation links for the known failed artifact while retaining the design', async () => {
  respond({...fixture,sha256:'a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925'})
  mount(<LandingPage />)
  expect(await screen.findByText('ANDROID UPDATE IN PREPARATION')).toBeTruthy()
  expect(screen.queryAllByRole('link',{name:'Download APK'})).toHaveLength(0)
  expect(document.querySelector('.public-hero')).toBeTruthy()
  expect(document.querySelector('.public-download-strip')).toBeTruthy()
})

it('requires separate runtime acceptance for a later release and still enforces the original signer', () => {
  const next={...fixture,version_code:12}
  expect(androidRelease(next)).toBeNull()
  expect(androidRelease({...next,runtime_status:'PENDING'})).toBeNull()
  expect(androidRelease({...next,runtime_status:'PASSED'})?.versionCode).toBe(12)
  expect(androidRelease({...next,runtime_status:'PASSED',signer_sha256:'b'.repeat(64)})).toBeNull()
})
