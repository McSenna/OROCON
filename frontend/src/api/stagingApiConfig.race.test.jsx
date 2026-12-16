import { describe, expect, it } from 'vitest'
import { resolveApiBaseUrl, STAGING_API_BASE, STAGING_ADMIN_ORIGIN } from './stagingApiConfig.js'

describe('staging API URL guard', () => {
  it('requires the exact HTTPS staging API URL when staging mode is active', () => {
    expect(resolveApiBaseUrl({ mode: 'staging', configured: STAGING_API_BASE, pageOrigin: STAGING_ADMIN_ORIGIN })).toBe(STAGING_API_BASE)
    expect(() => resolveApiBaseUrl({ mode: 'staging', configured: '', pageOrigin: STAGING_ADMIN_ORIGIN })).toThrow()
    expect(() => resolveApiBaseUrl({ mode: 'staging', configured: 'http://oroconnect-staging.test:8443/index.php', pageOrigin: STAGING_ADMIN_ORIGIN })).toThrow()
    expect(() => resolveApiBaseUrl({ mode: 'staging', configured: 'https://user:pass@oroconnect-staging.test:8443/index.php', pageOrigin: STAGING_ADMIN_ORIGIN })).toThrow()
    expect(() => resolveApiBaseUrl({ mode: 'staging', configured: 'https://wrong.test:8443/index.php', pageOrigin: STAGING_ADMIN_ORIGIN })).toThrow()
    expect(() => resolveApiBaseUrl({ mode: 'staging', configured: STAGING_API_BASE, pageOrigin: 'https://wrong.test' })).toThrow()
  })

  it('derives the non-staging fallback from the current development origin and preserves an explicit override', () => {
    expect(resolveApiBaseUrl({ mode: 'development', configured: '', pageOrigin: 'http://devbox.test:5173' })).toBe('http://devbox.test:5173/oroconnect/backend/index.php')
    expect(resolveApiBaseUrl({ mode: 'development', configured: 'http://localhost/test/index.php' })).toBe('http://localhost/test/index.php')
  })

  it('fails closed when a production build has no HTTPS PHP API endpoint', () => {
    for (const configured of ['', '   ', '/index.php', 'not a URL', 'http://api.oroconnect.example/index.php', 'https://api.oroconnect.example/func_test.php', 'https://api.oroconnect.example/index.php?token=synthetic', 'https://api.oroconnect.example/index.php#fragment', 'https://user:pass@api.oroconnect.example/index.php']) {
      expect(() => resolveApiBaseUrl({ mode: 'production', configured })).toThrow()
    }
  })

  it('rejects loopback HTTPS endpoints in production', () => {
    for (const host of ['localhost', 'api.localhost', '127.0.0.1', '127.2.3.4', '[::1]', '0.0.0.0']) {
      expect(() => resolveApiBaseUrl({ mode: 'production', configured: `https://${host}/index.php` })).toThrow()
    }
  })

  it('accepts an explicit HTTPS API entry point and guards custom production modes', () => {
    expect(resolveApiBaseUrl({ mode: 'production', configured: ' https://api.oroconnect.example/oroconnect/backend/index.php ' })).toBe('https://api.oroconnect.example/oroconnect/backend/index.php')
    expect(() => resolveApiBaseUrl({ mode: 'release', production: true, configured: '' })).toThrow()
  })
})
