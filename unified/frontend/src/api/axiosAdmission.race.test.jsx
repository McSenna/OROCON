import { describe, expect, it, vi } from 'vitest'
import api from './axios.js'

// Test builds carry no official endpoint admission, so every request must be
// refused locally with the explicit message (never a TypeError) and never sent.
describe('admin API endpoint admission', () => {
  it('rejects un-admitted GET and POST requests without reaching any adapter', async () => {
    const adapter = vi.fn(async () => ({ data: {}, status: 200, statusText: 'OK', headers: {}, config: {} }))
    for (const send of [() => api.get('/me', { adapter }), () => api.post('/login', { email: 'x@example.invalid' }, { adapter })]) {
      const error = await send().then(() => null, e => e)
      expect(error).toBeTruthy()
      expect(error.message).toBe('Unified administrator endpoint is not admitted. No request sent.')
      expect(error.message).not.toMatch(/reading 'call'/)
    }
    expect(adapter).not.toHaveBeenCalled()
  })
})
