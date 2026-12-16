const EDITABLE_FIELDS = [
  'birthdate', 'place_of_birth', 'gender', 'civil_status', 'nationality', 'occupation',
  'house_no', 'address', 'contact_number', 'height', 'weight', 'weight_unit',
  'educational_attainment', 'resident_code',
]

/** Send dirty profile fields only; preserve the revision of the loaded record. */
export function buildResidentUpdate(resident, form) {
  const payload = { id: resident.id, update_token: resident.update_token }
  for (const field of EDITABLE_FIELDS) {
    if (!Object.hasOwn(form, field)) continue
    if (String(form[field] ?? '') !== String(resident[field] ?? '')) payload[field] = form[field]
  }
  return payload
}
