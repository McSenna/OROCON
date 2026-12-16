import { defineConfig } from 'vitest/config'
import react from '@vitejs/plugin-react'

export default defineConfig({
  plugins: [react()],
  test: {
    environment: 'jsdom',
    // Complex mounted dialogs can exceed five seconds on a contended dev host.
    testTimeout: 15_000,
    include: ['src/**/*.race.test.jsx'],
    setupFiles: ['src/test/setup.js'],
    clearMocks: true,
    restoreMocks: true,
  },
})
