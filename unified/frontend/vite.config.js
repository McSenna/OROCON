import { defineConfig } from 'vite'
import { fileURLToPath } from 'node:url'
import react from '@vitejs/plugin-react'
import { resolveApiBaseUrl, STAGING_ADMIN_ORIGIN } from './src/api/stagingApiConfig.js'
import { UNIFIED_ADMIN_API, PUBLIC_DEMO_API, unifiedAdminEndpoint } from './src/api/unifiedEndpoint.js'

// https://vite.dev/config/
export default defineConfig({
  cacheDir: fileURLToPath(new URL('./.build-private/vite', import.meta.url)),
  plugins: [react(), {
    name: 'oroconnect-api-release-guard',
    apply: 'build',
    configResolved(config) {
      // Vite define values take precedence over env replacement. Accept a
      // literal string only, so the checked endpoint is the bundled endpoint.
      const defined = config.define?.['import.meta.env.VITE_API_BASE_URL']
      const configured = defined === undefined ? config.env.VITE_API_BASE_URL : JSON.parse(defined)
      if (config.mode === 'unified') {
        if (configured !== UNIFIED_ADMIN_API) throw Error('Explicit isolated unified endpoint required.')
        return
      }
      if (config.mode === 'public-demo') {
        if (configured !== PUBLIC_DEMO_API || config.env.VITE_PUBLIC_DEMO !== '1' || config.env.VITE_OFFICIAL_RELEASE || config.env.VITE_GENUINE_DEVELOPMENT) throw Error('Explicit public demonstration endpoint required.')
        return
      }
      if (config.mode === 'official-release') {
        if (!unifiedAdminEndpoint(configured, 'https://oroconnect.tech', { official: config.env.VITE_OFFICIAL_RELEASE, releaseSha256: config.env.VITE_RELEASE_APPROVAL_SHA256 })) throw Error('Reviewed official release endpoint/configuration required.')
        return
      }
      if (config.mode === 'genuine-development') {
        const origin = typeof configured === 'string' ? new URL(configured).origin : ''
        if (!unifiedAdminEndpoint(configured, origin, { enabled: config.env.VITE_GENUINE_DEVELOPMENT, reviewSha256: config.env.VITE_GENUINE_BUILD_APPROVAL_SHA256 })) throw Error('Reviewed same-origin development trial required.')
        return
      }
      resolveApiBaseUrl({
        mode: config.mode,
        production: true,
        configured,
        // Build time has no page origin. Staging checks the actual browser
        // origin independently in axios.js when the bundle starts.
        pageOrigin: config.mode === 'staging' ? STAGING_ADMIN_ORIGIN : undefined,
      })
    },
  }],
})
