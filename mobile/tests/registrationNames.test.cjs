/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const ts = require('typescript');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../src/utils/registrationNames.ts'), 'utf8');
const out = { exports: {} };
vm.runInNewContext(ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS } }).outputText,
  { exports: out.exports, module: out });
const { registrationNames } = out.exports;

test('multipart names preserve case, whitespace, punctuation and Unicode code points', () => {
  const form = { firstName: ' Ana  María ', middleName: 'Mari\u0301a', lastName: 'Dela\u00a0Cruz ', suffix: 'Jr.' };
  const fields = registrationNames(form);
  assert.equal(fields.first_name, form.firstName);
  assert.equal(fields.middle_name, form.middleName);
  assert.equal(fields.last_name, form.lastName);
  assert.equal(fields.suffix, form.suffix);
});
test('empty optional names remain empty and literal suffix None remains literal', () => {
  const form = { firstName: 'Ana', middleName: '', lastName: 'Cruz', suffix: '' };
  assert.equal(registrationNames(form).suffix, '');
  assert.equal(registrationNames({ ...form, suffix: 'None' }).suffix, 'None');
});
test('registration screen uses raw multipart names and an empty suffix option', () => {
  const screen = fs.readFileSync(path.join(__dirname, '../src/screens/RegisterScreen.tsx'), 'utf8');
  assert.match(screen, /registrationNames\(form\)/);
  assert.doesNotMatch(screen, /payload\.append\('(first_name|middle_name|last_name|suffix)',.*\.trim\(/);
  assert.match(screen, /const SUFFIX_OPTIONS = \['',/);
});
