/**
 * POST /face/verify — multipart selfie upload with session headers.
 */
import { buildApiUrl, getApiBaseUrl, isValidApiBaseUrl } from '@/src/config/api'
import api from './api'
import { readCsrfToken } from './csrf'
import { getSessionEpoch, reportUnauthorized } from '@/src/utils/sessionBoundary'
import { prepareIdentityUpload } from '@/src/services/identityImages'
import { identityMultipartBytes, identityUploadError } from '@/src/utils/identityImage'

export type FaceVerifyPayload = {
  face_detected: boolean
  liveness_passed: boolean
  match_confidence: number
  verification_status: string
  verification_log_id?: number | null
  failure_reason?: string | null
}

export type FaceVerifyResult = {
  ok: boolean
  message: string
  data?: FaceVerifyPayload
  networkError?: boolean
}

export async function uploadFaceVerification(
  selfieUri: string,
  options: { userId?: number; livenessPassed: boolean }
): Promise<FaceVerifyResult> {
  const epoch=getSessionEpoch()
  const base = getApiBaseUrl()
  if (!isValidApiBaseUrl(base)) {
    return {
      ok: false,
      message: 'Cannot connect to OroConnect server. Check API base URL in app settings.',
      networkError: true,
    }
  }

  let timeout: ReturnType<typeof setTimeout> | undefined
  try {
    const image = await prepareIdentityUpload(selfieUri)
    identityMultipartBytes([image], { liveness_passed: options.livenessPassed ? '1' : '0' })
    const form = new FormData()
    form.append('liveness_passed', options.livenessPassed ? '1' : '0')
    form.append('selfie', { uri: image.uri, name: image.name, type: image.type } as unknown as Blob)
    const proof=await api.get('/csrf-token')
    const token=readCsrfToken(proof.data)
    if (epoch!==getSessionEpoch()) return {ok:false,message:'Session changed. Please sign in again.',networkError:false}
    const controller = new AbortController()
    timeout = setTimeout(() => controller.abort(), 60_000)
    const res = await fetch(buildApiUrl('/face/verify'), {
      method: 'POST',
      credentials: 'include',
      headers: { Accept: 'application/json', 'X-CSRF-Token': token },
      body: form,
      signal: controller.signal,
    })

    let json: { success?: boolean; message?: string; data?: FaceVerifyPayload } = {}
    try {
      json = (await res.json()) as typeof json
    } catch {
      json = {}
    }

    if (epoch!==getSessionEpoch()) return {ok:false,message:'Session changed. Please sign in again.',networkError:false}
    if (res.status === 401) reportUnauthorized(epoch)
    const ok = res.status >= 200 && res.status < 300 && json.success === true
    const fallback =
      res.status === 409
        ? 'You already have a verification under review.'
        : res.status === 401
          ? 'Please sign in to submit identity verification.'
          : ok
            ? 'Verification finished.'
            : 'Verification failed. Please retry.'
    return {
      ok,
      message: res.status >= 500 || res.status === 413
        ? identityUploadError({ response: { status: res.status } })
        : String(json.message ?? fallback),
      data: ok ? json.data : undefined,
      networkError: false,
    }
  } catch (error) {
    return {
      ok: false,
      message: identityUploadError(error instanceof Error && error.name === 'AbortError'
        ? { code: 'ETIMEDOUT' } : error),
      networkError: !(error instanceof Error) || error.name === 'AbortError',
    }
  } finally {
    if (timeout !== undefined) clearTimeout(timeout)
  }
}
