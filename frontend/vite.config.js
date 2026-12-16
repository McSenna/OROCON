import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import { resolveApiBaseUrl, STAGING_ADMIN_ORIGIN } from './src/api/stagingApiConfig.js'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react(), {
    name: 'oroconnect-api-release-guard',
    apply: 'build',
    configResolved(config) {
      // Vite define values take precedence over env replacement. Accept a
      // literal string only, so the checked endpoint is the bundled endpoint.
      const defined = config.define?.['import.meta.env.VITE_API_BASE_URL']
      const configured = defined === undefined ? config.env.VITE_API_BASE_URL : JSON.parse(defined)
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
