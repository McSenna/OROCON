const { test } = require('node:test'), assert = require('node:assert/strict');
const { Buffer } = require('node:buffer');
const React = require('react'), renderer = require('react-test-renderer');
const loader = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
async function mount({ late = false, nativeFailure = false } = {}) {
  let tree, listener, finish; const gets = [], prints = [];
  const bytes = new Uint8Array(100); bytes.set(Buffer.from('%PDF-SYNTHETIC PAYMENT TRANSPORT ONLY'));
  const api = { async get(route, config) {
    gets.push({ route, config });
    if (route === '/services/receipts') return { data: { success: true, data: { receipts: [{ id: 'a'.repeat(32), receipt_number: 'SYNTHETIC-RECORD', request_id: 11, amount_centavos: 12500, currency: 'PHP', status: 'issued' }] } } };
    assert.equal(route, '/services/receipt-pdf');
    if (late) return new Promise(resolve => { finish = () => resolve({ data: bytes.buffer }); });
    return { data: bytes.buffer };
  } };
  const native = { async printPaymentPdf(body) { prints.push(body); if (nativeFailure) throw Error('PRIVATE-NATIVE-DETAIL'); return { status: 'dialog_requested_not_printed' }; } };
  const load = loader({ 'react-native': { Button: 'Button', ScrollView: 'ScrollView', Text: 'Text', TextInput: 'TextInput', AppState: { addEventListener(_, fn) { listener = fn; return { remove() {} }; } } },
    '../services/api': { __esModule: true, default: api }, '../features/security/SensitiveScreen': { SensitiveScreen: p => p.children },
    '../features/orobot/OroBotScreen': { OroBotScreen: 'UnrelatedOroBotScreen' },
    'expo-modules-core': { requireOptionalNativeModule: () => native } }, { ArrayBuffer, Uint8Array });
  const Screen = load('src/screens/UnifiedServiceScreens.tsx').PaymentRecordsScreen;
  await renderer.act(async () => { tree = renderer.create(React.createElement(Screen)); });
  return { tree, gets, prints, text: () => JSON.stringify(tree.toJSON()), async press(title) { await renderer.act(async () => { const b = tree.root.findAllByType('Button').find(b => b.props.title === title); assert.ok(b); if (!b.props.disabled) b.props.onPress(); for (let i = 0; i < 8; i++) await Promise.resolve(); }); },
    async background() { await renderer.act(async () => listener('background')); }, async finish() { await renderer.act(async () => finish()); }, async close() { await renderer.act(async () => tree.unmount()); } };
}
test('owned PDF uses the existing API and reports only a requested native dialog', async () => {
  const h = await mount(); await h.press('Load my records'); await h.press('Print or save this payment PDF');
  assert.equal(h.prints.length, 1); assert.match(h.text(), /Confirm completion on your phone/);
  assert.equal(h.gets[1].config.params.receipt_id, 'a'.repeat(32)); assert.equal(h.gets[1].config.responseType, 'arraybuffer');
  assert.equal(Buffer.from(h.prints[0], 'base64').subarray(0, 5).toString(), '%PDF-'); await h.close();
});
test('late response after backgrounding cannot export a retired resident view', async () => {
  const h = await mount({ late: true }); await h.press('Load my records'); await h.press('Print or save this payment PDF');
  await h.background(); await h.finish(); assert.equal(h.prints.length, 0); assert.doesNotMatch(h.text(), /SYNTHETIC-RECORD/); await h.close();
});
test('native printing failure is sanitized and never changes financial state', async () => {
  const h = await mount({ nativeFailure: true }); await h.press('Load my records'); await h.press('Print or save this payment PDF');
  assert.match(h.text(), /Print\/save unavailable/); assert.doesNotMatch(h.text(), /PRIVATE-NATIVE-DETAIL/); assert.equal(h.gets.length, 2); await h.close();
});
