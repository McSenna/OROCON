const { test } = require('node:test'), assert = require('node:assert/strict');
const { Buffer } = require('node:buffer');
const load = require('./helpers/loadTs.cjs')({}, { Uint8Array, ArrayBuffer });
const { paymentPdfBase64 } = load('src/features/payments/paymentPdf.ts');
test('binary owned PDF response is encoded exactly without credential/path handling', () => {
  for (const length of [100, 101, 102, 103, 1024]) {
    const bytes = new Uint8Array(length); bytes.set(Buffer.from('%PDF-SYNTHETIC NOT A REAL RECEIPT'));
    assert.equal(paymentPdfBase64(bytes), Buffer.from(bytes).toString('base64'));
    assert.equal(paymentPdfBase64(bytes.buffer), Buffer.from(bytes).toString('base64'));
  }
});
test('invalid/missing/oversized/non-PDF responses cannot reach native printing', () => {
  for (const input of [null, '', 'file:///private', 'https://oroconnect.tech/private.pdf', {}, new Uint8Array(99), new Uint8Array(1048577), new Uint8Array(100)]) assert.throws(() => paymentPdfBase64(input), /PAYMENT_PDF_INVALID/);
});
