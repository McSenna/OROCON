import { describe, expect, it } from 'vitest'
import { resolveOcrImageUrl } from './ocrImageUrl.js'

describe('OCR detail image URL resolution', () => {
  it('uses the configured API entry-point origin for a relative backend image path', () => {
    expect(resolveOcrImageUrl('uploads/ids/synthetic.png', 'https://oroconnect.tech/api/index.php')).toBe('https://oroconnect.tech/api/uploads/ids/synthetic.png')
  })

  it('does not alter an absolute image URL and rejects a missing base for a relative path', () => {
    expect(resolveOcrImageUrl('https://cdn.example.test/synthetic.png', 'https://oroconnect.tech/api/index.php')).toBe('https://cdn.example.test/synthetic.png')
    expect(resolveOcrImageUrl('uploads/ids/synthetic.png', '')).toBe('')
  })
})
