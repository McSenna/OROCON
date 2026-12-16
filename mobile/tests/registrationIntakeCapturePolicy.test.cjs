const { test } = require('node:test');
const assert = require('node:assert/strict');
const load = require('./helpers/loadTs.cjs')();
const profiles = load('src/features/registrationIntake/captureProfiles.ts');
const policy = load('src/features/registrationIntake/captureImagePolicy.ts');
const image = () => ({ uri: 'file:///cache/b1.jpg', source: 'camera', side: 'front', bytes: 3, width: 100, height: 80 });
test('B01 exact three identifiers, no aliases or unsupported documents', () => {
  assert.deepEqual(Array.from(profiles.ID_TYPES), ['national_id','postal_id','drivers_license']);
  for (const type of profiles.ID_TYPES) assert.equal(profiles.isIdType(type), true);
  for (const type of ['passport','student_permit','National ID','national_id ','__proto__',null,1,{}]) assert.equal(profiles.isIdType(type), false);
});
test('B02 Postal profile has no invented sides, all layouts clearly candidates', () => {
  assert.equal(profiles.profileReady('postal_id'), false);
  assert.equal(profiles.PROFILES.postal_id.sides.length, 0);
  assert.equal(profiles.PROFILES.postal_id.key, null);
  for (const type of ['national_id','drivers_license']) {
    assert.equal(profiles.profileReady(type), true);
    assert.deepEqual(Array.from(profiles.PROFILES[type].sides), ['front']);
    assert.match(profiles.PROFILES[type].key, /^synthetic-/);
  }
  assert.match(profiles.DEVELOPMENT_NOTICE, /never a real ID/);
  assert.match(profiles.DEVELOPMENT_NOTICE, /not OCR-supported/);
});
test('B05 strict local URI, dimensions and exact prepared-byte boundaries', () => {
  for (const uri of ['',null,'https://example.invalid/id','file:///x/../y','file:///x?key=value','file:///x/%2e%2e/y','file:///x\\y']) {
    assert.equal(policy.validLocalUri(uri), false);
  }
  assert.equal(policy.validLocalUri('content://picker/item/1'), true);
  for (const value of [NaN,Infinity,-1,0,1.2,'100',null]) assert.equal(policy.validDimensions(value,100), false);
  for (const bytes of [1,4_000_000]) assert.equal(policy.validateImage({ ...image(), bytes }), true);
  for (const patch of [{bytes:0},{bytes:4_000_001},{bytes:'3'},{width:Infinity},{width:2402},
    {side:'back'},{source:'vpn'},{uri:'content://picker/item/1'},{verification_status:'verified'}]) {
    assert.equal(policy.validateImage({ ...image(), ...patch }), false);
  }
});
test('B06 quality feedback describes real structural checks and manual blur/crop review', () => {
  assert.match(policy.QUALITY_HELP, /decoding.*checked locally/);
  assert.match(policy.QUALITY_HELP, /NOT automatically detected/);
  assert.match(policy.QUALITY_HELP, /recapture/);
  assert.doesNotMatch(policy.QUALITY_HELP, /[0-9]+%|verified|biometric/);
});
