/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const createLoader = require('./helpers/loadTs.cjs');
const load = createLoader({}, { fetch() { throw Error('NETWORK_FORBIDDEN'); } });
const m = load('src/features/kycFoundation/model.ts');
const clone = value => JSON.parse(JSON.stringify(value));
const expected = { intake_id: 'a'.repeat(32), revision: 1 };
function response() {
  return { schema_version:'registration-kyc-foundation.v1',attempt_id:'b'.repeat(32),...expected,attempt_version:1,state:'capture_pending',expires_at:1200,
    capture_steps:['face_front','blink','look_left','look_right'],manual_outcome:null,synthetic_only:true,capture_guidance_only:true,capture_enabled:false,
    provider_status:'not_configured',biometric_assessment:'not_performed',biometric_verified:false,liveness_assessed:false,face_match_assessed:false,
    liveness_score:null,face_match_score:null,registration_status:'pending',automatic_activation:false,challenge_nonce:'c'.repeat(64) };
}
function consented() {
  let s=m.initialKycReview();
  for(const p of ['facial_capture','facial_processing'])s=m.setKycConsent(m.setKycNotice(s,p,{version:`synthetic-${p}-v1`,sha256:'d'.repeat(64),synthetic_only:true}),p,true);
  return s;
}
test('both distinct purposes start unchecked and unavailable without notices',()=>{
  const s=m.initialKycReview();assert.deepEqual(clone(s.consents),{facial_capture:false,facial_processing:false});
  assert.throws(()=>m.kycConsentAcknowledgments(s),/CONSENT_REQUIRED/);
  assert.throws(()=>m.setKycConsent(s,'facial_capture',true),/NOTICE_UNAVAILABLE/);
});
test('synthetic-only notice gate cannot masquerade as approved production privacy',()=>{
  assert.throws(()=>m.setKycNotice(m.initialKycReview(),'facial_capture',{version:'real',sha256:'d'.repeat(64),synthetic_only:false}),/NOTICE_UNAVAILABLE/);
});
test('distinct purposes and current versions are retained without client timestamps',()=>{
  const a=m.kycConsentAcknowledgments(consented());assert.notEqual(a.facial_capture.notice_version,a.facial_processing.notice_version);
  assert.equal(Object.hasOwn(a.facial_capture,'recorded_at'),false);
});
test('notice rotation clears consent, nonce and challenge',()=>{
  const s=m.applyKycResponse(consented(),response(),expected,1000);
  const next=m.setKycNotice(s,'facial_processing',{version:'synthetic-new',sha256:'e'.repeat(64),synthetic_only:true});
  assert.equal(next.nonce,null);assert.equal(next.challenge,null);assert.equal(next.consents.facial_processing,false);
});
test('valid contract retains pending status and never claims biometrics',()=>{
  const s=m.applyKycResponse(consented(),response(),expected,1000);assert.equal(s.challenge.state,'capture_pending');assert.match(s.message,/No liveness/);
  assert.equal(Object.isFrozen(s.challenge),true);assert.equal(Object.isFrozen(s.challenge.capture_steps),true);
});
test('legacy gesture and score objects do not parse as new biometric evidence',()=>{
  assert.throws(()=>m.parseKycView({liveness_passed:true,match_confidence:99}),/ASSURANCE_NOT_SUPPORTED/);
});
for(const [key,value] of [['automatic_activation',true],['biometric_verified',true],['liveness_assessed',true],['face_match_assessed',true],['face_match_score',90],['liveness_score',100],['capture_enabled',true],['synthetic_only',false],['registration_status','verified']]) {
  test(`unsupported assurance override ${key} is rejected`,()=>{const v=response();v[key]=value;assert.throws(()=>m.parseKycView(v),/ASSURANCE_NOT_SUPPORTED/);});
}
test('wrong intake and revision cannot reuse a result',()=>{
  assert.throws(()=>m.applyKycResponse(consented(),response(),{...expected,revision:2},1000),/STALE_INTAKE/);
  assert.throws(()=>m.applyKycResponse(consented(),response(),{...expected,intake_id:'f'.repeat(32)},1000),/STALE_INTAKE/);
});
test('expired, missing or malformed transient challenge nonce is rejected',()=>{
  assert.throws(()=>m.applyKycResponse(consented(),response(),expected,1200),/CHALLENGE_UNAVAILABLE/);
  const v=response();delete v.challenge_nonce;assert.throws(()=>m.applyKycResponse(consented(),v,expected,1000),/CHALLENGE_UNAVAILABLE/);
});
test('gesture acknowledgments are ordered guidance and never create liveness assurance',()=>{
  let s=m.applyKycResponse(consented(),response(),expected,1000);
  assert.throws(()=>m.acknowledgeKycGuidance(s,'blink'),/GUIDANCE_ORDER/);
  for(const step of s.challenge.capture_steps)s=m.acknowledgeKycGuidance(s,step);
  assert.equal(s.acknowledged.length,4);assert.equal(Object.hasOwn(s,'liveness_passed'),false);assert.match(s.message,/No liveness/);
});
test('manual fallback result discards nonce and identifies pending human review',()=>{
  let s=m.applyKycResponse(consented(),response(),expected,1000);const v=response();v.state='manual_review_required';v.attempt_version=2;delete v.challenge_nonce;
  s=m.applyKycResponse(s,v,expected,1001);assert.equal(s.nonce,null);assert.match(s.message,/not biometric verification/);
});
test('stale attempt version or cross-attempt response is rejected',()=>{
  const v=response();v.attempt_version=2;const s=m.applyKycResponse(consented(),v,expected,1000);
  assert.throws(()=>m.applyKycResponse(s,response(),expected,1000),/STALE_ATTEMPT/);
  const other=clone(v);other.attempt_id='f'.repeat(32);assert.throws(()=>m.applyKycResponse(s,other,expected,1000),/STALE_ATTEMPT/);
});
test('background/logout/account change clears all temporary state without persistence',()=>{
  assert.deepEqual(m.discardKycSession(),m.initialKycReview());assert.equal(m.discardKycSession().nonce,null);
});
test('manual approval outcome and fabricated guidance layouts are rejected',()=>{
  const a=response();a.manual_outcome='approved';assert.throws(()=>m.parseKycView(a),/CONTRACT_INVALID/);
  const b=response();b.capture_steps=['blink','face_front','look_left','look_right'];assert.throws(()=>m.parseKycView(b),/GUIDANCE_INVALID/);
});
test('actual database-free PHP fallback contract parses in the Android model',()=>{
  const workbench=process.env.OROCONNECT_TEST_REPOSITORY_ROOT ? path.join(process.env.OROCONNECT_TEST_REPOSITORY_ROOT,'development/defense2') : path.resolve(__dirname,'../..');
  const r=spawnSync('C:/xampp/php/php.exe',['-n',path.join(workbench,'backend/tests/support/KycContractFixture.php')],{encoding:'utf8',timeout:5000,windowsHide:true});
  assert.equal(r.status,0);const view=JSON.parse(r.stdout);assert.equal(Object.hasOwn(view,'challenge_nonce'),false);
  assert.equal(m.parseKycView(view).state,'manual_review_required');assert.equal(view.liveness_score,null);
});
