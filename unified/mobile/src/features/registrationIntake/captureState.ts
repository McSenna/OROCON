import { isIdType, PROFILES, type CaptureProfileMap, type CaptureSide, type IdType } from './captureProfiles';
import { validateImage, type CaptureImage } from './captureImagePolicy';
export type CaptureState = {
  idType: IdType | null; generation: number; image: CaptureImage | null;
  busy: boolean; confirmed: boolean; error: string | null;
};
export const initialCaptureState = (): CaptureState => ({
  idType: null, generation: 0, image: null, busy: false, confirmed: false, error: null,
});
export type CaptureAction =
  | { type: 'select'; idType: unknown }
  | { type: 'invalidate' }
  | { type: 'start' }
  | { type: 'image'; generation: number; image: unknown }
  | { type: 'error'; generation: number; message: string }
  | { type: 'confirm'; clear: boolean }
  | { type: 'reset' };
export function captureReducer(s: CaptureState, a: CaptureAction, profiles: CaptureProfileMap = PROFILES, side: CaptureSide = 'front'): CaptureState {
  const profileReady = (v: unknown): v is IdType => isIdType(v) && profiles[v].available && profiles[v].sides.includes(side);
  if (a.type === 'reset') return { ...initialCaptureState(), generation: s.generation + 1 };
  if (a.type === 'select') return profileReady(a.idType)
    ? { ...initialCaptureState(), idType: a.idType, generation: s.generation + 1 }
    : { ...initialCaptureState(), generation: s.generation + 1, error: 'This document profile is unavailable.' };
  if (a.type === 'invalidate') return { ...s, generation: s.generation + 1, image: null, busy: false, confirmed: false };
  if (a.type === 'start') return !profileReady(s.idType) || s.busy ? s
    : { ...s, generation: s.generation + 1, image: null, busy: true, confirmed: false, error: null };
  if (a.type === 'image') return a.generation !== s.generation || !s.busy || !profileReady(s.idType) ? s
    : validateImage(a.image) && a.image.side === side ? { ...s, image: Object.freeze({ ...a.image }), busy: false, confirmed: false }
      : { ...s, image: null, busy: false, error: 'Could not read this image. Recapture it.' };
  if (a.type === 'error') return a.generation !== s.generation ? s
    : { ...s, busy: false, image: null, confirmed: false, error: a.message };
  if (a.type === 'confirm') return { ...s, confirmed: a.clear && canReview(s, profiles, side) };
  return s;
}
export function canReview(s: CaptureState, profiles: CaptureProfileMap = PROFILES, side: CaptureSide = 'front'): boolean {
  return isIdType(s.idType) && profiles[s.idType].available && profiles[s.idType].sides.includes(side)
    && !!s.image && s.image.side === side && validateImage(s.image) && !s.busy && !s.error;
}
