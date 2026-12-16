'use strict';
// One authorized free-plan candidate build. Never retries, submits, updates,
// creates credentials/projects, changes subscriptions or deploys the backend.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {spawnSync}=require('node:child_process');
const base=path.resolve(__dirname,'..'),root=path.join(base,'releases/android-20261208-r1'),source=path.join(root,'source');
const cli='C:/Users/USER/AppData/Local/npm-cache/_npx/6bc7bae5c2059953/node_modules/eas-cli/bin/run';
function check(v,code){if(!v)throw new Error(code);}
const hash=b=>crypto.createHash('sha256').update(b).digest('hex');
const read=name=>JSON.parse(fs.readFileSync(path.join(root,name),'utf8'));
const save=(name,value)=>fs.writeFileSync(path.join(root,name),JSON.stringify(value,null,2)+'\n',{flag:'wx',mode:0o600});
function main(){
  check(!fs.existsSync(path.join(root,'BUILD-ATTEMPT.json')),'PRESERVE_EXISTING_BUILD_ATTEMPT_NO_RETRY');
  check(hash(fs.readFileSync(cli))==='800289097b1a764555ac185515e3dd4d53b0a7966fdfbe60c3699667c241c68f','EXISTING_PINNED_CLI_REQUIRED');
  const inventory=read('SOURCE-INVENTORY.json'),archive=read('ARCHIVE-INSPECTION.json'),scope=read('BUILD-SCOPE.json');
  check(archive.status==='PASS'&&archive.actual_files===229&&inventory.files===229,'ACTUAL_ARCHIVE_REVIEW_REQUIRED');
  check(scope.android_package==='com.oroconnect.mobile'&&scope.version_code===11&&scope.paid_builds_authorized===false
    &&scope.release_scope==='core-services-kyc-disabled'&&scope.real_id_processing_authorized===false&&scope.biometric_processing_authorized===false,
    'REVIEWED_CANDIDATE_SCOPE_REQUIRED');
  check(hash(fs.readFileSync(path.join(root,'BUILD-SCOPE.json')))===inventory.public_build_binding_sha256,'PUBLIC_BUILD_BINDING_REQUIRED');
  for(const entry of inventory.inventory){
    check(!entry.path.includes('..')&&!path.isAbsolute(entry.path),'REVIEWED_RELATIVE_SOURCE_REQUIRED');
    check(hash(fs.readFileSync(path.join(source,entry.path)))===entry.sha256,'CANDIDATE_SOURCE_CHANGED_STOP');
  }
  const profile=JSON.parse(fs.readFileSync(path.join(source,'eas.json'),'utf8')).build['consolidated-release'];
  check(profile.credentialsSource==='remote'&&profile.developmentClient===false&&profile.android.resourceClass==='medium'
    &&profile.env.EXPO_PUBLIC_RELEASE_APPROVAL_SHA256===inventory.public_build_binding_sha256,'FROZEN_EXISTING_RELEASE_PROFILE_REQUIRED');
  const probe=spawnSync(process.execPath,[path.join(__dirname,'expo-release-metadata-readonly.cjs')],{encoding:'utf8',timeout:45000,maxBuffer:65536,windowsHide:true});
  check(probe.status===0,'FRESH_ACCOUNT_SIGNER_ALLOWANCE_PROBE_REQUIRED');
  const metadata=JSON.parse(probe.stdout.trim());
  check(metadata.status==='EXPO_PROJECT_AND_SIGNER_METADATA_PASS_NO_BUILD'&&metadata.signer_matches_preserved_apk===true
    &&metadata.project_id===scope.project_id&&metadata.internal_distribution_privacy==='PUBLIC'
    &&metadata.latest_official_version?.buildVersion==='10','EXISTING_PROJECT_SIGNER_AND_VERSION_REQUIRED');
  check(metadata.build_allowance?.subscription==='Free','FREE_SUBSCRIPTION_REQUIRED_NO_PAID_FALLBACK');
  const metric=metadata.build_allowance.plan_metrics.find(x=>x.serviceMetric==='BUILDS'&&x.platformBreakdown?.android);
  const allowance=metric?.platformBreakdown?.android;
  check(Number.isInteger(allowance?.value)&&Number.isInteger(allowance?.limit)&&allowance.value<allowance.limit,'FREE_ANDROID_ALLOWANCE_REQUIRED_NO_PURCHASE');
  check(Array.isArray(metadata.recent_android_builds)&&metadata.recent_android_builds.every(x=>['FINISHED','ERRORED','CANCELED'].includes(x.status)),
    'EXISTING_ANDROID_BUILD_ACTIVE_STOP_NO_DUPLICATE');
  save('PREBUILD-REMOTE-METADATA.json',metadata);
  const args=[cli,'build','--platform','android','--profile','consolidated-release','--non-interactive','--freeze-credentials','--no-wait','--json'];
  save('BUILD-ATTEMPT.json',{status:'ONE_CANDIDATE_BUILD_SUBMISSION_ATTEMPT',source_inventory_sha256:hash(fs.readFileSync(path.join(root,'SOURCE-INVENTORY.json'))),
    public_build_binding_sha256:inventory.public_build_binding_sha256,account:'ianjames123',project_id:scope.project_id,android_package:scope.android_package,
    version_code:11,existing_signer_sha256:scope.signer_sha256,free_android_allowance_before:allowance,arguments:args.slice(1),automatic_retry:false,
    authorization_basis:scope.authorization_basis,production_deployment:false,created_at:new Date().toISOString()});
  const env={...process.env,...profile.env,EAS_NO_VCS:'1',EAS_PROJECT_ROOT:source,EAS_BUILD_PROFILE:'consolidated-release',EXPO_NO_DOTENV:'1',EXPO_NO_TELEMETRY:'1',EAS_NO_UPDATE_CHECK:'1'};
  for(const key of ['OROCONNECT_KYC_DEVELOPMENT_BUILD','EXPO_PUBLIC_UNIFIED_LAB','EXPO_PUBLIC_GENUINE_DEVELOPMENT','OROCONNECT_LOCAL_CAPTURE_BUILD'])delete env[key];
  const result=spawnSync(process.execPath,args,{cwd:source,env,encoding:'utf8',timeout:300000,maxBuffer:1048576,windowsHide:true});
  fs.writeFileSync(path.join(root,'EAS-CLI-STDERR.log'),result.stderr||'',{flag:'wx',mode:0o600});
  fs.writeFileSync(path.join(root,'EAS-CLI-STDOUT.json'),result.stdout||'',{flag:'wx',mode:0o600});
  let builds=null;
  try{const parsed=JSON.parse(result.stdout||'null');builds=Array.isArray(parsed)?parsed:parsed?[parsed]:null;}catch(_){ }
  const safe={status:result.status===0&&builds?.length===1?'BUILD_SUBMITTED_NOT_YET_COMPLETED':'SUBMISSION_UNCONFIRMED_PRESERVE_NO_RETRY',
    exit_code:result.status,process_error:result.error?.code||null,automatic_retry:false,
    builds:builds?.map(x=>({id:x.id,status:x.status,platform:x.platform,app_identifier:x.appIdentifier,version:x.appBuildVersion}))||[],
    stderr_saved_privately:true,source_transfer_outcome:result.status===0?'EAS_SUBMISSION_RETURNED_SUCCESS':'UNCONFIRMED_READ_ONLY_RECONCILIATION_REQUIRED',
    production_changed:false,source_inventory_sha256:hash(fs.readFileSync(path.join(root,'SOURCE-INVENTORY.json')))};
  save('BUILD-SUBMISSION.json',safe);console.log(JSON.stringify(safe));
  if(safe.status!=='BUILD_SUBMITTED_NOT_YET_COMPLETED')process.exitCode=1;
}
try{main();}catch(error){
  const code=/^[A-Z][A-Z0-9_]{1,100}$/.test(error?.message||'')?error.message:'BUILD_PREPARATION_UNCONFIRMED';
  console.log(JSON.stringify({status:'STOP_PRESERVE_NO_AUTOMATIC_RETRY',code}));process.exitCode=1;
}
