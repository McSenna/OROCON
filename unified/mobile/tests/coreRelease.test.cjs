const {test}=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const loader=require('./helpers/loadTs.cjs');
const env={EXPO_PUBLIC_REGISTRATION_MODE:'official-release',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256:'a'.repeat(64),
  EXPO_PUBLIC_UNIFIED_API_BASE:'https://oroconnect.tech/api/index.php',EXPO_PUBLIC_RELEASE_SCOPE:'core-services-kyc-disabled'};
test('core release connects to official backend while ID/biometric clients and native capture remain denied',()=>{
  const load=loader({}, {__DEV__:false,process:{env}});
  const p=load('src/config/registrationRelease.ts');
  assert.equal(p.officialApplicationEnabled(),true);assert.equal(p.officialRegistrationEnabled(),false);assert.equal(p.registrationRuntimeAllowed(),false);
  assert.equal(p.localCaptureBuildAuthorized({localKycCaptureAuthorized:true,localCaptureApprovalSha256:'b'.repeat(64)}),false);
  assert.equal(load('src/config/api.ts').getApiBaseUrl(),env.EXPO_PUBLIC_UNIFIED_API_BASE);
  const {KycClient}=load('src/features/kycFoundation/client.ts');let calls=0;
  assert.throws(()=>new KycClient(true,async()=>{calls++;},{officialRelease:true,apiBase:env.EXPO_PUBLIC_UNIFIED_API_BASE+'/registration/kyc/'}),/KYC_DEVELOPMENT_DISABLED/);
  assert.equal(calls,0);
});
test('core APK uses same application/project and rejects native capture opt-in',()=>{
  const module={exports:{}};const vars={...env,OROCONNECT_OFFICIAL_RELEASE_BUILD:'1',OROCONNECT_RELEASE_VERSION_CODE:'11',EAS_BUILD_PROFILE:'consolidated-release'};
  const code=fs.readFileSync(path.join(__dirname,'../app.config.js'),'utf8');
  const app=JSON.parse(fs.readFileSync(path.join(__dirname,'../app.json'),'utf8')).expo;
  vm.runInNewContext(code,{module,process:{env:vars},URL});const c=module.exports({config:app});
  assert.equal(c.android.package,'com.oroconnect.mobile');assert.equal(c.extra.eas.projectId,'611892ec-c705-455a-99dd-8983f07c95ae');
  assert.equal(c.extra.releaseScope,'core-services-kyc-disabled');assert.equal(c.updates.enabled,false);
  vars.OROCONNECT_LOCAL_CAPTURE_BUILD='1';assert.throws(()=>module.exports({config:app}),/KYC_POLICY_APPROVAL_REQUIRED/);
});
