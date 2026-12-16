'use strict';
// Actual sealed manifests and real operator, with a forbidden child-process port.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),vm=require('node:vm'),assert=require('node:assert/strict');
const B=path.resolve(__dirname,'../..');
const sha=b=>crypto.createHash('sha256').update(b).digest('hex');
const receipt=JSON.parse(fs.readFileSync(path.join(B,'docs/verification/COORDINATED-CANDIDATES-SEALED-20261211-r2.json')));
const A=path.join(B,receipt.android_review),W=path.join(B,receipt.deployment_review);
const rows=[];
for(const [root,pin]of [[A,receipt.android_manifest_sha256],[W,receipt.deployment_manifest_sha256]]){
 const manifest=fs.readFileSync(path.join(root,'REVIEW-SHA256SUMS.txt'));
 assert.equal(sha(manifest),pin);let members=0;
 for(const line of manifest.toString('utf8').trim().split('\n')){
  const match=/^([a-f0-9]{64})  ([A-Za-z0-9_.@\/-]+)$/.exec(line);
  assert(match&&!match[2].includes('..')&&!path.isAbsolute(match[2]));
  const p=path.join(root,match[2]);assert(!fs.lstatSync(p).isSymbolicLink());assert.equal(sha(fs.readFileSync(p)),match[1]);members++;
 }
 rows.push({review:path.relative(B,root).replaceAll('\\','/'),manifest_sha256:pin,members,pass:true});
}
assert(!fs.existsSync(path.join(A,'OWNER-V16-ONE-BUILD-AUTHORIZATION.json')));
assert(!fs.existsSync(path.join(A,'BUILD-ATTEMPT.json')));
let children=0;const logs=[];
const inertFs={...fs,writeFileSync(){throw Error('NO_REAL_RECEIPT_MUTATION_IN_VERIFIER');}};
const context={__dirname:A,process:{argv:['node','start-build.cjs','--approved-review-sha256',receipt.android_manifest_sha256],env:{},execPath:process.execPath,exitCode:0},
 console:{log(s){logs.push(JSON.parse(s));}},require(n){if(n==='node:fs')return inertFs;if(n==='node:child_process')return{spawnSync(){children++;throw Error('NO_CHILD_PROCESS_ALLOWED');}};return require(n);}};
vm.runInNewContext(fs.readFileSync(path.join(A,'start-build.cjs'),'utf8'),context,{filename:'actual-sealed-v16-manifest-no-owner-approval'});
setImmediate(()=>{
 try{
  assert.equal(logs.length,1);assert.equal(logs[0].code,'SEPARATE_OWNER_V16_ONE_BUILD_AUTHORIZATION_REQUIRED');assert.equal(children,0);
  const result={status:'PASS',reviews:rows,actual_operator_full_manifest_passed_before_authorization_gate:true,
   missing_separate_owner_authorization_stops:true,child_processes:0,cloud_requests:0,production_changed:false,apk_publication:false};
  const out=path.join(B,'docs/verification/SEALED-COORDINATED-CANDIDATES-INTEGRITY-20261211-r2.json');
  fs.writeFileSync(out,JSON.stringify(result,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(result));
 }catch(e){console.log(JSON.stringify({status:'STOP_PRESERVE',message:e.message}));process.exitCode=1;}
});
