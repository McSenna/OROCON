/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const ts = require('typescript');
const output = { exports: {} };
vm.runInNewContext(ts.transpileModule(fs.readFileSync(path.join(__dirname, '../src/utils/documentPurposeWorkflow.ts'), 'utf8'), {
  compilerOptions: { module: ts.ModuleKind.CommonJS },
}).outputText, { exports: output.exports, module: output });
const { isPurposeComplete, resolvePurposeLabel, purposeRequestFields, resetPurposeOnTypeChange } = output.exports;

const types = [
  { id: 1, name: 'Barangay Certification', purpose_options: [
    { value: 'employment_requirement', label: 'Employment Requirement' },
    { value: 'other', label: 'Other (Specify)', custom: true },
  ] },
  { id: 2, name: 'Certificate of Indigency', purpose_options: [
    { value: 'medical_assistance', label: 'Medical Assistance' },
    { value: 'other', label: 'Other (Specify)', custom: true },
  ] },
];

test('each selected document resolves only its own backend-provided purpose label', () => {
  assert.equal(resolvePurposeLabel(types[0], 'employment_requirement', ''), 'Employment Requirement');
  assert.equal(resolvePurposeLabel(types[1], 'employment_requirement', ''), '');
});

test('purpose is required and Other requires custom text', () => {
  assert.equal(isPurposeComplete(types[0], '', ''), false);
  assert.equal(isPurposeComplete(types[0], 'other', ''), false);
  assert.equal(isPurposeComplete(types[0], 'other', 'Private test purpose'), true);
});

test('purpose payload sends stable code and only valid custom details', () => {
  assert.deepEqual(JSON.parse(JSON.stringify(purposeRequestFields(types[0], 'employment_requirement', ''))), {
    purpose_code: 'employment_requirement',
  });
  assert.deepEqual(JSON.parse(JSON.stringify(purposeRequestFields(types[0], 'other', ' Synthetic purpose '))), {
    purpose_code: 'other', custom_purpose: 'Synthetic purpose',
  });
  assert.equal(purposeRequestFields(types[0], 'unknown', ''), null);
  assert.equal(purposeRequestFields(types[0], 'other', '  '), null);
});

test('changing document type clears the selected purpose and custom text', () => {
  const changed = resetPurposeOnTypeChange(types[1]);
  assert.deepEqual(JSON.parse(JSON.stringify(changed)), {
    selectedType: types[1], purposeCode: '', customPurpose: '', purposeMenuOpen: false,
  });
});
