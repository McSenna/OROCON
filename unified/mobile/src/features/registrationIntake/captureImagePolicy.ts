import { IDENTITY_IMAGE_MAX_BYTES } from '@/src/utils/identityImage';
import type { CaptureSource } from './captureProfiles';
export type CaptureImage = Readonly<{
  uri: string; side: 'front' | 'back'; source: CaptureSource; bytes: number; width: number; height: number;
}>;
export function validLocalUri(uri: unknown): uri is string {
  return typeof uri === 'string' && /^(file|content):\/\/[^?#\x00-\x20]+$/.test(uri)
    && !/(^|\/)\.\.?($|\/)/.test(uri) && !/%(?:2e|2f|5c)/i.test(uri) && !uri.includes('\\');
}
export function validDimensions(width: unknown, height: unknown): boolean {
  return typeof width === 'number' && typeof height === 'number'
    && Number.isSafeInteger(width) && Number.isSafeInteger(height) && width > 0 && height > 0;
}
export function validateImage(image: unknown): image is CaptureImage {
  if (!image || typeof image !== 'object') return false;
  const i = image as CaptureImage;
  if (Object.keys(image).length !== 6 || Object.keys(image).some(key =>
    !['uri', 'side', 'source', 'bytes', 'width', 'height'].includes(key))) return false;
  return validLocalUri(i.uri) && i.uri.startsWith('file://') && ['front', 'back'].includes(i.side)
    && (i.source === 'camera' || i.source === 'gallery') && validDimensions(i.width, i.height)
    && Number.isSafeInteger(i.bytes) && i.bytes > 0 && i.bytes <= IDENTITY_IMAGE_MAX_BYTES
    && Math.max(i.width, i.height) <= 2400;
}
export const QUALITY_HELP = 'File size, dimensions and image decoding are checked locally. The server measures focus and lighting before storing the upload. Glare and framing feedback are provisional hints; missing corners and text orientation are NOT automatically established. Review every edge and recapture if unclear. Quality is not identity verification.';
