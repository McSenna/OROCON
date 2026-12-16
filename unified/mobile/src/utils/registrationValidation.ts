/**
 * OROCONNECT — client-side registration field rules (mirror backend AuthController).
 */

import { isAxiosError } from 'axios';

export const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
export const PASSWORD_MIN_LENGTH = 8;

export function normalizePhoneDigits(phone: string): string {
  return phone.trim().replace(/\D/g, '');
}

/** Philippine mobile: 09XXXXXXXXX (11 digits) or 639XXXXXXXXX (12 digits). */
export function isValidPhilippinePhone(phone: string): boolean {
  const digits = normalizePhoneDigits(phone);
  return /^09\d{9}$/.test(digits) || /^639\d{9}$/.test(digits);
}

export function registrationErrorMessage(err: unknown): string {
  if (isAxiosError(err)) {
    const body = err.response?.data as { message?: string } | undefined;
    if (body && typeof body.message === 'string' && body.message.trim() !== '') {
      return body.message;
    }

    if (err.code === 'ECONNABORTED') {
      return 'Request timed out. Please try again.';
    }

    if (!err.response) {
      return 'Unable to connect to the OroConnect server. Please check your connection and try again.';
    }

    if (err.response.status >= 500) {
      return 'The OroConnect server is temporarily unavailable. Please try again later.';
    }
  }

  return 'Could not complete registration. Please try again.';
}
