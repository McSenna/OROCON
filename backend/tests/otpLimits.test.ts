import { test } from "node:test";
import assert from "node:assert/strict";
import {
  otpLimitExceeded,
  resolveOtpMaxRequests,
  resolveOtpWindowSeconds,
} from "../src/config/otpLimits.ts";

// -- Whether a request is over the limit --------------------------------------

test("under the limit is allowed", () => {
  assert.equal(otpLimitExceeded(4, 5), false);
});

test("at the limit is refused", () => {
  assert.equal(otpLimitExceeded(5, 5), true);
});

test("a max of 0 means unlimited, however many have been sent", () => {
  assert.equal(otpLimitExceeded(0, 0), false);
  assert.equal(otpLimitExceeded(500, 0), false);
});

// -- Configuration ------------------------------------------------------------

test("an unset max uses the fallback", () => {
  assert.equal(resolveOtpMaxRequests("", 5), 5);
});

test("0 is accepted and means unlimited", () => {
  assert.equal(resolveOtpMaxRequests("0", 5), 0);
});

test("a negative max throws rather than silently disabling the limit", () => {
  assert.throws(() => resolveOtpMaxRequests("-1", 5), /OTP_MAX_REQUESTS/);
});

test("a non-numeric max throws", () => {
  assert.throws(() => resolveOtpMaxRequests("off", 5), /OTP_MAX_REQUESTS/);
});

test("an unset window uses the fallback", () => {
  assert.equal(resolveOtpWindowSeconds("", 3600), 3600);
});

test("a positive window is accepted", () => {
  assert.equal(resolveOtpWindowSeconds("600", 3600), 600);
});

test("a zero window throws: a window of no time is not a limit", () => {
  assert.throws(() => resolveOtpWindowSeconds("0", 3600), /OTP_REQUEST_WINDOW_SECONDS/);
});
