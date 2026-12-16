const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');

global.IS_REACT_ACT_ENVIRONMENT = true;
const deferred = () => { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; }); return { promise, resolve, reject }; };
const flatten = style => Object.assign({}, ...[style].flat(Infinity).filter(Boolean));
const text = root => root.findAllByType('Text').map(node => node.children.filter(child => typeof child === 'string').join('')).join(' ');
const fixtures = (owner = 101) => ({
  documents: [{ id: 7, user_id: owner, document_type: 'Synthetic document with a long title that must remain readable', purpose: 'Synthetic purpose', status: 'ready_for_pickup', created_at: '2026-11-24 09:00:00' }],
  appointments: [{ id: 7, user_id: owner, reason: 'Synthetic appointment reason', status: 'approved', appointment_date: '2026-11-28', start_time: '09:00:00', end_time: '09:30:00', created_at: '2026-11-25 09:00:00' }],
  complaints: [{ id: 7, user_id: owner, category: 'Synthetic concern', complaint_text: 'Synthetic description', status: 'pending', response: 'Synthetic staff response', image: 'complaint/image/7', revision: 'a'.repeat(64), created_at: '2026-11-26 09:00:00' }],
});
function listResponse(url, data) {
  if (url.startsWith('/document/user/')) return { data: { success: true, data: { requests: data.documents } } };
  if (url.startsWith('/appointment/user/')) return { data: { success: true, data: { appointments: data.appointments } } };
  if (url.startsWith('/complaint/user/')) return { data: { success: true, data: { complaints: data.complaints } } };
  if (url === '/documents/history') return { data: { success: true, data: { request_id: 7, current_status: 'ready_for_pickup', history: [
    { id: '1', previous_status: null, status: 'pending', created_at: '2026-11-24 09:00:00' },
    { id: '2', previous_status: 'pending', status: 'ready_for_pickup', created_at: '2026-11-25 10:00:00' },
  ], history_matches_current_status: true } } };
  throw new Error('Unexpected endpoint');
}

async function setup({ data = fixtures(), get, eligible = true, width = 412, fontScale = 1 } = {}) {
  let focused = true, user = { id: 101 }, view;
  const routes = [], calls = [], alerts = [];
  const native = Object.fromEntries(['View', 'Text', 'Pressable', 'ScrollView', 'ActivityIndicator', 'RefreshControl', 'KeyboardAvoidingView'].map(name => [name, name]));
  native.Modal = function MockModal({ visible, children, ...props }) { return React.createElement('Modal', props, visible ? children : null); };
  native.StyleSheet = { create: value => value, hairlineWidth: 1 };
  native.Platform = { OS: 'android', select: value => value.android ?? value.default };
  native.useWindowDimensions = () => ({ width, height: 700, fontScale });
  native.Alert = { alert: (...args) => alerts.push(args) };
  const useFocused = (callback, enabled) => React.useEffect(() => enabled ? callback() : undefined, [callback, enabled]);
  const load = createLoader({
    'react-native': native,
    '@expo/vector-icons': { Ionicons: 'Icon' },
    'react-native-safe-area-context': { SafeAreaView: 'SafeAreaView', useSafeAreaInsets: () => ({ top: 24, bottom: 34, left: 0, right: 0 }) },
    '@react-navigation/native': { useFocusEffect: callback => useFocused(callback, focused) },
    '@/src/context/AuthContext': { useAuth: () => ({ user, sessionEpoch: boundary.getSessionEpoch() }) },
    '@/src/hooks/useVerificationAccess': { useVerificationAccess: () => ({ canRequestDocuments: eligible, canRequestAppointments: eligible, gateMessage: 'Synthetic identity requirement.' }) },
    '@/src/services/api': { get: (...args) => { calls.push(args); return get ? get(...args) : Promise.resolve(listResponse(args[0], data)); } },
    '@/src/components/AuthenticatedComplaintImage': { AuthenticatedComplaintImage: 'AuthenticatedComplaintImage' },
  });
  const boundary = load('src/utils/sessionBoundary.ts');
  const { RequestsScreen } = load('src/screens/RequestsScreen.tsx');
  const element = () => React.createElement(RequestsScreen, { navigation: { navigate: (...args) => routes.push(args) } });
  await act(async () => { view = create(element()); });
  return {
    load, calls, routes, alerts,
    get root() { return view.root; },
    text: () => text(view.root),
    cards: () => view.root.findAllByType('Pressable').filter(node => node.props.accessibilityHint === 'Open request details.'),
    press: label => act(async () => view.root.findByProps({ accessibilityLabel: label }).props.onPress()),
    async blur() { focused = false; await act(async () => view.update(element())); },
    async switchAccount() { boundary.advanceSession(); user = { id: 202 }; await act(async () => view.update(element())); },
    close: () => act(async () => view.unmount()),
  };
}

