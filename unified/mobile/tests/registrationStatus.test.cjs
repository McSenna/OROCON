/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const ts = require('typescript');
const file = path.join(__dirname, '../src/utils/registrationStatus.ts');
const moduleOutput = { exports: {} };
vm.runInNewContext(ts.transpileModule(fs.readFileSync(file, 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS } }).outputText,
  { exports: moduleOutput.exports, module: moduleOutput });
const { loginAccess, parseRegistrationStatus } = moduleOutput.exports;
test('restricted credential response routes to status without resident authority', () => {
  assert.equal(loginAccess({ success: false, data: { status_only: true } }, 403), 'status');
  assert.equal(loginAccess({ success: false, data: {} }, 403), 'denied');
  assert.equal(loginAccess({ success: true, data: { user: { role: 'resident', verification_status: 'pending' } } }, 200), 'denied');
});
test('only verified resident login can open normal navigation', () => {
  for (const status of ['pending', 'unverified', 'rejected', 'suspended', undefined]) {
    assert.equal(loginAccess({ success: true, data: { user: { role: 'resident', verification_status: status } } }, 200), 'denied');
  }
  assert.equal(loginAccess({ success: true, data: { user: { role: 'resident', verification_status: 'verified' } } }, 200), 'resident');
  assert.equal(loginAccess({ success: true, data: { status_only: true, user: { role: 'resident', verification_status: 'verified' } } }, 200), 'denied');
});
test('status parsing fails closed and never enables self-resubmission', () => {
  const data = { registration_status: 'pending', message: 'Waiting for review.', updated_at: null, can_resubmit: false, requires_fresh_login: false };
  assert.equal(parseRegistrationStatus(data)?.registration_status, 'pending');
  assert.equal(parseRegistrationStatus({ ...data, can_resubmit: true }), null);
  assert.equal(parseRegistrationStatus({ ...data, registration_status: 'unknown' }), null);
  assert.equal(parseRegistrationStatus({ ...data, registration_status: 'verified' }), null);
  assert.equal(parseRegistrationStatus({ ...data, registration_status: 'verified', requires_fresh_login: true })?.registration_status, 'verified');
});
