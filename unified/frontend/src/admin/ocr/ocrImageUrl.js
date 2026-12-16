export function resolveOcrImageUrl(path, apiBaseUrl) {
  const value = String(path || '').trim()
  if (!value) return ''
  if (/^https?:\/\//i.test(value)) return value
  const base = String(apiBaseUrl || '').replace(/\/index\.php\/?$/i, '').replace(/\/+$/, '')
  return base ? `${base}/${value.replace(/^\/+/, '')}` : ''
}
