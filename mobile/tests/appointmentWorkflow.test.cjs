/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const ts = require('typescript');
const output = { exports: {} };
vm.runInNewContext(ts.transpileModule(fs.readFileSync(path.join(__dirname, '../src/utils/appointmentWorkflow.ts'), 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS } }).outputText, { exports: output.exports, module: output });
const { ownedAppointments, appointmentAvailability, createAppointmentRequestScope, appointmentOfficials, validAppointmentOfficial } = output.exports;
const loadTs = require('./helpers/loadTs.cjs');
const cancellation = loadTs()('src/utils/appointmentCancellation.ts');
test('appointment tracking rejects foreign account data and unsupported statuses', () => {
  const row = { id: 1, user_id: 7, reason: 'Synthetic', appointment_date: '2081-01-01', start_time: '09:00:00', end_time: '09:30:00', status: 'approved' };
  assert.equal(ownedAppointments([row], 7)?.length, 1);
  for (const change of [{ user_id: 8 }, { id: 0 }, { status: 'released' }, { reason: [] }]) assert.equal(ownedAppointments([{ ...row, ...change }], 7), null);
});
test('appointment history retains rejected rows and official snapshots', () => {
  const row = { id: 1, user_id: 7, reason: 'Synthetic', appointment_date: '2081-01-01', start_time: '09:00:00', end_time: '09:30:00', status: 'rejected', official_name_snapshot: 'Hon. Example', official_position_snapshot: 'Kagawad', rejection_reason: 'Incomplete request' };
  assert.deepEqual(ownedAppointments([row], 7), [row]);
});
test('official directory parsing requires stable numeric IDs, names and positions', () => {
  const officials = [{ id: 1, full_name: 'Hon. Example', position: 'Punong Barangay' }];
  assert.equal(JSON.stringify(appointmentOfficials(officials)), JSON.stringify(officials));
  assert.equal(validAppointmentOfficial(1, officials), true);
  const normalized = appointmentOfficials([{ id: '1', full_name: ' Hon. Example ', position: ' Punong Barangay ' }]);
  assert.equal(JSON.stringify(normalized), JSON.stringify(officials));
  assert.equal(validAppointmentOfficial(1, normalized), true);
  assert.equal(validAppointmentOfficial(2, officials), false);
  for (const invalid of [[{ id: 0, full_name: 'x', position: 'y' }], [{ id: 1, full_name: '', position: 'y' }], [{ id: 1, full_name: 'x', position: null }], {}]) assert.equal(appointmentOfficials(invalid), null);
});
test('availability is bound to selected date, Manila timezone and persisted canonical model', () => {
  const row = { date: '2081-01-01', timezone: 'Asia/Manila', duration_minutes: 30, auto_assign: true, available_count: 1,
    settings: { date: '2081-01-01', is_unavailable: false }, announcements: [], slots: [{ start: '09:00:00', end: '09:30:00', available: true }] };
  assert.equal(appointmentAvailability(row, row.date), row);
  assert.equal(appointmentAvailability(row, '2081-01-02'), null);
  for (const change of [{ timezone: 'UTC' }, { duration_minutes: 60 }, { auto_assign: false }, { available_count: 2 }, { settings: { date: '2081-01-02', is_unavailable: false } }]) assert.equal(appointmentAvailability({ ...row, ...change }, row.date), null);
});

test('delayed booking/availability results are ignored across account switch and unmount', async () => {
  const scope = createAppointmentRequestScope(7); let finishOld; let rendered = 'empty';
  const token = scope.begin();
  const result = new Promise((resolve) => { finishOld = resolve }).then((value) => { if (scope.isCurrent(token, 7)) rendered = value; });
  scope.select(8); finishOld('account A appointment'); await result;
  assert.equal(rendered, 'empty');
  const current = scope.begin(); assert.equal(scope.isCurrent(current, 8), true); assert.equal(scope.isCurrent(current, 7), false);
  scope.cancel(); assert.equal(scope.isCurrent(current, 8), false);
});
test('superseded date availability cannot clear a newer request state', () => {
  const scope = createAppointmentRequestScope(7); const dateA = scope.begin(); const dateB = scope.begin();
  assert.equal(scope.isCurrent(dateA, 7), false); assert.equal(scope.isCurrent(dateB, 7), true);
});
test('resident cancellation is offered only for pending and approved appointments', () => {
  for (const status of ['pending', 'approved']) assert.equal(cancellation.canResidentCancel(status), true);
  for (const status of ['completed', 'cancelled']) assert.equal(cancellation.canResidentCancel(status), false);
});
test('cancellation uses the dedicated endpoint and validates the exact appointment response', async () => {
  const calls = [];
  const api = { post: async (...args) => { calls.push(args); return { data: { success: true, data: { id: 42, status: 'cancelled' } } }; } };
  await cancellation.submitAppointmentCancellation(api, 42);
  assert.equal(JSON.stringify(calls), JSON.stringify([['/appointment/cancel', { id: 42 }]]));
  await cancellation.submitAppointmentCancellation(api, '42');
  assert.equal(JSON.stringify(calls[1]), JSON.stringify(['/appointment/cancel', { id: 42 }]));
  for (const appointmentId of [0, -1, 1.5, Number.MAX_SAFE_INTEGER + 1, '042', '42x', '9007199254740992']) {
    await assert.rejects(cancellation.submitAppointmentCancellation(api, appointmentId), /Invalid appointment id/);
  }
  await assert.rejects(cancellation.submitAppointmentCancellation({ post: async () => ({ data: { success: true, data: { id: 41, status: 'cancelled' } } }) }, 42), /could not be confirmed/);
  await assert.rejects(cancellation.submitAppointmentCancellation({ post: async () => ({ data: { success: true, data: { id: 42, status: 'approved' } } }) }, 42), /could not be confirmed/);
});