test('all four filters retain counts, selection, original identifiers and exact GET endpoints', async () => {
  const h = await setup();
  assert.deepEqual(h.calls.map(call => call[0]), ['/document/user/101', '/appointment/user/101', '/complaint/user/101']);
  assert.equal(h.cards().length, 3);
  for (const [label, kind] of [['Documents', 'documents'], ['Appointments', 'appointments'], ['Complaints', 'complaints']]) {
    await h.press(label + ', 1 requests');
    assert.equal(h.cards().length, 1);
    assert.equal(h.root.findByProps({ accessibilityLabel: label + ', 1 requests' }).props.accessibilityState.selected, true);
    await act(async () => h.cards()[0].props.onPress());
    const detail = h.root.findByType(h.load('src/components/requests/RequestDetailModal.tsx').RequestDetailModal);
    assert.equal(detail.props.item.kind, kind);
    assert.equal(detail.props.item.id, 7);
    assert.equal(detail.props.item.ref.id, 7);
    if (kind === 'complaints') assert.equal(h.root.findByType('AuthenticatedComplaintImage').props.complaintId, 7);
    await h.press('Back to requests');
  }
  await h.press('All, 3 requests');
  assert.equal(h.cards().length, 3);
  assert.equal(h.calls.filter(call => call[0] === '/documents/history').length, 1);
  await h.close();
});

test('summary preserves processed grouping and never relabels approval or pickup as completed', async () => {
  const h = await setup();
  const model = h.load('src/components/requests/requestsModel.ts');
  const summary = model.summarizeRequests(model.buildUnifiedRequests(...Object.values(fixtures())));
  assert.deepEqual(JSON.parse(JSON.stringify(summary)), { total: 3, pending: 1, processed: 2 });
  assert.match(h.text(), /Processed includes approved and ready requests/);
  for (const status of ['pending', 'approved', 'ready_for_pickup', 'rejected', 'completed', 'released', 'in_progress', 'resolved', 'cancelled']) {
    let view;
    const { StatusBadge } = h.load('src/components/StatusBadge.tsx');
    await act(async () => { view = create(React.createElement(StatusBadge, { status, wrap: true })); });
    const label = text(view.root).toLowerCase();
    assert.equal(label, status.replaceAll('_', ' '));
    assert.equal(view.root.findByType('Text').props.numberOfLines, undefined);
    await act(async () => view.unmount());
  }
  assert.equal(model.isProcessedStatus('rejected'), false);
  assert.equal(model.isProcessedStatus('cancelled'), false);
  await h.close();
});

test('legacy badge consumers keep their existing single-line behavior', async () => {
  const h = await setup(); let view;
  const { StatusBadge } = h.load('src/components/StatusBadge.tsx');
  await act(async () => { view = create(React.createElement(StatusBadge, { status: 'ready_for_pickup' })); });
  assert.equal(view.root.findByType('Text').props.numberOfLines, 1);
  assert.equal(text(view.root), 'Ready for Pickup');
  await act(async () => view.unmount()); await h.close();
});

test('loading state announces progress without claiming empty data or zero counts', async () => {
  const pending = deferred();
  const h = await setup({ get: url => pending.promise.then(() => listResponse(url, fixtures())) });
  assert.match(h.text(), /Loading requests/);
  assert.doesNotMatch(h.text(), /No requests yet/);
  assert.ok(h.root.findAllByProps({ accessibilityLabel: 'Total requests, loading' }).length > 0);
  await act(async () => pending.resolve());
  assert.equal(h.cards().length, 3);
  assert.doesNotMatch(h.text(), /Loading requests/);
  await h.close();
});

test('load errors show an accessible retry instead of a false empty state, then recover', async () => {
  let fail = true;
  const h = await setup({ get: async url => { if (fail) throw new Error('Synthetic offline'); return listResponse(url, fixtures()); } });
  assert.match(h.text(), /Requests unavailable/);
  assert.doesNotMatch(h.text(), /No requests yet/);
  assert.ok(h.root.findAllByProps({ accessibilityLabel: 'Total requests, count unavailable' }).length > 0);
  const retry = h.root.findByProps({ accessibilityLabel: 'Retry requests' });
  assert.equal(retry.props.accessibilityRole, 'button');
  assert.ok(flatten(retry.props.style({ pressed: false })).minHeight >= 48);
  fail = false; await h.press('Retry requests');
  assert.equal(h.calls.length, 6);
  assert.equal(h.cards().length, 3);
  await h.close();
});

test('empty-state destinations and identity eligibility gates remain intact', async () => {
  const empty = { documents: [], appointments: [], complaints: [] };
  for (const eligible of [true, false]) {
    const h = await setup({ data: empty, eligible });
    await h.press('Browse Services');
    assert.deepEqual(h.routes[0], ['ServicesTab']);
    for (const [filter, action] of [['Documents', 'Request a Document'], ['Appointments', 'Book an Appointment'], ['Complaints', 'File a Complaint']]) {
      await h.press(filter + ', 0 requests');
      await h.press(action);
    }
    if (eligible) assert.deepEqual(JSON.parse(JSON.stringify(h.routes.slice(1))), [
      ['DocumentsTab', { screen: 'RequestDocument' }], ['AppointmentsTab', { screen: 'Appointment' }], ['ComplaintsTab', { screen: 'Complaint' }],
    ]);
    else { assert.equal(h.alerts.length, 2); assert.deepEqual(JSON.parse(JSON.stringify(h.routes[1])), ['ComplaintsTab', { screen: 'Complaint' }]); }
    await h.close();
  }
});

