export const ID_TYPES = ['national_id', 'postal_id', 'drivers_license'] as const;
export type IdType = typeof ID_TYPES[number];
export type CaptureSource = 'camera' | 'gallery';
export type Side = 'front' | 'back';
export const PROFILES = Object.freeze({
  national_id: { label: 'Philippine National ID', key: 'synthetic-national-front-v1', sides: ['front'], available: true,
    instruction: 'Synthetic physical National ID front only. Keep every corner and all printed text visible.' },
  postal_id: { label: 'Philippine Postal ID', key: null, sides: [], available: false,
    instruction: 'Postal ID layout and required sides are not approved. Capture completion is unavailable.' },
  drivers_license: { label: "Philippine Driver's License", key: 'synthetic-driver-front-v1', sides: ['front'], available: true,
    instruction: "Synthetic physical Driver's License front only. Keep every corner and all printed text visible." },
} as const);
export function isIdType(value: unknown): value is IdType {
  return typeof value === 'string' && (ID_TYPES as readonly string[]).includes(value);
}
export function profileReady(type: unknown): type is IdType {
  return isIdType(type) && PROFILES[type].available;
}
export const DEVELOPMENT_NOTICE = 'Development only: use visibly synthetic images, never a real ID. Candidate layouts are not OCR-supported or verified. Nothing is uploaded.';
export type CaptureSide = 'front' | 'back';
export type CaptureProfileMap = Record<IdType, { label: string; key: string | null; sides: readonly CaptureSide[]; available: boolean; instruction: string }>;
