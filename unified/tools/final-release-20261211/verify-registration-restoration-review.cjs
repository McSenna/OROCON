'use strict';
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const revision=process.argv[2]??'r1';if(!['r1','r2'].includes(revision))throw Error('NAMED_REVIEW_REQUIRED');
const B=path.resolve(__dirname,'../..'),M=path.join(B,'mobile'),R=path.join(B,'releases/registration-restoration-review-20261211-'+revision);
const sha=p=>crypto.createHash('sha256').update(fs.readFileSync(p)).digest('hex');
const need=(x,c)=>{if(!x)throw Error(c);};
need(sha(path.join(R,'REVIEW-SHA256SUMS.txt'))===({r1:'942c59af14af6b0f8796736656b703a9425d2f484498ef0521607b9c8c26205f',r2:'062eacb0cbbd72e9eb05195508b87902f80d1468f014a67b99e3ec717d93515f'})[revision],'SEALED_REVIEW_MANIFEST_REQUIRED');
const manifest=fs.readFileSync(path.join(R,'REVIEW-SHA256SUMS.txt'),'utf8').trim().split('\n');
for(const row of manifest){const m=row.match(/^([a-f0-9]{64})  (.+)$/);need(!!m&&!m[2].includes('..')&&!path.isAbsolute(m[2]),'PUBLIC_REVIEW_PATH_REQUIRED');need(sha(path.join(R,m[2]))===m[1],'PUBLIC_REVIEW_HASH_REQUIRED');}
const ignore=require(path.join(M,'node_modules/ignore'))().add(fs.readFileSync(path.join(R,'source/.easignore'),'utf8'));
const files=JSON.parse(fs.readFileSync(path.join(R,'SOURCE-INVENTORY.json'))).inventory;
const excluded=files.filter(v=>ignore.ignores(v.path)).map(v=>v.path);
if(excluded.length)console.log(JSON.stringify({status:'PUBLIC_SOURCE_ALLOWLIST_DIAGNOSTIC_ONLY',excluded_reviewed_source_paths:excluded,production_changed:false}));
need(excluded.length===0,'ALL_244_REVIEWED_SOURCE_MEMBERS_MUST_BE_INCLUDED');
need(['.env','node_modules/private.js','tests/fictional-private.json','src/features/registrationIntake/original/UNREVIEWED.ts'].every(n=>ignore.ignores(n)),'PRIVATE_UNREVIEWED_EXAMPLES_MUST_BE_EXCLUDED');
const scope=JSON.parse(fs.readFileSync(path.join(R,'REVIEW-SCOPE.json')));need(scope.new_cloud_build_authorized===false&&scope.new_cloud_build_submitted===false&&scope.production_changed===false,'SOURCE_REVIEW_ONLY_REQUIRED');
const result={status:'RESTORED_REGISTRATION_PUBLIC_REVIEW_INTEGRITY_PASS',review_members:manifest.length,source_members:files.length,excluded_source_members:excluded,private_and_unreviewed_examples_excluded:true,archive_sha256:scope.source_archive_sha256,new_builds:0,production_changed:false};
const out=path.join(B,'docs/verification/registration-restoration-review-integrity-20261211-'+revision+'.json');need(!fs.existsSync(out),'PRESERVE_RECEIPT');fs.writeFileSync(out,JSON.stringify(result,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(result));
