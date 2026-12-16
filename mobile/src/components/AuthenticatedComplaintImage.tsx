import { Ionicons } from '@expo/vector-icons'
import { useEffect, useState } from 'react'
import { ActivityIndicator, Image, Pressable, StyleSheet, Text, View, type ImageResizeMode, type ImageStyle } from 'react-native'

import api from '@/src/services/api'
import { useAuth } from '@/src/context/AuthContext'
import { border, primary, textSecondary } from '@/src/theme/colors'

const BASE64_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/'

/** Pure-JS base64 encoder (no btoa/Buffer dependency) for arraybuffer bytes. */
function bytesToBase64(bytes: Uint8Array): string {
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

type Props = {
  complaintId: number
  style?: ImageStyle
  resizeMode?: ImageResizeMode
}

/**
 * Loads the protected GET /complaint/image/{id} through the existing
 * authenticated axios client (PHP session cookie) and renders it with <Image>.
 * Inline loading/error states only — never alerts, never logs out.
 */
export function AuthenticatedComplaintImage({ complaintId, style, resizeMode = 'cover' }: Props) {
  const { user } = useAuth()
  const [result, setResult] = useState<{ owner?: number; id: number; uri: string } | null>(null)
  const uri = result?.owner === user?.id && result?.id === complaintId ? result.uri : null
  const [failed, setFailed] = useState(false)
  const [retry, setRetry] = useState(0)
  useEffect(() => {
    let current = true
    setFailed(false); setResult(null)
    if (!user?.id) return () => { current = false }
    const owner = user.id
    void (async () => {
      try {
        const response = await api.get(`/complaint/image/${complaintId}`, { responseType: 'arraybuffer' })
        const mime = String(response.headers?.['content-type'] ?? '').split(';')[0].trim()
        if (!['image/jpeg','image/png'].includes(mime)) throw new Error('Unsupported evidence response')
        const bytes = response.data instanceof ArrayBuffer ? new Uint8Array(response.data) : null
        if (!bytes || !bytes.length) throw new Error('Empty evidence response')
        if (current) setResult({ owner, id: complaintId, uri: `data:${mime};base64,${bytesToBase64(bytes)}` })
      } catch { if (current) setFailed(true) }
    })()
    return () => { current = false }
  }, [complaintId, user?.id, retry])

  if (failed) {
    return (
      <Pressable onPress={() => setRetry((value) => value + 1)} accessibilityRole="button" style={[styles.fallback, style]} accessibilityLabel="Photo could not be loaded. Retry">
        <Ionicons name="image-outline" size={28} color={textSecondary} />
        <Text style={styles.fallbackText}>Photo could not be loaded. Tap to retry.</Text>
      </Pressable>
    )
  }

  if (!uri) {
    return (
      <View style={[styles.fallback, style]} accessibilityLabel="Loading photo">
        <ActivityIndicator color={primary} />
      </View>
    )
  }

  return <Image source={{ uri }} style={style} resizeMode={resizeMode} accessibilityLabel="Complaint photo" />
}

const styles = StyleSheet.create({
  fallback: {
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    backgroundColor: '#EEF2F6',
    borderWidth: 1,
    borderColor: border,
    borderRadius: 12,
    paddingVertical: 28,
    paddingHorizontal: 16,
  },
  fallbackText: { color: textSecondary, fontSize: 13, textAlign: 'center' },
})
