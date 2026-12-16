import type { Complaint } from '@/src/types/complaint';
export const COMPLAINT_PHOTO_MAX = 5 * 1024 * 1024;
type ImageResult = { uri: string; width: number; height: number; base64?: string };
export async function prepareComplaintPhoto(uri: string, normalize: (uri: string) => Promise<ImageResult>) {
  if (!/^(file|content):\/\//.test(uri)) throw new Error('Choose a local camera or gallery photo.');
  const image = await normalize(uri);
  if (!image.base64 || !image.uri || image.width < 1 || image.height < 1) throw new Error('Could not prepare this photo.');
  const bytes = Math.floor(image.base64.length * 3 / 4) - (image.base64.endsWith('==') ? 2 : image.base64.endsWith('=') ? 1 : 0);
  if (bytes < 1 || bytes > COMPLAINT_PHOTO_MAX) throw new Error('Photo must be 5 MiB or smaller. Choose another photo.');
  return { uri: image.uri, name: 'complaint-evidence.jpg', type: 'image/jpeg', bytes };
}
export function ownedComplaints(value: unknown, userId: number): Complaint[] | null {
  if (!Array.isArray(value) || !value.every((row) => row && Number(row.user_id) === userId && Number.isSafeInteger(Number(row.id)) && Number(row.id)>0
    && typeof row.category === 'string' && typeof row.complaint_text === 'string' && ['received','under_review','closed','pending','in_progress','resolved','rejected'].includes(row.status)
    && (row.reference===undefined||row.reference===`C-${String(row.id).padStart(8,'0')}`)
    && ['subject','resolution','closure_reason'].every(k=>row[k]===undefined||row[k]===null||typeof row[k]==='string')
    && (row.history===undefined||(Array.isArray(row.history)&&row.history.length<=50&&row.history.every((e:unknown)=>{if(!e||typeof e!=='object')return false;const h=e as Record<string,unknown>;return Number.isSafeInteger(h.event_id)&&Number(h.event_id)>0&&typeof h.event==='string'&&typeof h.recorded_at==='string'&&['staff_name','status','reason','response','resolution','closure_reason'].every(k=>h[k]===null||typeof h[k]==='string');})))
    && (row.response === null || typeof row.response === 'string') && (row.image === null || row.image === `complaint/image/${row.id}`)
    && /^[a-f0-9]{64}$/.test(row.revision))) return null;
  return value as Complaint[];
}
