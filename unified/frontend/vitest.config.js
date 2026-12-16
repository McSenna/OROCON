import { defineConfig } from 'vitest/config'
import react from '@vitejs/plugin-react'
import { fileURLToPath } from 'node:url'

export default defineConfig({
  plugins: [react()],
  cacheDir: fileURLToPath(new URL('./.build-private/vitest', import.meta.url)),
  test: {
    environment: 'jsdom',
    // Complex mounted dialogs can exceed five seconds on a contended dev host.
    testTimeout: 15_000,
    include: ['src/**/*.race.test.jsx', 'src/api/unifiedEndpoint.test.js', 'src/pages/RegistrationIntakeReview.test.jsx', 'src/pages/RegistrationIntakeQueue.test.jsx'],
    setupFiles: ['src/test/setup.js'],
    clearMocks: true,
    restoreMocks: true,
  },
})
