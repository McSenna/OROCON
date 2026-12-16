'use strict';
// Repeat the inert guard scenarios against the FINAL sealed member set, without
// replacing the first receipt or executing a real child process/cloud request.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),crypto=require('node:crypto');
const B=path.resolve(__dirname,'../..'),R=path.join(B,'releases/android-final-v17-20261211-r3');
const out=path.join(B,'docs/verification/sealed-v17-operator-20261211-r2.json');
if(fs.existsSync(out))throw Error('PRESERVE_SEALED_GUARD_VERIFICATION');
const sha=b=>crypto.createHash('sha256').update(b).digest('hex');
const manifest=fs.readFileSync(path.join(R,'REVIEW-SHA256SUMS.txt'));
let members=0,receipt,done=false,failed=false;
for(const line of manifest.toString().trim().split('\n')){
 const m=/^([a-f0-9]{64})  ([A-Za-z0-9_.@/-]+)$/.exec(line);
 if(!m||m[2].includes('..')||path.isAbsolute(m[2]))throw Error('SEALED_MEMBER_PATH_INVALID');
 const p=path.join(R,m[2]);if(fs.lstatSync(p).isSymbolicLink()||sha(fs.readFileSync(p))!==m[1])throw Error('SEALED_MEMBER_CHANGED');members++;
}
const inertFs={...fs,writeFileSync(p,raw,options){
 if(String(p)!==path.join(R,'OPERATOR-GUARD-TEST.json')||options.flag!=='wx')throw Error('UNEXPECTED_INERT_TEST_WRITE');
 receipt=JSON.parse(raw);
}};
const script=path.join(__dirname,'test-final-v17-operator.cjs');
vm.runInNewContext(fs.readFileSync(script,'utf8').replaceAll('android-final-v17-20261211-r2','android-final-v17-20261211-r3'),{__dirname,Buffer,setTimeout,clearTimeout,
 process:{execPath:process.execPath,exitCode:0},console:{log(raw){const value=JSON.parse(raw);if(value.status==='OPERATOR_TEST_STOP')failed=true;else done=true;}},
 require(name){return name==='node:fs'?inertFs:require(name);}}, {filename:script});
(async()=>{
 const deadline=Date.now()+60000;while(!done&&!failed&&Date.now()<deadline)await new Promise(r=>setTimeout(r,100));
 if(!done||failed||receipt?.status!=='PASS'||receipt.checks.length!==28||receipt.actual_eas_builds!==0)throw Error('SEALED_INERT_OPERATOR_SCENARIOS_REQUIRED');
 const value={status:'SEALED_V17_OPERATOR_GUARDS_PASS',manifest_sha256:sha(manifest),sealed_members_verified:members,source_files:receipt.complete_manifest_source_files,
  inert_scenarios:receipt.checks.length,actual_eas_builds:0,real_network_requests:0,prior_receipt_preserved:true,production_changed:false};
 fs.writeFileSync(out,JSON.stringify(value,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(value));
})().catch(e=>{console.log(JSON.stringify({status:'SEALED_GUARD_STOP_PRESERVE',safe_stop:e.message,actual_eas_builds:0}));process.exitCode=1;});
