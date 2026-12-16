const { test } = require('node:test');
const assert = require('node:assert/strict');
const createLoader = require('./helpers/loadTs.cjs');
let user;
const load = createLoader({ react: { useMemo: (derive) => derive() }, '@/src/context/AuthContext': { useAuth: () => ({ user }) } });
const { useVerificationAccess } = load('src/hooks/useVerificationAccess.ts');
const { normalizeUser } = load('src/utils/normalizeUser.ts');
const full = { document_requests: true, appointments: true, complaints: true, identity_assurance: 'full' };
const nameOnly = { document_requests: false, appointments: false, complaints: true, identity_assurance: 'name_only' };
const account = (status, caps) => ({ id: 101, name: 'Synthetic Account', email: 'synthetic@example.invalid', role: 'resident', verification_status: status, service_capabilities: caps });
test('normalization retains strictly validated service capabilities and suspension', () => {
  assert.equal(normalizeUser(account('verified', full)).service_capabilities?.document_requests, true);
  assert.equal(normalizeUser(account('suspended', full)).verification_status, 'suspended');
  assert.equal(normalizeUser(account('verified', { ...full, document_requests: 'true' })).service_capabilities, undefined);
});
for (const [name, status, caps, documents, complaints] of [
  ['fully eligible', 'verified', full, true, true], ['name-only', 'verified', nameOnly, false, true],
  ['pending', 'pending', full, false, false], ['rejected', 'rejected', full, false, false],
  ['suspended', 'suspended', full, false, false], ['email-only', 'unverified', full, false, false],
  ['missing contract', 'verified', undefined, false, false],
  ['unavailable contract', 'verified', { ...full, identity_assurance: 'unavailable' }, false, false],
]) test(`${name} account receives only backend-confirmed service access`, () => {
  user = account(status, caps); const access = useVerificationAccess();
  assert.equal(access.canRequestDocuments, documents); assert.equal(access.canRequestAppointments, documents);
  assert.equal(access.canFileComplaints, complaints);
  if (!documents) assert.equal(typeof access.gateMessage, 'string');
});
test('document and appointment denial flags remain independent', () => {
  user = account('verified', { ...full, appointments: false });
  assert.equal(useVerificationAccess().canRequestDocuments, true);
  assert.equal(useVerificationAccess().canRequestAppointments, false);
  user = account('verified', { ...full, document_requests: false });
  assert.equal(useVerificationAccess().canRequestDocuments, false);
});
test('no signed-in account cannot file complaints', () => { user = null; assert.equal(useVerificationAccess().canFileComplaints, false); });
