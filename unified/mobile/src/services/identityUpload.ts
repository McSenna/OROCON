import api from './api';
import { identityMultipartBytes, type PreparedIdentityImage } from '@/src/utils/identityImage';

type IdentityEndpoint = '/register' | '/ocr/register-extract-id' | '/ocr/extract-id';
export function postIdentityMultipart<T>(endpoint: IdentityEndpoint, fields: Record<string, string>, images: Record<string, PreparedIdentityImage>, onProgress?: (percent: number) => void, signal?: AbortSignal) {
  identityMultipartBytes(Object.values(images), fields);
  const form = new FormData();
  for (const [key, value] of Object.entries(fields)) form.append(key, value);
  for (const [key, image] of Object.entries(images)) form.append(key, { uri: image.uri, name: image.name, type: image.type } as unknown as Blob);
  return api.post<T>(endpoint, form, {
    headers: { 'Content-Type': 'multipart/form-data' },
    timeout: endpoint === '/register' ? 90_000 : 60_000,
    signal,
    onUploadProgress: event => {
      if (event.total && event.total > 0) onProgress?.(Math.min(100, Math.max(0, Math.round(event.loaded / event.total * 100))));
    },
  });
}
