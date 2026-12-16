import { describe, it, expect } from 'vitest'
import { unifiedAdminEndpoint, UNIFIED_ADMIN_API, UNIFIED_ADMIN_ORIGIN, PUBLIC_DEMO_API, PUBLIC_DEMO_ORIGIN } from './unifiedEndpoint.js'
describe('unified admin isolation', () => {
  it('admits the public demonstration only for its exact origin and endpoint', () => {
    const demo = { demo: '1' }
    expect(unifiedAdminEndpoint(PUBLIC_DEMO_API, PUBLIC_DEMO_ORIGIN, demo)).toBe(PUBLIC_DEMO_API)
    expect(unifiedAdminEndpoint(PUBLIC_DEMO_API, PUBLIC_DEMO_ORIGIN)).toBeNull()
    expect(unifiedAdminEndpoint(PUBLIC_DEMO_API, 'https://oroconnect.tech', demo)).toBeNull()
    expect(unifiedAdminEndpoint('https://oroconnect.tech/api/index.php', 'https://oroconnect.tech', demo)).toBeNull()
    expect(unifiedAdminEndpoint('https://oroconnect.tech/api/index.php', PUBLIC_DEMO_ORIGIN, demo)).toBeNull()
    expect(unifiedAdminEndpoint(PUBLIC_DEMO_API, PUBLIC_DEMO_ORIGIN, { demo: '1', official: '1', releaseSha256: 'a'.repeat(64) })).toBeNull()
    expect(unifiedAdminEndpoint(PUBLIC_DEMO_API, PUBLIC_DEMO_ORIGIN, { demo: '1', enabled: '1', reviewSha256: 'a'.repeat(64) })).toBeNull()
  })
  it('requires a reviewed same-origin HTTPS trial and still refuses production', () => {
    const trial = { enabled: '1', reviewSha256: 'a'.repeat(64) }, base = 'https://registration-lab.school.edu.ph/api/index.php'
    expect(unifiedAdminEndpoint(base, 'https://registration-lab.school.edu.ph', trial)).toBe(base)
    expect(unifiedAdminEndpoint(base, 'https://other.school.edu.ph', trial)).toBeNull()
    expect(unifiedAdminEndpoint(base, 'https://registration-lab.school.edu.ph', { enabled: '1' })).toBeNull()
    expect(unifiedAdminEndpoint('https://oroconnect.tech/api/index.php', 'https://oroconnect.tech', trial)).toBeNull()
    expect(unifiedAdminEndpoint(UNIFIED_ADMIN_API, UNIFIED_ADMIN_ORIGIN, trial)).toBeNull()
  })
  it('admits only explicit loopback client and backend', () => {
    expect(unifiedAdminEndpoint(UNIFIED_ADMIN_API, UNIFIED_ADMIN_ORIGIN)).toBe(UNIFIED_ADMIN_API)
    for (const base of ['', undefined, 'https://oroconnect.tech/api/index.php', '/oroconnect/backend/index.php']) expect(unifiedAdminEndpoint(base, UNIFIED_ADMIN_ORIGIN)).toBeNull()
    for (const origin of ['', undefined, 'http://localhost:33940', 'https://oroconnect.tech']) expect(unifiedAdminEndpoint(UNIFIED_ADMIN_API, origin)).toBeNull()
  })
})
