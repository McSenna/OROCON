import { editField, initialReview, validateReview, type Field, type ReviewState } from '../review/reviewModel';

export type RegistrationAccount = {
  firstName: string; middleName: string; lastName: string; suffix: string;
  email: string; phone_number: string; password: string; confirmPassword: string;
  birthdate: string; place_of_birth: string; gender: string; house_no: string; address: string; purok: string;
};
export const emptyAccount = (): RegistrationAccount => ({ firstName: '', middleName: '', lastName: '', suffix: '', email: '', phone_number: '', password: '', confirmPassword: '', birthdate: '', place_of_birth: '', gender: '', house_no: '', address: '', purok: '' });
const fields = { firstName: 'first_name', middleName: 'middle_name', lastName: 'last_name', suffix: 'suffix', email: 'email', phone_number: 'phone_number', birthdate: 'birthdate', place_of_birth: 'place_of_birth', gender: 'gender', house_no: 'house_no', address: 'address', purok: 'purok' } as const;

/** Preserve entered values without modifying OCR observations or supplying correction reasons. */
export function applyAccount(state: ReviewState, account?: RegistrationAccount): ReviewState {
  if (!account) return state;
  let next = state;
  for (const [key, field] of Object.entries(fields) as [keyof typeof fields, Field][]) {
    const value = account[key];
    // Blank optional Account fields leave genuine OCR suggestions available.
    // Any later deliberate clearing remains an explicit Review edit.
    if (typeof value !== 'string' || (!value.trim() && !['firstName', 'lastName', 'email', 'phone_number'].includes(key))) continue;
    next = editField(next, field, value);
  }
  return next;
}

/** Same field/password rules as final review; OCR/consent are deliberately later steps. */
export function accountErrors(account: RegistrationAccount): Partial<Record<keyof RegistrationAccount, string>> {
  const now = new Date();
  const today = new Date(now.getTime() + 8 * 60 * 60 * 1000).toISOString().slice(0, 10);
  const errors = validateReview(applyAccount(initialReview(), account), account.password, account.confirmPassword, today);
  const result: Partial<Record<keyof RegistrationAccount, string>> = {};
  for (const [key, field] of Object.entries(fields) as [keyof typeof fields, Field][]) if (errors[field]) result[key] = errors[field];
  for (const key of ['password', 'confirmPassword'] as const) if (errors[key]) result[key] = errors[key];
  return result;
}
