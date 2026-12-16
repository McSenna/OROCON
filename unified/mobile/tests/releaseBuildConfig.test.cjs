/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const app = JSON.parse(fs.readFileSync(path.join(__dirname, '../app.json'), 'utf8')).expo;
const eas = JSON.parse(fs.readFileSync(path.join(__dirname, '../eas.json'), 'utf8'));
const source = fs.readFileSync(path.join(__dirname, '../app.config.js'), 'utf8');

// Only the config function runs, with a synthetic environment; Expo/EAS are never launched.
function resolve(env, config = app) {
  const module = { exports: {} };
  vm.runInNewContext(source, { module, process: { env }, URL });
  return module.exports({ config: structuredClone(config) });
}

test('unified candidate refuses production and preview builds',()=>{
 for(const profile of ['production','preview','cloud-staging','kyc-development'])assert.throws(()=>resolve({EAS_BUILD_PROFILE:profile}),/ISOLATED_MODULE01B_PROFILE_REQUIRED/);
});

test('Expo Go local configuration is fictional LAN only and cannot become an EAS release',()=>{
 const env={OROCONNECT_LOCAL_EXPO_GO:'1',EXPO_PUBLIC_LOCAL_EXPO_GO:'1',EXPO_PUBLIC_UNIFIED_API_BASE:'http://172.20.10.2:33939/api/index.php'};
 const c=resolve(env);assert.equal(c.extra.fictionalOnly,true);assert.equal(c.extra.genuineBiometricCallsAuthorized,false);assert.equal(c.extra.localKycCaptureAuthorized,false);assert.equal(c.extra.eas.projectId,app.extra.eas.projectId);
 for(const change of [{EAS_BUILD:'true'},{EAS_BUILD_PROFILE:'preview'},...['OROCONNECT_OFFICIAL_RELEASE_BUILD','OROCONNECT_RELEASE_BUILD','OROCONNECT_STAGING_BUILD','OROCONNECT_CLOUD_STAGING_BUILD','OROCONNECT_GENUINE_DEVELOPMENT_BUILD','OROCONNECT_LOCAL_CAPTURE_BUILD','OROCONNECT_KYC_DEVELOPMENT_BUILD'].map(k=>({[k]:'1'})),{EXPO_PUBLIC_UNIFIED_API_BASE:'https://oroconnect.tech/api/index.php'},{EXPO_PUBLIC_UNIFIED_API_BASE:'http://8.8.8.8:33939/api/index.php'},{EXPO_PUBLIC_LOCAL_EXPO_GO:'0'}])assert.throws(()=>resolve({...env,...change}));
});
test('reviewed development config uses the existing account/project with no OTA',()=>{
 const c=resolve({OROCONNECT_KYC_DEVELOPMENT_BUILD:'1',EAS_BUILD_PROFILE:'module01b-development'});
 assert.equal(c.owner,'ianjames123');assert.equal(c.slug,'oroconnect-mobile');assert.equal(c.extra.eas.projectId,'611892ec-c705-455a-99dd-8983f07c95ae');assert.equal(c.updates.enabled,false);
});
test('unfinished genuine capture stays disabled and development identity cannot replace official APK',()=>{
 const c=resolve({OROCONNECT_KYC_DEVELOPMENT_BUILD:'1'});assert.equal(c.android.package,'com.oroconnect.mobile.kycdev');assert.equal(c.extra.genuineBiometricCallsAuthorized,false);assert.equal(app.android.package,'com.oroconnect.mobile');
});
test('missing development opt-in and conflicting release flags are refused',()=>{
 assert.throws(()=>resolve({}));assert.throws(()=>resolve({OROCONNECT_KYC_DEVELOPMENT_BUILD:'1',OROCONNECT_RELEASE_BUILD:'1'}));
});
test('existing project separates development APK and fail-closed consolidated release, without OTA',()=>{
 assert.deepEqual(Object.keys(eas.build),['module01b-development','public-demo','consolidated-release']);
const demo=eas.build['public-demo'];assert.equal(demo.env.OROCONNECT_PUBLIC_DEMO_BUILD,'1');assert.equal(demo.env.EXPO_PUBLIC_UNIFIED_API_BASE,'https://srv2145834.hstgr.cloud/api/index.php');assert.equal(demo.env.EXPO_PUBLIC_REGISTRATION_MODE,undefined);assert.equal(demo.env.EXPO_PUBLIC_RELEASE_SCOPE,undefined);assert.equal(demo.env.EXPO_PUBLIC_AUTOMATED_BIOMETRICS_AUTHORIZED,undefined);
const dc=resolve({...demo.env,EAS_BUILD_PROFILE:'public-demo'});assert.equal(dc.android.package,'com.oroconnect.mobile');assert.equal(dc.extra.publicDemo,true);assert.equal(dc.extra.apiBase,'https://srv2145834.hstgr.cloud/api/index.php');assert.equal(dc.extra.genuineBiometricCallsAuthorized,false);assert.throws(()=>resolve({...demo.env,EAS_BUILD_PROFILE:'public-demo',EXPO_PUBLIC_UNIFIED_API_BASE:'https://oroconnect.tech/api/index.php'}));assert.throws(()=>resolve({...demo.env,EAS_BUILD_PROFILE:'public-demo',EXPO_PUBLIC_REGISTRATION_MODE:'official-release'}));
assert.match(eas.build['module01b-development'].android.gradleCommand,/:app:assembleDebug/);assert.match(eas.build['module01b-development'].android.applicationArchivePath,/\.apk$/);assert.equal(eas.build['module01b-development'].distribution,'internal');
 const p=eas.build['consolidated-release'];assert.equal(p.distribution,'internal');assert.match(p.android.gradleCommand,/:app:assembleRelease/);assert.match(p.android.applicationArchivePath,/\.apk$/);
 assert.throws(()=>resolve(p.env),/OFFICIAL_CONSOLIDATED_RELEASE_APPROVAL_REQUIRED/);
 const c=resolve({...p.env,EAS_BUILD_PROFILE:'consolidated-release',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256:'a'.repeat(64)});assert.equal(c.android.package,'com.oroconnect.mobile');assert.equal(c.updates.enabled,false);assert.equal(c.extra.releaseApprovalSha256,'a'.repeat(64));
});

test('basic manual registration release preserves identity and denies unreviewed scopes',()=>{
 const env={...eas.build['consolidated-release'].env,EAS_BUILD_PROFILE:'consolidated-release',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256:'a'.repeat(64),OROCONNECT_RELEASE_VERSION_CODE:'15',EXPO_PUBLIC_RELEASE_SCOPE:'basic-ocr-manual-review'};
 const c=resolve(env);assert.equal(c.android.package,'com.oroconnect.mobile');assert.equal(c.android.versionCode,15);assert.equal(c.extra.apiBase,'https://oroconnect.tech/api/index.php');assert.equal(c.extra.releaseScope,'basic-ocr-manual-review');assert.equal(c.updates.enabled,false);
 assert.equal(c.extra.genuineBiometricCallsAuthorized,undefined);assert.equal(c.extra.localKycCaptureAuthorized,undefined);
 assert.throws(()=>resolve({...env,EXPO_PUBLIC_RELEASE_SCOPE:'unknown'}),/RELEASE_SCOPE_REVIEW_REQUIRED/);
 assert.throws(()=>resolve({...env,EXPO_PUBLIC_RELEASE_APPROVAL_SHA256:''}),/OFFICIAL_CONSOLIDATED_RELEASE_APPROVAL_REQUIRED/);
});
