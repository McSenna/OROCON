'use strict';
// Exact installed EAS bare-project parser. No network, credentials or model calls.
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const base=path.resolve(__dirname,'..'),root=path.join(base,'releases/android-20261208-r2'),source=path.join(root,'source');
const cli='C:/Users/USER/AppData/Local/npm-cache/_npx/6bc7bae5c2059953/node_modules/eas-cli';
async function main(){
  const gradle=require(path.join(cli,'build/project/android/gradleUtils'));
  const app=require(path.join(cli,'build/project/android/applicationId'));
  const oldProject=path.join(base,'releases/android-20261208-r1/source');
  const oldGradle=await gradle.getAppBuildGradleAsync(oldProject);
  const oldContext=gradle.parseGradleCommand(':app:assembleRelease',oldGradle);
  const badId=await app.getApplicationIdFromBareAsync(oldProject,oldContext);
  assert.notEqual(badId,'com.oroconnect.mobile');assert.equal(app.isApplicationIdValid(badId),false);
  assert.notEqual(String(gradle.resolveConfigValue(oldGradle,'versionCode')),'11');
  const parsed=await gradle.getAppBuildGradleAsync(source);
  const profile=JSON.parse(fs.readFileSync(path.join(source,'eas.json'))).build['consolidated-release'];
  const context=gradle.parseGradleCommand(profile.android.gradleCommand,parsed);
  const id=await app.getApplicationIdFromBareAsync(source,context);
  const version=String(gradle.resolveConfigValue(parsed,'versionCode',context.flavor));
  assert.equal(id,'com.oroconnect.mobile');assert.equal(app.isApplicationIdValid(id),true);assert.equal(version,'11');
  assert.equal(context.buildType,'release');assert.equal(context.moduleName,'app');
  const before={...process.env};
  try{
    Object.assign(process.env,profile.env,{EAS_BUILD_PROFILE:'consolidated-release'});
    for(const key of ['OROCONNECT_KYC_DEVELOPMENT_BUILD','EXPO_PUBLIC_UNIFIED_LAB','EXPO_PUBLIC_GENUINE_DEVELOPMENT','OROCONNECT_LOCAL_CAPTURE_BUILD'])delete process.env[key];
    const config=require(path.join(source,'app.config.js'))({config:JSON.parse(fs.readFileSync(path.join(source,'app.json'))).expo});
    assert.equal(config.android.package,id);assert.equal(config.android.versionCode,11);
    assert.equal(config.extra.eas.projectId,'611892ec-c705-455a-99dd-8983f07c95ae');
    assert.equal(config.extra.apiBase,'https://oroconnect.tech/api/index.php');assert.equal(config.updates.enabled,false);
    assert.equal(config.extra.releaseScope,'core-services-kyc-disabled');assert.equal(config.android.allowBackup,false);
    const text=fs.readFileSync(path.join(source,'android/app/build.gradle'),'utf8');
    assert.match(text,/oroDigest != 'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b'/);
    assert.match(text,/signingConfig signingConfigs\.release/);assert.match(text,/Official consolidated release approval is required/);
  }finally{for(const key of Object.keys(process.env))if(!(key in before))delete process.env[key];Object.assign(process.env,before);}
  const result={status:'EXACT_EAS_NATIVE_PARSER_REGRESSION_PASS_NO_UPLOAD',original_conditional_metadata_rejected:true,
    corrected_application_id:id,corrected_version_code:Number(version),preserved_signer_guard:true,project_created:false,credentials_changed:false,build_started:false};
  fs.writeFileSync(path.join(root,'NATIVE-METADATA-REGRESSION.json'),JSON.stringify(result,null,2)+'\n',{flag:'wx'});
  console.log(JSON.stringify(result));
}
main().catch(error=>{console.error(error.name+': '+error.message);process.exitCode=1;});
