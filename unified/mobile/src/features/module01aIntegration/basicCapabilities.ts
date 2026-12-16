export type BasicRegistrationCapability = { mode: 'ocr-assisted-manual'; version: string; acceptedIdTypes: string[] };
/** Client presentation admission only. Server independently protects every write and evidence read. */
export function parseBasicRegistrationCapabilities(value: unknown, synthetic: boolean): BasicRegistrationCapability | null {
  if (!value || typeof value !== 'object' || Array.isArray(value)) return null;
  const v = value as Record<string, unknown>, c = v.capabilities as Record<string, unknown> | undefined;
  if (v.schema !== 'oroconnect.basic-registration.v1' || v.mode !== 'ocr-assisted-manual' || v.synthetic_only !== synthetic
    || typeof v.version !== 'string' || !/^[A-Za-z0-9._-]{1,80}$/.test(v.version)
    || !(v.selfie_required === false || (v.selfie_required === true && v.manual_photo_only === true && v.minimum_registration_client === 17))
    || v.facial_comparison_required !== false || v.automatic_identity_approval !== false
    || !c || typeof c !== 'object' || Array.isArray(c)
    || !['registration', 'email_otp', 'masterlist_matching', 'identity_document_capture', 'tesseract_ocr', 'manual_review'].every(k => c[k] === true)
    || typeof c.enhanced_facial_comparison !== 'boolean' || !Array.isArray(v.accepted_id_types) || v.accepted_id_types.length < 1
    || !v.accepted_id_types.every(k => typeof k === 'string' && ['national_id', 'postal_id', 'drivers_license'].includes(k))
    || new Set(v.accepted_id_types).size !== v.accepted_id_types.length) return null;
  return { mode: 'ocr-assisted-manual', version: v.version, acceptedIdTypes: [...v.accepted_id_types] as string[] };
}
