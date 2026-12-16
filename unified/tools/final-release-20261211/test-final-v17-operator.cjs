'use strict';
// Execute the real operator with in-memory receipts and inert child processes.
// The simulated successful submission NEVER invokes EAS or sends network traffic.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const B=path.resolve(__dirname,'../..'),R=path.join(B,'releases/android-final-v17-20261211-r2');
const hash=b=>crypto.createHash('sha256').update(b).digest('hex');
const inventory=JSON.parse(fs.readFileSync(path.join(R,'SOURCE-INVENTORY.json')));
const oldAccepted={status:'AVAILABLE_V15_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING',tested_candidate_inventory_sha256:hash(fs.readFileSync(path.join(R,'SOURCE-INVENTORY.json'))),actual_mobile_document_checks:20,actual_photo_upload_http:true,mobile_tests:525,native_cookie_negative_control:true,resolved_release_graph_checked:true,actual_php_session_checks:10,network_dex_no_legacy_util:true,actual_agp_resource_merge_negative_and_positive:true};
const accepted=JSON.parse(fs.readFileSync(path.join(R,'AVAILABLE-PREBUILD-ACCEPTANCE.json')));
const checks=[];
const files=JSON.parse(fs.readFileSync(path.join(R,'REVIEW-TEST-MEMBERS.json')));
assert.equal(files.filter(n=>n.startsWith('source/')).length,245);
assert(files.includes('source/assets/images/react-logo@2x.png')&&files.includes('source/assets/images/react-logo@3x.png'));
const manifestFor=virtual=>Buffer.from(files.map(n=>hash(virtual.get(path.join(R,n))||fs.readFileSync(path.join(R,n)))+'  '+n+'\n').join(''));
const setManifest=(c,b)=>{c.virtual.set(path.join(R,'REVIEW-SHA256SUMS.txt'),b);c.approval[1]=hash(b);const p=path.join(R,'OWNER-V17-ONE-BUILD-AUTHORIZATION.json');if(c.virtual.has(p)){const a=JSON.parse(c.virtual.get(p));a.approved_review_sha256=hash(b);c.virtual.set(p,Buffer.from(JSON.stringify(a)));}};
async function scenario(name,change,expected,expectedCode){
 const virtual=new Map(),writes=[],spawns=[],logs=[];let childBuilds=0;
 const put=(n,v)=>virtual.set(path.join(R,n),Buffer.from(JSON.stringify(v)));
 put('AVAILABLE-PREBUILD-ACCEPTANCE.json',accepted);
 const manifest=manifestFor(virtual);
 virtual.set(path.join(R,'REVIEW-SHA256SUMS.txt'),manifest);
 const fingerprint='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b';
 const metadata={status:'EXPO_PROJECT_AND_SIGNER_METADATA_PASS_NO_BUILD',signer_matches_preserved_apk:true,project_id:'611892ec-c705-455a-99dd-8983f07c95ae',internal_distribution_privacy:'PUBLIC',latest_official_version:{buildVersion:'10'},recent_android_builds:[{status:'FINISHED',appIdentifier:'com.oroconnect.mobile',appBuildVersion:'11'},{status:'CANCELED',appIdentifier:'old-invalid-conditional',appBuildVersion:'old-invalid-conditional'}],build_allowance:{subscription:'Free',plan_metrics:[{serviceMetric:'BUILDS',platformBreakdown:{android:{value:4,limit:15}}}]}};
 put('OWNER-V17-ONE-BUILD-AUTHORIZATION.json',{one_build:true,version_code:17,approved_review_sha256:hash(manifest),free_only:true,automatic_retry:false,production_changes:false,publication:false});
 const context={virtual,metadata,approval:['--approved-review-sha256',hash(manifest)]};change(context);
 const fakeFs={...fs,readFileSync:(n,...args)=>{const value=virtual.get(String(n));return value?(args[0]?value.toString(args[0]):value):fs.readFileSync(n,...args);},existsSync:n=>virtual.has(String(n))||fs.existsSync(n),lstatSync:n=>String(n)===context.symlinkPath?{isSymbolicLink:()=>true}:virtual.has(String(n))?{isSymbolicLink:()=>false}:fs.lstatSync(n),writeFileSync:(n,v,o)=>{assert.equal(o.flag,'wx');assert.equal(virtual.has(String(n)),false);virtual.set(String(n),Buffer.from(v));writes.push(path.basename(n));}};
 const fakeSpawn=(_exe,args)=>{
  spawns.push(args);
  if(args[1]==='config')return{status:0,stdout:JSON.stringify({android:{package:'com.oroconnect.mobile',versionCode:17},extra:{eas:{projectId:metadata.project_id},apiBase:'https://oroconnect.tech/api/index.php'}})};
  if(args[0]===path.join(R,'remote-metadata.cjs'))return{status:0,stdout:JSON.stringify(metadata)};
  assert.equal(args[1],'build');assert.equal(args.includes('--freeze-credentials'),true);assert.equal(args.includes('--non-interactive'),true);
  assert.equal(virtual.has(path.join(R,'BUILD-ATTEMPT.json')),true,'attempt must persist before EAS submission boundary');
  childBuilds++;return{status:0,stdout:JSON.stringify([{id:'FICTIONAL-NO-CLOUD-BUILD',status:'NEW',platform:'ANDROID',appIdentifier:'com.oroconnect.mobile',appBuildVersion:'17'}]),stderr:''};
 };
 const processFake={argv:['node','start-build.cjs',...context.approval],env:{},execPath:process.execPath,exitCode:0};
 const src=fs.readFileSync(path.join(R,'start-build.cjs'),'utf8');
 const sandbox={__dirname:R,process:processFake,console:{log:s=>logs.push(JSON.parse(s))},require:n=>n==='node:fs'?fakeFs:n==='node:child_process'?{spawnSync:fakeSpawn}:require(n)};
 vm.runInNewContext(src,sandbox,{filename:'real-v17-r1-operator-full-manifest-inert-boundaries'});
 for(let n=0;n<300&&!logs.length;n++)await new Promise(r=>setTimeout(r,10));
 assert.equal(logs.length,1,name);assert.equal(childBuilds,expected,name);
 if(expected)assert.equal(logs[0].status,'BUILD_SUBMITTED_NOT_YET_COMPLETED');
 else assert.equal(logs[0].status,'STOP_PRESERVE_NO_AUTOMATIC_RETRY');
 if(expectedCode)assert.equal(logs[0].code,expectedCode,name);
 checks.push({name,pass:true,simulated_submission_boundaries:childBuilds,actual_cloud_builds:0});
}
async function main(){
 await scenario('missing explicit authorization stops',c=>c.approval=[],0);
 await scenario('missing separate v17 authorization stops',c=>c.virtual.delete(path.join(R,'OWNER-V17-ONE-BUILD-AUTHORIZATION.json')),0,'SEPARATE_OWNER_V17_ONE_BUILD_AUTHORIZATION_REQUIRED');
 await scenario('consumed v15 approval cannot authorize v17',c=>{const p=path.join(R,'OWNER-V17-ONE-BUILD-AUTHORIZATION.json');const a=JSON.parse(c.virtual.get(p));a.version_code=15;c.virtual.set(p,Buffer.from(JSON.stringify(a)));},0,'SEPARATE_EXACT_OWNER_V17_AUTHORIZATION_REQUIRED');
 await scenario('approval for another manifest cannot authorize v17',c=>{const p=path.join(R,'OWNER-V17-ONE-BUILD-AUTHORIZATION.json');const a=JSON.parse(c.virtual.get(p));a.approved_review_sha256='0'.repeat(64);c.virtual.set(p,Buffer.from(JSON.stringify(a)));},0,'SEPARATE_EXACT_OWNER_V17_AUTHORIZATION_REQUIRED');
 await scenario('accepted installed v15 permits separately authorized v17',c=>{c.metadata.latest_official_version.buildVersion='15';c.metadata.recent_android_builds[0].appBuildVersion='15';},1);
 await scenario('incorrect manifest approval stops',c=>c.approval[1]='0'.repeat(64),0);
 await scenario('existing attempt blocks retry',c=>c.virtual.set(path.join(R,'BUILD-ATTEMPT.json'),Buffer.from('{}')),0);
 await scenario('changed source stops',c=>c.virtual.set(path.join(R,'source',inventory.inventory[0].path),Buffer.from('changed')),0);
 await scenario('wrong signer admission stops',c=>c.metadata.signer_matches_preserved_apk=false,0);
 await scenario('paid plan stops',c=>c.metadata.build_allowance.subscription='Production',0);
 await scenario('free allowance exhausted stops',c=>c.metadata.build_allowance.plan_metrics[0].platformBreakdown.android.value=15,0);
 await scenario('active build stops',c=>c.metadata.recent_android_builds[0].status='IN_PROGRESS',0);
 await scenario('existing version13 stops duplicate',c=>c.metadata.recent_android_builds[0].appBuildVersion='17',0);
 await scenario('missing native cookie regression proof stops',c=>{const a={...accepted,native_cookie_negative_control:false};c.virtual.set(path.join(R,'AVAILABLE-PREBUILD-ACCEPTANCE.json'),Buffer.from(JSON.stringify(a)));setManifest(c,manifestFor(c.virtual));},0);
 await scenario('finished version12 allows separately authorized version13',c=>{c.metadata.latest_official_version.buildVersion='12';c.metadata.recent_android_builds[0].appBuildVersion='12';},1);
 await scenario('completed accepted v13 permits separately authorized v15',c=>{c.metadata.latest_official_version.buildVersion='14';c.metadata.recent_android_builds[0].appBuildVersion='14';},1);
 await scenario('errored v15 still consumes the one attempt',c=>{c.metadata.recent_android_builds.unshift({id:'FICTIONAL-FAILED-14',status:'ERRORED',appIdentifier:'com.oroconnect.mobile',appBuildVersion:'17'});},0);
 await scenario('completed v15 blocks duplicate submission',c=>{c.metadata.recent_android_builds.unshift({id:'FICTIONAL-FINISHED-14',status:'FINISHED',appIdentifier:'com.oroconnect.mobile',appBuildVersion:'17'});},0);
 await scenario('one valid simulated request retains freeze credentials and attempt receipt',()=>{},1);
 await scenario('complete actual 240-file manifest accepts both @ scale assets',()=>{},1);
 for(const bad of ['../outside','source/../outside','C:/outside','/outside','source\\outside','source/asset space.png','source/asset;command']){
  await scenario('unsafe member rejected: '+bad,c=>setManifest(c,Buffer.from('0'.repeat(64)+'  '+bad+'\n')),0,'REVIEW_MEMBER_PATH_REQUIRED');
 }
 await scenario('manifest member symlink rejected',c=>c.symlinkPath=path.join(R,'source/assets/images/react-logo@2x.png'),0,'REVIEW_MEMBER_CHANGED_STOP');
 const result={status:'PASS',checks,complete_manifest_source_files:245,complete_manifest_members:files.length,real_scaled_asset_paths_checked:true,actual_eas_builds:0,real_network_requests:0,receipt_writes:'IN_MEMORY_ONLY',simulated_success_is_not_build_acceptance:true,production_changed:false};
 fs.writeFileSync(path.join(R,'OPERATOR-GUARD-TEST.json'),JSON.stringify(result,null,2)+'\n',{flag:'wx'});
 console.log(JSON.stringify({status:'V15_OPERATOR_NEGATIVE_AND_ONE_ATTEMPT_SIMULATION_PASS',checks:checks.length,actual_eas_builds:0}));
}
main().catch(e=>{console.log(JSON.stringify({status:'OPERATOR_TEST_STOP',message:e.message}));process.exitCode=1;});