test('foreign-owner responses cannot populate requests or details', async () => {
  for (const kind of ['documents', 'appointments', 'complaints']) {
    const data = fixtures(); data[kind][0].user_id = 202;
    const h = await setup({ data });
    assert.equal(h.cards().length, 0);
    assert.match(h.text(), /Requests unavailable/);
    await h.close();
  }
});

test('an account replacement clears prior items and open details while the next load is pending', async () => {
  const next = deferred();
  const h = await setup({ get: url => url.includes('/202') ? next.promise.then(() => listResponse(url, fixtures(202))) : Promise.resolve(listResponse(url, fixtures())) });
  await act(async () => h.cards()[0].props.onPress());
  assert.match(h.text(), /Synthetic description/);
  await h.switchAccount();
  assert.equal(h.cards().length, 0);
  assert.doesNotMatch(h.text(), /Synthetic description|Synthetic staff response/);
  await act(async () => next.resolve());
  assert.equal(h.cards().length, 3);
  await h.close();
});

for (const outcome of ['success', 'failure']) test('late request ' + outcome + ' after blur cannot update the screen', async () => {
  const pending = deferred();
  const h = await setup({ get: url => pending.promise.then(() => listResponse(url, fixtures())) });
  await h.blur();
  await act(async () => { if (outcome === 'success') pending.resolve(); else pending.reject(new Error('Synthetic late failure')); });
  assert.equal(h.cards().length, 0);
  assert.doesNotMatch(h.text(), /Requests unavailable/);
  await h.close();
});

test('narrow and enlarged-text layouts keep four wrapping 48dp filters and uncapped cards', async () => {
  for (const options of [{ width: 320, fontScale: 1 }, { width: 412, fontScale: 2 }]) {
    const h = await setup(options);
    const summary = h.root.findByType(h.load('src/components/requests/RequestsSummaryCard.tsx').RequestsSummaryCard);
    assert.ok(summary.findAllByType('View').some(node => flatten(node.props.style).flexDirection === 'column'));
    for (const label of ['All, 3 requests', 'Documents, 1 requests', 'Appointments, 1 requests', 'Complaints, 1 requests']) {
      const filter = h.root.findByProps({ accessibilityLabel: label });
      const style = flatten(filter.props.style({ pressed: false }));
      assert.ok(style.minHeight >= 48 && style.minWidth >= 48);
      assert.equal(style.maxWidth, '100%');
      assert.equal(flatten(filter.parent.props.style).flexWrap, 'wrap');
      assert.equal(filter.findByType('Text').props.numberOfLines, undefined);
    }
    assert.ok(h.cards().every(card => card.findAllByType('Text').every(node => node.props.numberOfLines === undefined)));
    const scroll = h.root.findByType('ScrollView');
    assert.ok(flatten(scroll.props.contentContainerStyle).paddingBottom > 128);
    await h.close();
  }
});

test('details scroll full titles and stacked fields, preserve private image access, and close normally', async () => {
  const h = await setup();
  await h.press('Documents, 1 requests'); await act(async () => h.cards()[0].props.onPress());
  const modal = h.root.findByType('Modal');
  assert.ok(modal.findAllByType('ScrollView').some(scroll => text(scroll).includes('Synthetic document with a long title')));
  assert.ok(modal.findAllByType('Text').every(node => node.props.numberOfLines === undefined));
  assert.deepEqual(Array.from(modal.findByType('SafeAreaView').props.edges), ['top', 'bottom', 'left', 'right']);
  const close = modal.findByProps({ accessibilityLabel: 'Back to requests' });
  assert.ok(flatten(close.props.style).width >= 48 && flatten(close.props.style).height >= 48);
  const reason = modal.findAllByType('Text').find(node => node.children.includes('Purpose'));
  assert.equal(flatten(reason.props.style).width, undefined);
  assert.notEqual(flatten(reason.parent.props.style).flexDirection, 'row');
  assert.match(h.text(), /Status history/);
  const refresh = h.root.findByProps({ accessibilityLabel: 'Refresh status history' });
  assert.ok(flatten(refresh.props.style).minHeight >= 48);
  await h.press('Back to Requests');
  assert.equal(h.root.findByType('Modal').children.length, 0);
  await h.close();
});

test('unknown statuses are displayed without a fabricated inactive or completed claim', async () => {
  const h = await setup(); let view;
  const { RequestDetailModal } = h.load('src/components/requests/RequestDetailModal.tsx');
  const item = { kind: 'appointments', id: 7, status: 'future_status', ref: fixtures().appointments[0] };
  await act(async () => { view = create(React.createElement(RequestDetailModal, { item, onClose() {} })); });
  assert.match(text(view.root), /future status/);
  assert.match(text(view.root), /latest status reported by the barangay/);
  assert.doesNotMatch(text(view.root), /no longer active|has been completed/);
  await act(async () => view.unmount()); await h.close();
});
