/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const ts = require('typescript');
const output = { exports: {} };
vm.runInNewContext(ts.transpileModule(fs.readFileSync(path.join(__dirname, '../src/utils/documentWorkflow.ts'), 'utf8'), {
  compilerOptions: { module: ts.ModuleKind.CommonJS },
}).outputText, { exports: output.exports, module: output });
const { documentRetry, documentCachePolicy, ownedDocumentRows } = output.exports;
test('retry retains the key for identical details and changes it for a new draft', () => {
  const first = documentRetry(null, { user_id: 7, purpose: 'Synthetic' });
  assert.equal(documentRetry(first, { user_id: 7, purpose: 'Synthetic' }), first);
  assert.notEqual(documentRetry(first, { user_id: 8, purpose: 'Synthetic' }).key, first.key);
  assert.notEqual(documentRetry(first, { user_id: 7, purpose: 'Changed' }).key, first.key);
  assert.match(first.key, /^[A-Za-z0-9_-]{16,128}$/);
});
test('authorization failures purge protected cached requests; only network failures allow fallback', () => {
  for (const status of [401, 403]) assert.equal(documentCachePolicy(status, true), 'clear');
  for (const status of [404, 422, 500, 503]) assert.equal(documentCachePolicy(status, true), 'deny');
  assert.equal(documentCachePolicy(undefined, true), 'fallback');
  assert.equal(documentCachePolicy(undefined, false), 'deny');
});
test('lists and cache reject foreign owners, malformed rows and unsupported statuses', () => {
  const row = { id: 3, user_id: 7, document_type: 'Barangay Clearance', purpose: 'Synthetic', status: 'released' };
  assert.equal(ownedDocumentRows([row], 7)?.length, 1);
  for (const change of [{ user_id: 8 }, { user_id: undefined }, { id: 0 }, { status: 'completed' }, { purpose: [] }]) {
    assert.equal(ownedDocumentRows([{ ...row, ...change }], 7), null);
  }
  assert.equal(ownedDocumentRows('invalid', 7), null);
});
