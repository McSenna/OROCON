import { describe, expect, it } from 'vitest'
import {
  resolveApiBaseUrl,
  DEFAULT_DEV_API_BASE,
  STAGING_API_BASE,
  STAGING_ADMIN_ORIGIN,
} from './stagingApiConfig.js'

describe('staging API URL guard', () => {
  it('requires the exact HTTPS staging API URL when staging mode is active', () => {
    expect(resolveApiBaseUrl({ mode: 'staging', configured: STAGING_API_BASE, pageOrigin: STAGING_ADMIN_ORIGIN })).toBe(STAGING_API_BASE)
    expect(() => resolveApiBaseUrl({ mode: 'staging', configured: '', pageOrigin: STAGING_ADMIN_ORIGIN })).toThrow()
    expect(() => resolveApiBaseUrl({ mode: 'staging', configured: 'http://oroconnect-staging.test:8443', pageOrigin: STAGING_ADMIN_ORIGIN })).toThrow()
    expect(() => resolveApiBaseUrl({ mode: 'staging', configured: 'https://user:pass@oroconnect-staging.test:8443', pageOrigin: STAGING_ADMIN_ORIGIN })).toThrow()
    expect(() => resolveApiBaseUrl({ mode: 'staging', configured: 'https://wrong.test:8443', pageOrigin: STAGING_ADMIN_ORIGIN })).toThrow()
    expect(() => resolveApiBaseUrl({ mode: 'staging', configured: STAGING_API_BASE, pageOrigin: 'https://wrong.test' })).toThrow()
  })

  it('falls back to the local API process in development and preserves an explicit override', () => {
    expect(resolveApiBaseUrl({ mode: 'development', configured: '', pageOrigin: 'http://devbox.test:5173' })).toBe(DEFAULT_DEV_API_BASE)
    expect(resolveApiBaseUrl({ mode: 'development', configured: 'http://192.168.1.21:5000' })).toBe('http://192.168.1.21:5000')
    expect(resolveApiBaseUrl({ mode: 'development', configured: 'http://localhost:5000/' })).toBe('http://localhost:5000')
  })

  it('fails closed when a production build has no HTTPS API endpoint', () => {
    for (const configured of ['', '   ', '/api', 'not a URL', 'http://api.oroconnect.example', 'https://api.oroconnect.example?token=synthetic', 'https://api.oroconnect.example#fragment', 'https://user:pass@api.oroconnect.example']) {
      expect(() => resolveApiBaseUrl({ mode: 'production', configured })).toThrow()
    }
  })

  it('rejects loopback HTTPS endpoints in production', () => {
    for (const host of ['localhost', 'api.localhost', '127.0.0.1', '127.2.3.4', '[::1]', '0.0.0.0']) {
      expect(() => resolveApiBaseUrl({ mode: 'production', configured: `https://${host}` })).toThrow()
    }
  })

  it('refuses a base URL that still points at the retired PHP entry point', () => {
    expect(() => resolveApiBaseUrl({ mode: 'production', configured: 'https://api.oroconnect.example/oroconnect/backend/index.php' })).toThrow(/PHP entry point/)
    expect(() => resolveApiBaseUrl({ mode: 'development', configured: 'http://localhost/oroconnect/backend/index.php' })).toThrow(/PHP entry point/)
  })

  it('accepts an explicit HTTPS API origin and guards custom production modes', () => {
    expect(resolveApiBaseUrl({ mode: 'production', configured: ' https://api.oroconnect.example/api ' })).toBe('https://api.oroconnect.example/api')
    expect(resolveApiBaseUrl({ mode: 'production', configured: 'https://api.oroconnect.example/' })).toBe('https://api.oroconnect.example')
    expect(() => resolveApiBaseUrl({ mode: 'release', production: true, configured: '' })).toThrow()
  })
})
