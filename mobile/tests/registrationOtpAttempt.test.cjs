/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const ts = require('typescript');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../src/utils/registrationOtpAttempt.ts'), 'utf8');
const moduleOutput = { exports: {} };
vm.runInNewContext(ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS } }).outputText,
  { exports: moduleOutput.exports, module: moduleOutput });
const { RegistrationOtpAttempt } = moduleOutput.exports;
const issue = { registration_challenge_id: '12', registration_attempt_id: 'a'.repeat(64), expires_in: 600 };

test('verification belongs to the normalized email and current challenge', () => {
  const state = new RegistrationOtpAttempt();
  const generation = state.begin(' Owner@Example.invalid ');
  assert.equal(state.accept(generation, issue, 1000), true);
  assert.equal(state.canSubmit('owner@example.invalid', 2000), false);
  state.verify(generation);
  assert.equal(state.canSubmit('owner@example.invalid', 2000), true);
  assert.equal(state.canSubmit('other@example.invalid', 2000), false);
  assert.equal(state.canSubmit('owner@example.invalid', 601000), false);
});
test('email edits and resend discard proof and ignore stale responses', () => {
  const state = new RegistrationOtpAttempt();
  const old = state.begin('owner@example.invalid');
  state.reset();
  assert.equal(state.accept(old, issue, 1000), false);
  const current = state.begin('new@example.invalid');
  state.accept(current, issue, 1000);
  state.verify(current);
  state.begin('new@example.invalid');
  state.verify(current);
  assert.equal(state.canSubmit('new@example.invalid', 2000), false);
});
test('restart or restored login cookies cannot restore registration proof', () => {
  const state = new RegistrationOtpAttempt();
  assert.equal(state.binding, null);
  assert.equal(state.canSubmit('owner@example.invalid'), false);
});
test('malformed issue response never creates proof', () => {
  const state = new RegistrationOtpAttempt();
  const generation = state.begin('owner@example.invalid');
  assert.equal(state.accept(generation, { ...issue, registration_attempt_id: 'invalid' }, 1000), false);
  assert.equal(state.binding, null);
});
test('failed resend preserves prior binding but invalidates verified state', () => {
  const state = new RegistrationOtpAttempt();
  const first = state.begin('owner@example.invalid');
  state.accept(first, issue, 1000);
  state.verify(first);
  const resend = state.begin('owner@example.invalid');
  assert.equal(state.binding?.registration_attempt_id, issue.registration_attempt_id);
  assert.equal(state.canSubmit('owner@example.invalid', 2000), false);
  // A pre-issuance network failure or 429 leaves the old challenge usable;
  // the user must verify its code again before submitting.
  state.verify(resend);
  assert.equal(state.canSubmit('owner@example.invalid', 2000), true);
});
test('ambiguous resend failure cannot retain verified proof', () => {
  const state = new RegistrationOtpAttempt();
  const first = state.begin('owner@example.invalid');
  state.accept(first, issue, 1000);
  state.verify(first);
  state.begin('owner@example.invalid');
  state.verify(first);
  assert.equal(state.canSubmit('owner@example.invalid', 2000), false);
  state.reset(); // Server rejects the retired challenge on the next verify.
  assert.equal(state.binding, null);
});
