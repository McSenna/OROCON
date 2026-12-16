// @vitest-environment jsdom
// The admin sign-in OTP step, against the response the API actually returns.
//
// The backend answers a password-correct admin login with
// `{ success: true, data: { otp_required: true, user_id, masked_email } }`
// (authController.login) and requires `user_id` on both /admin/auth/verify-otp
// and /admin/auth/resend-otp (adminOtpSchema, resendOtpSchema).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import api from '../api/axios.js'
import Login from './Login.jsx'

vi.mock('../api/axios.js', () => ({ default: { post: vi.fn() } }))
vi.mock('../context/useAuth.jsx', () => ({ useAuth: () => ({ setAuthenticatedUser: vi.fn() }) }))

const otpChallenge = {
  data: {
    success: true,
    message: 'Enter the code sent to your email address to finish signing in.',
    data: { otp_required: true, user_id: 1, masked_email: 'c***@gmail.com' },
  },
}

async function signIn() {
  render(<MemoryRouter><Login /></MemoryRouter>)
  fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'admin@example.com' } })
  fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'Tin123456*' } })
  await act(async () => {
    fireEvent.click(screen.getByRole('button', { name: /Sign In/i }))
  })
}

describe('admin sign-in OTP step', () => {
  beforeEach(() => api.post.mockReset())
  afterEach(() => cleanup())

  it('shows the verification form when the API reports otp_required', async () => {
    api.post.mockResolvedValueOnce(otpChallenge)
    await signIn()
    expect(screen.queryByLabelText('Verification code')).toBeTruthy()
  })

  it('does not surface the challenge message as an error', async () => {
    api.post.mockResolvedValueOnce(otpChallenge)
    await signIn()
    expect(screen.queryByText(/finish signing in/i)).toBeNull()
  })

  it('sends user_id with the code, as the API requires', async () => {
    api.post.mockResolvedValueOnce(otpChallenge)
    await signIn()
    api.post.mockResolvedValueOnce({
      data: { success: true, message: 'Signed in.', data: { user: { id: 1, role: 'admin' } } },
    })
    fireEvent.change(screen.getByLabelText('Verification code'), { target: { value: '123456' } })
    await act(async () => {
      fireEvent.click(screen.getByRole('button', { name: /Verify and continue/i }))
    })
    expect(api.post).toHaveBeenLastCalledWith('/admin/auth/verify-otp', { user_id: 1, otp: '123456' })
  })

  it('holds resend behind a cooldown, then sends user_id as the API requires', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    try {
      api.post.mockResolvedValueOnce(otpChallenge)
      await signIn()
      // Resend is deliberately gated for 60s after a code is issued, so the
      // button is a countdown first and only then a working control.
      expect(screen.getByRole('button', { name: /Resend code in/i })).toBeTruthy()
      await act(async () => {
        vi.advanceTimersByTime(61_000)
      })
      api.post.mockResolvedValueOnce({ data: { success: true, message: 'A new code was sent.', data: { sent: true } } })
      await act(async () => {
        fireEvent.click(screen.getByRole('button', { name: /Resend verification code/i }))
      })
      expect(api.post).toHaveBeenLastCalledWith('/admin/auth/resend-otp', { user_id: 1 })
    } finally {
      vi.useRealTimers()
    }
  })
})
