import type { DocumentRequest } from '@/src/types/document';

export const DOCUMENT_STATUSES = ['pending', 'approved', 'rejected', 'in_progress', 'ready_for_pickup', 'released'] as const;

/** Nonsecret retry identifier; it never grants access to a request. */
export function documentRetry(previous: { signature: string; key: string } | null, payload: unknown) {
  const signature = JSON.stringify(payload);
  return previous?.signature === signature ? previous : {
    signature, key: `doc-${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}-${Math.random().toString(36).slice(2)}`,
  };
}

export function documentCachePolicy(status: number | undefined, networkFailure: boolean): 'clear' | 'fallback' | 'deny' {
  if (status === 401 || status === 403) return 'clear';
  return status === undefined && networkFailure ? 'fallback' : 'deny';
}

export function ownedDocumentRows(value: unknown, userId: number): DocumentRequest[] | null {
  if (!Array.isArray(value) || !value.every((row) => row && Number(row.user_id) === userId
    && Number.isSafeInteger(Number(row.id)) && Number(row.id) > 0
    && typeof row.document_type === 'string' && typeof row.purpose === 'string'
    && DOCUMENT_STATUSES.includes(row.status))) return null;
  return value as DocumentRequest[];
}
