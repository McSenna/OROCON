import api from '@/src/services/api'

const BASE64_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/'

/** Pure-JS base64 encoder (no btoa/Buffer dependency) for arraybuffer bytes. */
export function bytesToBase64(bytes: Uint8Array): string {
  let out = ''
  for (let i = 0; i < bytes.length; i += 3) {
    const a = bytes[i]
    const b = i + 1 < bytes.length ? bytes[i + 1] : 0
    const c = i + 2 < bytes.length ? bytes[i + 2] : 0
    const triple = (a << 16) | (b << 8) | c
    out += BASE64_CHARS[(triple >> 18) & 63]
    out += BASE64_CHARS[(triple >> 12) & 63]
    out += i + 1 < bytes.length ? BASE64_CHARS[(triple >> 6) & 63] : '='
    out += i + 2 < bytes.length ? BASE64_CHARS[triple & 63] : '='
  }
  return out
}

/**
 * Fetch a session-protected image endpoint through the existing authenticated
 * axios client and return a data URI suitable for React Native <Image>.
 * Throws on any failure (caller renders its own fallback).
 */
export async function fetchAuthenticatedImageDataUri(url: string): Promise<string> {
  const res = await api.get(url, { responseType: 'arraybuffer' })
  const contentType = String(res.headers?.['content-type'] ?? 'image/jpeg')
  const mime = contentType.startsWith('image/') ? contentType.split(';')[0].trim() : 'image/jpeg'
  const bytes = res.data instanceof ArrayBuffer ? new Uint8Array(res.data) : null
  if (!bytes || bytes.length === 0) {
    throw new Error('Empty image response')
  }
  return `data:${mime};base64,${bytesToBase64(bytes)}`
}
