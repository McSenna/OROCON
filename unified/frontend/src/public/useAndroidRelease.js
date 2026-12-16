import { useEffect, useState } from 'react'
import { ANDROID_RELEASE_METADATA, androidReleaseStatus } from './androidRelease.js'

export function useAndroidReleaseStatus() {
  const [state, setState] = useState({release:null,startupFailure:false})
  useEffect(() => {
    const controller = new AbortController()
    const deadline = setTimeout(() => controller.abort(), 8000)
    let mounted = true
    async function load() {
      try {
        const response = await fetch(ANDROID_RELEASE_METADATA, { signal: controller.signal,
          cache: 'no-cache', credentials: 'omit', redirect: 'error' })
        if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) return
        const raw = await response.text()
        if (raw.length > 8192) return
        const admitted = androidReleaseStatus(JSON.parse(raw))
        if (mounted) setState(admitted)
      } catch { /* Preserve the availability page; never advertise an unverified destination. */ }
      finally { clearTimeout(deadline) }
    }
    load()
    return () => { mounted = false; clearTimeout(deadline); controller.abort() }
  }, [])
  return state
}
export default function useAndroidRelease() { return useAndroidReleaseStatus().release }
