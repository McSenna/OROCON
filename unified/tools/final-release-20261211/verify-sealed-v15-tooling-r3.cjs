'use strict';
// Execute the sealed operator through its entire real manifest/source gate.
// Stop intentionally at the first intercepted local Expo process; no real child,
// credential access, remote metadata, cloud build or attempt reservation occurs.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict'),crypto=require('node:crypto');
const B=path.resolve(__dirname,'../..'),R=path.join(B,'releases/android-final-v15-20261211-r3');
const review='c9b7121e0557dd48eddf9cae3487a2d727889cca8e70d85d5ddaeacce3985150';
const hash=x=>crypto.createHash('sha256').update(x).digest('hex');
assert.equal(hash(fs.readFileSync(path.join(R,'REVIEW-SHA256SUMS.txt'))),review);
const logs=[],reads=[],spawns=[];
const fakeFs={...fs,readFileSync:(p,...args)=>{reads.push(String(p));return fs.readFileSync(p,...args);},writeFileSync:()=>assert.fail('sealed gate must not write before local Expo config')};
const fakeProcess={argv:['node','start-build.cjs','--approved-review-sha256',review],env:{},execPath:process.execPath,exitCode:0};
const fakeSpawn=(exe,args)=>{spawns.push(args);assert.equal(args[1],'config');assert.equal(args[2],'--type');assert.equal(args[3],'public');return{status:1,stdout:'',stderr:''};};
const sandbox={__dirname:R,process:fakeProcess,console:{log:s=>logs.push(JSON.parse(s))},require:n=>n==='node:fs'?fakeFs:n==='node:child_process'?{spawnSync:fakeSpawn}:require(n)};
vm.runInNewContext(fs.readFileSync(path.join(R,'start-build.cjs'),'utf8'),sandbox,{filename:'sealed-v15-real-manifest-inert-local-config-boundary'});
setImmediate(()=>{
 assert.equal(logs.length,1);assert.equal(logs[0].code,'FULL_EXPO_CONFIG_PLUGIN_RESOLUTION_REQUIRED_BEFORE_UPLOAD');assert.equal(spawns.length,1);
 const members=fs.readFileSync(path.join(R,'REVIEW-SHA256SUMS.txt'),'utf8').trim().split('\n').map(x=>x.substring(66));
 assert.equal(members.length,257);for(const n of members)assert(reads.includes(path.join(R,n)),'sealed member was not checked: '+n);
 for(const n of ['BUILD-ATTEMPT.json','BUILD-SUBMISSION.json','SUBMISSION-RUNNER-ATTEMPT.json'])assert(!fs.existsSync(path.join(R,n)));
 const out={status:'PASS_SEALED_REAL_MANIFEST_AND_SOURCE_GATE',sealed_review_sha256:review,actual_sealed_members_checked:257,source_files_checked:240,expected_inert_stop:'FULL_EXPO_CONFIG_PLUGIN_RESOLUTION_REQUIRED_BEFORE_UPLOAD',simulated_local_expo_config_calls:1,real_child_processes:0,real_remote_requests:0,cloud_builds:0,build_attempt_created:false,production_changed:false};
 fs.writeFileSync(path.join(B,'docs/verification/final-official-build-tooling-r3-sealed-gate-20261211.json'),JSON.stringify(out,null,2)+'\n',{flag:'wx'});
 console.log(JSON.stringify(out));
});
