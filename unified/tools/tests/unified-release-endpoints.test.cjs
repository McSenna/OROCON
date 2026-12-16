'use strict';
const {test}=require('node:test'),assert=require('node:assert/strict'),path=require('node:path'),{pathToFileURL}=require('node:url');
const loader=require('../../mobile/tests/helpers/loadTs.cjs');
const official='https://oroconnect.tech/api/index.php',origin='https://oroconnect.tech',pin='a'.repeat(64);
test('official administrator endpoint accepts reviewed official API and rejects defense routing',async()=>{
 const {unifiedAdminEndpoint}=await import(pathToFileURL(path.resolve(__dirname,'../../frontend/src/api/unifiedEndpoint.js')));
 const approval={official:'1',releaseSha256:pin};
 assert.equal(unifiedAdminEndpoint(official,origin,approval),official);
 for(const base of [origin+'/defense/api/index.php','http://127.0.0.1:33939/api/index.php','https://evil.invalid/api/index.php'])assert.equal(unifiedAdminEndpoint(base,origin,approval),null);
 assert.equal(unifiedAdminEndpoint(official,origin,{official:'1'}),null);
});
test('signed mobile uses the official API and never admits a defense registration mode',()=>{
 const env={EXPO_PUBLIC_REGISTRATION_MODE:'official-release',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256:pin,EXPO_PUBLIC_UNIFIED_API_BASE:official,EXPO_PUBLIC_RELEASE_SCOPE:'basic-ocr-manual-review'};
 const load=loader({},{__DEV__:false,process:{env},URL});
 const release=load('src/config/registrationRelease.ts');
 assert.equal(release.officialApplicationEnabled(),true);assert.equal(release.basicRegistrationBuildEnabled(),true);assert.equal(release.enhancedFacialRegistrationRestricted(),true);
 assert.equal(load('src/config/api.ts').getApiBaseUrl(),official);
 assert.equal(release.officialRegistrationBase('capstone-defense',pin,origin+'/defense/api/index.php'),null);
 assert.equal(release.officialRegistrationBase('official-release',pin,origin+'/defense/api/index.php'),null);
});
test('production core scope retains the existing application and policy gates',()=>{
 const env={EXPO_PUBLIC_REGISTRATION_MODE:'official-release',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256:pin,EXPO_PUBLIC_UNIFIED_API_BASE:official,EXPO_PUBLIC_RELEASE_SCOPE:'core-services-kyc-disabled'};
 const load=loader({},{__DEV__:false,process:{env},URL});const r=load('src/config/registrationRelease.ts');
 assert.equal(r.officialApplicationEnabled(),true);assert.equal(r.officialRegistrationEnabled(),false);assert.equal(r.registrationRuntimeAllowed(),false);
 assert.equal(load('src/config/api.ts').getApiBaseUrl(),official);
});
