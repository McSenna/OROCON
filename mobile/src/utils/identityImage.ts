/** The registration endpoint is stricter than OCR's 5,000,000-byte limit. */
export const IDENTITY_IMAGE_MAX_BYTES = 4_000_000;
export const IDENTITY_REQUEST_MAX_BYTES = 8 * 1024 * 1024;
export type PreparedIdentityImage = { uri: string; name: string; type: 'image/jpeg'; bytes: number };
type Dimensions = { width: number; height: number };
type EncodedImage = Dimensions & { uri: string; base64?: string };
export type IdentityImageEncoder = (uri: string, longestEdge: number, quality: number) => Promise<EncodedImage>;
// Fixed codes and numeric measurements only. Never attach URIs or native errors.
export type IdentityImageDiagnostic = {
  stage: 'input' | 'decode' | 'resize' | 'jpeg-save' | 'result' | 'bytes' | 'release';
  reason?: 'invalid-uri' | 'native-failure' | 'invalid-output-uri' | 'missing-base64' | 'invalid-dimensions' | 'resize-limit' | 'invalid-jpeg' | 'byte-limit';
  attempt?: number; width?: number; height?: number; edge?: number; bytes?: number;
};
export type IdentityImageReporter = (event: IdentityImageDiagnostic) => void;

export function jpegByteLength(base64: string): number {
  if (!base64 || base64.length % 4 !== 0 || !/^[A-Za-z0-9+/]*={0,2}$/.test(base64) || !base64.startsWith('/9j/')) {
    throw new Error('Choose a valid photo or retake it using the camera.');
  }
  return base64.length / 4 * 3 - (base64.endsWith('==') ? 2 : base64.endsWith('=') ? 1 : 0);
}

export function resizeIdentityImage({ width, height }: Dimensions, longestEdge: number) {
  if (!Number.isFinite(width) || !Number.isFinite(height) || width < 1 || height < 1) throw new Error('Could not read this image. Please retake it.');
  if (Math.max(width, height) <= longestEdge) return [];
  return [{ resize: width >= height ? { width: longestEdge } : { height: longestEdge } }];
}

export async function prepareIdentityImage(uri: string, encode: IdentityImageEncoder, report: IdentityImageReporter = () => {}): Promise<PreparedIdentityImage> {
  if (typeof uri !== 'string' || !/^(file|content):\/\//.test(uri)) {
    report({ stage: 'input', reason: 'invalid-uri' });
    throw new Error('Select a camera or gallery photo first.');
  }
  // Two fixed attempts, both from the original: never progressively recompress.
  const attempts = [[2400, 0.88], [2000, 0.8]];
  for (const [index, [edge, quality]] of attempts.entries()) {
    const attempt = index + 1;
    report({ stage: 'decode', attempt, edge });
    let image: EncodedImage;
    try { image = await encode(uri, edge, quality); }
    catch { throw new Error('Could not prepare this image. Choose a JPEG or PNG photo, or retake it.'); }
    const reason = !image.uri || !/^file:\/\//.test(image.uri) ? 'invalid-output-uri'
      : !image.base64 ? 'missing-base64'
      : image.width < 1 || image.height < 1 || !Number.isFinite(image.width) || !Number.isFinite(image.height) ? 'invalid-dimensions'
      : Math.max(image.width, image.height) > edge + 1 ? 'resize-limit' : undefined;
    if (reason) {
      report({ stage: 'result', reason, attempt });
      throw new Error('Could not prepare this image. Please retake a clear photo.');
    }
    let bytes: number;
    try { bytes = jpegByteLength(image.base64!); }
    catch (error) { report({ stage: 'bytes', reason: 'invalid-jpeg', attempt }); throw error; }
    report({ stage: 'bytes', attempt, bytes, ...(bytes > IDENTITY_IMAGE_MAX_BYTES ? { reason: 'byte-limit' as const } : {}) });
    if (bytes > 0 && bytes <= IDENTITY_IMAGE_MAX_BYTES) return { uri: image.uri, name: 'identity-photo.jpg', type: 'image/jpeg', bytes };
  }
  throw new Error('This photo is still too large after preparation. Retake it closer to the ID with all four corners visible and readable text.');
}

export function identityMultipartBytes(images: PreparedIdentityImage[], fields: Record<string, string>): number {
  // File byte counts are measured from the JPEG encoding. Framing is a
  // conservative bound; the native networking layer supplies the boundary.
  const textBytes = Object.entries(fields).reduce((sum, [key, value]) => sum + utf8Bytes(key) + utf8Bytes(value), 0);
  if (textBytes > 128 * 1024 || images.some(image => !Number.isSafeInteger(image.bytes) || image.bytes < 1 || image.bytes > IDENTITY_IMAGE_MAX_BYTES)) {
    throw new Error('The registration upload is too large. Retake the photos or shorten the entered details.');
  }
  const total = images.reduce((sum, image) => sum + image.bytes, 0) + textBytes + (images.length + Object.keys(fields).length + 1) * 1024;
  if (total > IDENTITY_REQUEST_MAX_BYTES) throw new Error('The combined upload is too large. Please retake the photos.');
  return total;
}

function utf8Bytes(value: string): number {
  let bytes = 0;
  for (const char of value) {
    const point = char.codePointAt(0)!;
    bytes += point <= 0x7f ? 1 : point <= 0x7ff ? 2 : point <= 0xffff ? 3 : 4;
  }
  return bytes;
}

export function identityUploadError(error: unknown, registration = false): string {
  const failure = error as { isAxiosError?: boolean; code?: string; response?: { status?: number; data?: { message?: unknown; data?: { code?: string } } }; message?: string } | null;
  const status = failure?.response?.status;
  if (status === 413) return 'The upload is too large for the server. Retake a clear photo or choose a smaller image.';
  if (status && status >= 500) return registration
    ? 'The server could not confirm registration. Your details are kept. Check whether you can sign in before submitting again.'
    : 'ID scanning is temporarily unavailable. Your details are kept. Please retry later.';
  if (failure?.code === 'ECONNABORTED' || failure?.code === 'ETIMEDOUT') return registration
    ? 'Registration confirmation timed out. Your details are kept. Try signing in before submitting again.'
    : 'The scan timed out. Your photo is kept. Check your connection and retry.';
  if (status === 401 || failure?.response?.data?.data?.code === 'CSRF_INVALID') return 'The secure session expired. Please retry; if it continues, reopen registration and verify your email again.';
  if (failure?.isAxiosError && !status) return registration
    ? 'Could not confirm registration. Your details are kept. Check your connection and try signing in before submitting again.'
    : 'Could not connect to OroConnect. Your details are kept. Check your internet connection and retry.';
  if (status === 422 || status === 400 || status === 409 || status === 429) {
    const message = failure?.response?.data?.message;
    if (typeof message === 'string' && message.length <= 400 && !/[<>\x00-\x08]/.test(message)) return message;
    return 'Please check the photo and registration details, then retry.';
  }
  if (error instanceof Error && !failure?.isAxiosError) return error.message;
  return 'The upload could not be completed. Your details are kept. Please retry.';
}
