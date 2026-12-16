const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
const deferred = () => { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; }); return { promise, resolve, reject }; };
const response = (id, events = [
  { id: '11', previous_status: null, status: 'pending', created_at: '2026-01-01 09:00:00' },
  { id: '12', previous_status: 'pending', status: 'ready_for_pickup', created_at: '2026-01-02 09:00:00' },
], extra = {}) => ({ data: { success: true, data: { request_id: id, current_status: 'ready_for_pickup', history: events, history_matches_current_status: true, ...extra } } });
const item = (id) => ({ kind: 'documents', id, title: 'Barangay Certification', status: 'pending', ref: { id, document_type: 'Barangay Certification', purpose: 'Synthetic purpose', status: 'pending' } });
async function setup(get) {
  const calls = [];
  const native = Object.fromEntries(['Modal','Pressable','ScrollView','Text','View','ActivityIndicator'].map((name) => [name,name]));
  native.StyleSheet = { create: (styles) => styles };
  const load = createLoader({
    'react-native': native, '@expo/vector-icons': { Ionicons: 'Ionicons' },
    'react-native-safe-area-context': { SafeAreaView: 'SafeAreaView' },
    '@/src/components/Card': { Card: 'Card' }, '@/src/components/PrimaryButton': { PrimaryButton: 'PrimaryButton' },
    '@/src/components/AuthenticatedComplaintImage': { AuthenticatedComplaintImage: 'AuthenticatedComplaintImage' },
    '@/src/components/StatusBadge': { StatusBadge: ({ status }) => React.createElement('Badge', { status }, status) },
    '@/src/services/api': { __esModule: true, default: { get: (...args) => { calls.push(args); return get(...args); } } },
    '@/src/theme/colors': { background: '#fff', border: '#ddd', info: '#123', primary: '#123', surface: '#fff', textPrimary: '#111', textSecondary: '#555' },
  }, { Error });
  const { RequestDetailModal } = load('src/components/requests/RequestDetailModal.tsx');
  let tree;
  await act(async () => { tree = create(React.createElement(RequestDetailModal, { item: item(10), onClose() {} })); });
  return { tree, calls, text: () => JSON.stringify(tree.toJSON()),
    async update(value) { await act(async () => tree.update(React.createElement(RequestDetailModal, { item: value, onClose() {} }))); },
    async close() { await act(async () => tree.unmount()); } };
}

test('mobile displays loading then persisted chronological history and authoritative current status', async () => {
  const request = deferred(); const view = await setup(() => request.promise);
  assert.match(view.text(), /Loading status history/);
  await act(async () => request.resolve(response(10)));
  assert.equal(view.calls[0][0], '/documents/history');
  assert.equal(view.calls[0][1].params.request_id, 10);
  assert.match(view.text(), /Status history/);
  assert.equal(view.tree.root.findAllByType('Badge')[0].props.status, 'ready_for_pickup');
  const text = view.text(); assert.ok(text.indexOf('Jan 1, 2026') < text.indexOf('Jan 2, 2026'));
  await view.close();
});
test('mobile shows empty history and omits all private fields', async () => {
  const view = await setup(async () => response(10, [], { current_status: 'released', admin_notes: 'PRIVATE' }));
  assert.match(view.text(), /No recorded status history is available/);
  assert.doesNotMatch(view.text(), /PRIVATE/);
  assert.equal(view.tree.root.findAllByType('Badge')[0].props.status, 'released');
  await view.close();
});
test('mobile exposes error/retry and warns about unrecorded historical changes', async () => {
  let first = true;
  const view = await setup(async () => { if (first) { first = false; throw new Error('Synthetic history failure.'); } return response(10, [{ id: '1', status: 'pending', created_at: '2026-01-01 09:00:00', metadata: 'PRIVATE' }], { history_matches_current_status: false }); });
  assert.match(view.text(), /Synthetic history failure/);
  await act(async () => view.tree.root.findByProps({ accessibilityLabel: 'Retry status history' }).props.onPress());
  assert.match(view.text(), /Some status changes may not have been recorded/);
  assert.doesNotMatch(view.text(), /PRIVATE/);
  await view.close();
});
for (const outcome of ['success','failure']) test(`mobile ignores stale history ${outcome} after switching or closing`, async () => {
  const old = deferred(); let first = true;
  const view = await setup(() => { if (first) { first = false; return old.promise; } return Promise.resolve(response(20, [], { current_status: 'released' })); });
  await view.update(item(20));
  assert.equal(view.calls[0][1].signal.aborted, true);
  await act(async () => outcome === 'success' ? old.resolve(response(10)) : old.reject(new Error('Old failure')));
  assert.doesNotMatch(view.text(), /Old failure|Jan 1, 2026/);
  assert.equal(view.tree.root.findAllByType('Badge')[0].props.status, 'released');
  await view.update(null); assert.doesNotMatch(view.text(), /Status history/);
  await view.close();
});
test('mobile rejects wrong-request payloads and never loads document history for other request kinds', async () => {
  const view = await setup(async () => response(99));
  assert.match(view.text(), /Could not load status history for this request/);
  await view.update({ kind: 'appointments', id: 10, status: 'pending', ref: { reason: 'Synthetic', appointment_date: '2026-01-01' } });
  assert.equal(view.calls.length, 1);
  await view.close();
});
test('mobile ignores an old response after closing and reopening the same request', async () => {
  const old = deferred(); let first = true;
  const view = await setup(() => { if (first) { first = false; return old.promise; } return Promise.resolve(response(10, [], { current_status: 'released' })); });
  await view.update(null);
  assert.equal(view.calls[0][1].signal.aborted, true);
  await view.update(item(10));
  await act(async () => old.resolve(response(10)));
  assert.equal(view.tree.root.findAllByType('Badge')[0].props.status, 'released');
  assert.match(view.text(), /No recorded status history is available/);
  assert.doesNotMatch(view.text(), /Jan 1, 2026/);
  await view.close();
});
