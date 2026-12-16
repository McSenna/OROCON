'use strict';
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const base=path.resolve(__dirname,'..'),root=path.join(base,'releases/android-20261209-r4'),source=path.join(root,'source');
const cli='C:/Users/USER/AppData/Local/npm-cache/_npx/6bc7bae5c2059953/node_modules/eas-cli';
const hash=raw=>crypto.createHash('sha256').update(raw).digest('hex');
async function main(){
  const inventory=JSON.parse(fs.readFileSync(path.join(root,'SOURCE-INVENTORY.json')));
  const profile=JSON.parse(fs.readFileSync(path.join(source,'eas.json'))).build['consolidated-release'];
  const gradle=require(path.join(cli,'build/project/android/gradleUtils'));
  const app=require(path.join(cli,'build/project/android/applicationId'));
  const parsed=await gradle.getAppBuildGradleAsync(source),context=gradle.parseGradleCommand(profile.android.gradleCommand,parsed);
  assert.equal(await app.getApplicationIdFromBareAsync(source,context),'com.oroconnect.mobile');
  assert.equal(String(gradle.resolveConfigValue(parsed,'versionCode',context.flavor)),'11');
  Object.assign(process.env,profile.env,{EAS_BUILD_PROFILE:'consolidated-release',EAS_PROJECT_ROOT:source});
  for(const key of ['OROCONNECT_KYC_DEVELOPMENT_BUILD','EXPO_PUBLIC_UNIFIED_LAB','EXPO_PUBLIC_GENUINE_DEVELOPMENT','OROCONNECT_LOCAL_CAPTURE_BUILD'])delete process.env[key];
  const config=require(path.join(source,'app.config.js'))({config:JSON.parse(fs.readFileSync(path.join(source,'app.json'))).expo});
  assert.equal(config.android.package,'com.oroconnect.mobile');assert.equal(config.android.versionCode,11);
  assert.equal(config.extra.eas.projectId,'611892ec-c705-455a-99dd-8983f07c95ae');
  assert.equal(config.extra.apiBase,'https://oroconnect.tech/api/index.php');assert.equal(config.updates.enabled,false);
  assert.equal(config.extra.releaseScope,'core-services-kyc-disabled');
  const Client=require(path.join(cli,'build/vcs/clients/noVcs')).default;
  const output=path.join(root,'archive-inspection');assert.equal(fs.existsSync(output),false);
  await new Client({cwdOverride:source}).makeShallowCopyAsync(output);
  const actual=new Map();
  function walk(folder){for(const entry of fs.readdirSync(folder,{withFileTypes:true})){const p=path.join(folder,entry.name);assert.equal(fs.lstatSync(p).isSymbolicLink(),false);if(entry.isDirectory())walk(p);else{assert.equal(entry.isFile(),true);actual.set(path.relative(output,p).replaceAll('\\','/'),hash(fs.readFileSync(p)));}}}
  walk(output);assert.equal(actual.size,230);
  for(const item of inventory.inventory)assert.equal(actual.get(item.path),item.sha256,item.path);
  const result={status:'PASS',actual_files:actual.size,missing:[],unexpected:[],changed:[],node_modules_included:false,source_uploaded:false,build_started:false};
  fs.writeFileSync(path.join(root,'ARCHIVE-INSPECTION.json'),JSON.stringify(result,null,2)+'\n',{flag:'wx'});
  fs.writeFileSync(path.join(root,'NATIVE-METADATA-REGRESSION.json'),JSON.stringify({status:'EXACT_EAS_NATIVE_PARSER_AND_CONFIG_PASS_NO_UPLOAD',package:config.android.package,version_code:11,api:config.extra.apiBase,existing_project_id:config.extra.eas.projectId,scope:config.extra.releaseScope,signer_guard_source_unchanged:true},null,2)+'\n',{flag:'wx'});
  const names=['APPROVAL-NOTES.txt','BUILD-SCOPE.json','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','start-build.cjs','remote-metadata.cjs','ARCHIVE-INSPECTION.json','NATIVE-METADATA-REGRESSION.json','TOOLCHAIN-REVIEW.json'];
  const manifest=names.sort().map(n=>hash(fs.readFileSync(path.join(root,n)))+'  '+n+'\n').join('');
  fs.writeFileSync(path.join(root,'REVIEW-SHA256SUMS.txt'),manifest,{flag:'wx'});
  console.log(JSON.stringify({status:'NATIVE_SDK_CORRECTION_LOCAL_REVIEW_PASS_NOT_SUBMITTED',files:actual.size,review_manifest_sha256:hash(manifest),start_script_sha256:hash(fs.readFileSync(path.join(root,'start-build.cjs'))),build_submitted:false,credentials_changed:false,production_changed:false}));
}
main().catch(e=>{console.error(e.name+': '+e.message);process.exitCode=1;});
