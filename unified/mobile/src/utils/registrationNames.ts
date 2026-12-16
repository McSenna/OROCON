/** Preserve the resident's four name fields exactly in the multipart payload. */
export function registrationNames(form: { firstName: string; middleName: string; lastName: string; suffix: string }) {
  return { first_name: form.firstName, middle_name: form.middleName, last_name: form.lastName, suffix: form.suffix };
}
