const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';
/** Credentialed API response only. Never accepts a remote URL or private file path. */
export function paymentPdfBase64(input: unknown): string {
  const bytes = input instanceof Uint8Array ? input : input instanceof ArrayBuffer ? new Uint8Array(input) : null;
  if (!bytes || bytes.length < 100 || bytes.length > 1048576
    || String.fromCharCode(...bytes.subarray(0, 5)) !== '%PDF-') throw Error('PAYMENT_PDF_INVALID');
  const chunks: string[] = [];
  for (let i = 0; i < bytes.length; i += 3) {
    const a = bytes[i], b = bytes[i + 1] ?? 0, c = bytes[i + 2] ?? 0;
    chunks.push(alphabet[a >> 2] + alphabet[((a & 3) << 4) | (b >> 4)]
      + (i + 1 < bytes.length ? alphabet[((b & 15) << 2) | (c >> 6)] : '=')
      + (i + 2 < bytes.length ? alphabet[c & 63] : '='));
  }
  return chunks.join('');
}
