'use strict';
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const B=path.resolve(__dirname,'../..'),M=path.join(B,'mobile');
const run=process.argv[2];if(!['before','corrected','final','complete'].includes(run))throw Error('NAMED_LOCAL_CHECK_REQUIRED');
const out=path.join(B,'docs/verification/restored-registration-source-allowlist-'+run+'-20261211.json');if(fs.existsSync(out))throw Error('PRESERVE_RECEIPT');
const ignore=require(path.join(M,'node_modules/ignore'))().add(fs.readFileSync(path.join(M,'.easignore'),'utf8'));
const files=['RegistrationAccountScreen.tsx','RegistrationFrame.tsx','accountDraft.ts','registrationStyles.ts'].map(n=>'src/features/registrationIntake/original/'+n);
if(run==='final')files.push('eas-ensure-android-sdk.cjs');
if(run==='complete'){
 files.splice(0,files.length,...JSON.parse(fs.readFileSync(path.join(B,'releases/android-final-v15-20261211-r3/SOURCE-INVENTORY.json'))).inventory.map(r=>r.path),...['RegistrationAccountScreen.tsx','RegistrationFrame.tsx','accountDraft.ts','registrationStyles.ts'].map(n=>'src/features/registrationIntake/original/'+n));
}
const included=files.map(file=>({path:file,exists:fs.existsSync(path.join(M,file)),included:!ignore.ignores(file)}));
const privateExamples=['.env','node_modules/private-test.js','tests/private-fixture.json','build-logs/private.txt','src/features/registrationIntake/original/UNREVIEWED-EXTRA.ts'];
const privateExcluded=privateExamples.every(file=>ignore.ignores(file));
const pass=included.every(v=>v.exists&&v.included)&&privateExcluded;
const result={status:pass?'RESTORED_REGISTRATION_SOURCE_ALLOWLIST_PASS':'RESTORED_REGISTRATION_SOURCE_ALLOWLIST_DEFECT_REPRODUCED',files:included,unreviewed_and_private_examples_excluded:privateExcluded,easignore_sha256:crypto.createHash('sha256').update(fs.readFileSync(path.join(M,'.easignore'))).digest('hex'),eas_calls:0,new_cloud_builds:0,production_changed:false};
fs.writeFileSync(out,JSON.stringify(result,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(result));process.exitCode=pass?0:1;
