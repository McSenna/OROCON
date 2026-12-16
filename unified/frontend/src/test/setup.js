import { afterEach, beforeEach, vi } from 'vitest'
import { cleanup } from '@testing-library/react'

beforeEach(() => {
  // Mounted tests may only use mocked API responses. An omitted mock must fail
  // locally rather than contact an application backend or notification service.
  vi.stubGlobal('fetch', vi.fn(() => Promise.reject(new Error('Live network is disabled in component tests.'))))
  vi.stubGlobal('XMLHttpRequest', class {
    constructor() { throw new Error('Live network is disabled in component tests.') }
  })
  let nextUrl = 0
  vi.stubGlobal('open', vi.fn())
  Object.defineProperty(URL, 'createObjectURL', { configurable: true, writable: true, value: vi.fn(() => `blob:synthetic-${++nextUrl}`) })
  Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, writable: true, value: vi.fn() })
})

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})
