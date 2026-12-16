import { useEffect, useState, type ReactNode } from 'react'
import { Image, StyleSheet, View } from 'react-native'

import { fetchAuthenticatedImageDataUri } from '@/src/lib/authenticatedImage'
import { getSessionEpoch, registerProtectedMemory } from '@/src/utils/sessionBoundary'

/** Session-memory cache of profile photo data URIs, keyed by user + stored path. */
const photoCache = new Map<string, string>()
registerProtectedMemory(() => photoCache.clear())

type Props = {
  userId: number
  /** Stored relative path (users.profile_photo). Null = no photo. */
  photoPath: string | null | undefined
  size: number
  /** Rendered while loading or when the photo cannot be retrieved. */
  fallback: ReactNode
}

/**
 * Circular resident avatar photo loaded from the protected GET /profile/photo.
 * Never crashes the parent: any failure renders `fallback` (initials).
 */
export function ProfilePhotoImage({ userId, photoPath, size, fallback }: Props) {
  const cacheKey = `${getSessionEpoch()}:${userId}:${photoPath ?? ''}`
  const [uri, setUri] = useState<string | null>(() => photoCache.get(cacheKey) ?? null)

  useEffect(() => {
    if (!photoPath) {
      setUri(null)
      return
    }
    const cached = photoCache.get(cacheKey)
    if (cached) {
      setUri(cached)
      return
    }
    let cancelled = false
    setUri(null)
    void (async () => {
      try {
        const dataUri = await fetchAuthenticatedImageDataUri('/profile/photo')
        if (!cancelled) { photoCache.set(cacheKey, dataUri); setUri(dataUri) }
      } catch {
        if (!cancelled) setUri(null)
      }
    })()
    return () => {
      cancelled = true
    }
  }, [cacheKey, photoPath])

  if (!photoPath || !uri) {
    return <>{fallback}</>
  }

  return (
    <View style={[styles.clip, { width: size, height: size, borderRadius: size / 2 }]}>
      <Image
        source={{ uri }}
        style={{ width: size, height: size }}
        resizeMode="cover"
        accessibilityLabel="Profile photo"
      />
    </View>
  )
}

const styles = StyleSheet.create({
  clip: { overflow: 'hidden', backgroundColor: '#EAF2FF' },
})
