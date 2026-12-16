'use strict';
const assert=require('node:assert/strict');
const {ensureAndroidSdk}=require('./ensure-android-sdk.cjs');
const env={EAS_BUILD:'true',EAS_BUILD_PLATFORM:'android',EAS_BUILD_PROFILE:'consolidated-release',ANDROID_HOME:'/sdk',ANDROID_SDK_ROOT:'/sdk'};
let checks=0;
function failure(deps,code){assert.throws(()=>ensureAndroidSdk({env,platform:'linux',...deps}),new RegExp(code));checks++;}
failure({platform:'win32'},'EAS_RELEASE_ONLY');
failure({env:{...env,EAS_BUILD_PROFILE:'development'}},'EAS_RELEASE_ONLY');
failure({env:{...env,ANDROID_HOME:'/different'}},'ROOT_CONFLICT');
failure({env:{...env,ANDROID_HOME:'',ANDROID_SDK_ROOT:'relative'}},'ROOT_REQUIRED');
failure({exists:()=>false},'SDKMANAGER_REQUIRED');
const files=new Set(['/sdk/cmdline-tools/latest/bin/sdkmanager']);
const deps={env,platform:'linux',exists:p=>files.has(p),read:()=> 'Pkg.Revision = 36.0.0\n'};
failure({...deps,run:()=>({status:1})},'INSTALL_UNCONFIRMED');
failure({...deps,run:()=>({status:0})},'FILES_UNCONFIRMED');
let calls=0;
const ready=ensureAndroidSdk({...deps,run:(program,args,options)=>{
  calls++;assert.equal(program,'/sdk/cmdline-tools/latest/bin/sdkmanager');
  assert.deepEqual(args,['--sdk_root=/sdk','build-tools;36.0.0','platforms;android-36']);
  assert.equal(options.stdio,'inherit');assert.equal(options.timeout,240000);
  for(const leaf of ['build-tools/36.0.0/aapt2','build-tools/36.0.0/apksigner','build-tools/36.0.0/source.properties','platforms/android-36/android.jar'])files.add('/sdk/'+leaf);
  return {status:0};
}});assert.equal(ready.packages_installed,true);assert.equal(calls,1);checks++;
assert.equal(ensureAndroidSdk({...deps,run:()=>{throw Error('must not reinstall');}}).packages_installed,false);checks++;
failure({...deps,read:()=> 'Pkg.Revision = 35.0.0\n',run:()=>({status:0})},'FILES_UNCONFIRMED');
console.log(JSON.stringify({status:'ANDROID_SDK_HOOK_REGRESSION_PASS',checks,sdk_packages_actually_installed:false,build_submitted:false}));
