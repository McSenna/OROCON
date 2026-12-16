"""Preserve stopped r2; prepare a tooling-only successor. Never invokes EAS."""
from pathlib import Path
import hashlib,json,shutil
B=Path(__file__).resolve().parents[2]
old=B/'releases/android-final-v15-20261211-r2'
new=B/'releases/android-final-v15-20261211-r3'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(old/'REVIEW-SHA256SUMS.txt')=='5b63fe8e38f372128f7932af3613c90f27acd409c91d69d26751e56dd39c2ae0'
assert not any((old/n).exists()for n in ('BUILD-ATTEMPT.json','BUILD-SUBMISSION.json','PREBUILD-REMOTE-METADATA.json','EAS-CLI-STDOUT.json','EAS-CLI-STDERR.log')),'RECONCILE_POSSIBLE_CLOUD_ATTEMPT_FIRST'
assert (old/'SUBMISSION-OPERATOR.log').read_text().strip()=='{"status":"STOP_PRESERVE_NO_AUTOMATIC_RETRY","code":"REVIEW_MEMBER_PATH_REQUIRED"}'
assert not new.exists(),'PRESERVE_CORRECTION_PACKET'
members=[]
for line in (old/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
    digest,name=line.split('  ',1)
    p=old/name
    assert p.is_file()and not p.is_symlink()and sha(p)==digest
    if name=='OPERATOR-GUARD-TEST.json':continue
    q=new/name;q.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,q);members.append(name)
operator=new/'start-build.cjs'
s=operator.read_text()
before='([A-Za-z0-9_.\\/-]+)'
after='([A-Za-z0-9_.@\\/-]+)'
assert s.count(before)==1
operator.write_text(s.replace(before,after),encoding='utf-8',newline='\n')
notes=new/'REVIEW-NOTES.txt'
notes.write_text(notes.read_text()+'''\nTOOLING-ONLY R3 CORRECTION / NO SOURCE OR NATIVE CHANGE
R2 stopped locally before remote metadata or EAS invocation because the member
validator omitted @, used by two existing React logo scale assets. R2 and its
attempt records remain intact. R3 adds only @ to the filename whitelist;relative
path/traversal and symlink/hash checks remain. No build allowance was consumed.
The operator is now tested against the complete real manifest member set rather
than four selected metadata files. Browser acceptance r3 passed at1440/390 with
all remote requests intercepted;not real backend or native registration proof.
The240 public source files and uploaded tar are byte-identical to R2 and frozen
v15. Continue the existing unconsumed ONE official build authorization only after
fresh remote signer,Free quota,version and active-build guards. No automatic EAS
retry,production operation,SMS,email or publication is permitted.
''',encoding='utf-8',newline='\n')
(new/'REVIEW-TEST-MEMBERS.json').write_text(json.dumps(sorted(members),indent=2)+'\n')
test=(B/'tools/final-release-20261211/test-final-v15-operator.cjs').read_text()
test=test.replace('android-final-v15-20261211-r2','android-final-v15-20261211-r3')
test=test.replace("const checks=[];","const checks=[];\nconst files=JSON.parse(fs.readFileSync(path.join(R,'REVIEW-TEST-MEMBERS.json')));\nassert.equal(files.filter(n=>n.startsWith('source/')).length,240);\nassert(files.includes('source/assets/images/react-logo@2x.png')&&files.includes('source/assets/images/react-logo@3x.png'));\nconst manifestFor=virtual=>Buffer.from(files.map(n=>hash(virtual.get(path.join(R,n))||fs.readFileSync(path.join(R,n)))+'  '+n+'\\n').join(''));\nconst setManifest=(c,b)=>{c.virtual.set(path.join(R,'REVIEW-SHA256SUMS.txt'),b);c.approval[1]=hash(b);};")
test=test.replace("async function scenario(name,change,expected){","async function scenario(name,change,expected,expectedCode){")
first=" const files=['BUILD-SCOPE.json','SOURCE-INVENTORY.json','PREBUILD-SOURCE-CHECKS.json','AVAILABLE-PREBUILD-ACCEPTANCE.json'];\n const manifest=Buffer.from(files.map(n=>hash(virtual.get(path.join(R,n))||fs.readFileSync(path.join(R,n)))+'  '+n+'\\n').join(''));"
assert first in test;test=test.replace(first," const manifest=manifestFor(virtual);")
test=test.replace("lstatSync:n=>virtual.has(String(n))?", "lstatSync:n=>String(n)===context.symlinkPath?{isSymbolicLink:()=>true}:virtual.has(String(n))?")
test=test.replace(" else assert.equal(logs[0].status,'STOP_PRESERVE_NO_AUTOMATIC_RETRY');"," else assert.equal(logs[0].status,'STOP_PRESERVE_NO_AUTOMATIC_RETRY');\n if(expectedCode)assert.equal(logs[0].code,expectedCode,name);")
oldcase="const files=['BUILD-SCOPE.json','SOURCE-INVENTORY.json','PREBUILD-SOURCE-CHECKS.json','AVAILABLE-PREBUILD-ACCEPTANCE.json'];const manifest=Buffer.from(files.map(n=>hash(c.virtual.get(path.join(R,n))||fs.readFileSync(path.join(R,n)))+'  '+n+'\\n').join(''));c.virtual.set(path.join(R,'REVIEW-SHA256SUMS.txt'),manifest);c.approval[1]=hash(manifest);"
assert oldcase in test;test=test.replace(oldcase,"setManifest(c,manifestFor(c.virtual));")
extra=''' await scenario('complete actual 240-file manifest accepts both @ scale assets',()=>{},1);
 for(const bad of ['../outside','source/../outside','C:/outside','/outside','source\\\\outside','source/asset space.png','source/asset;command']){
  await scenario('unsafe member rejected: '+bad,c=>setManifest(c,Buffer.from('0'.repeat(64)+'  '+bad+'\\n')),0,'REVIEW_MEMBER_PATH_REQUIRED');
 }
 await scenario('manifest member symlink rejected',c=>c.symlinkPath=path.join(R,'source/assets/images/react-logo@2x.png'),0,'REVIEW_MEMBER_CHANGED_STOP');
'''
needle=" const result={status:'PASS',checks,actual_eas_builds:0,real_network_requests:0,receipt_writes:'IN_MEMORY_ONLY',simulated_success_is_not_build_acceptance:true,production_changed:false};"
assert needle in test
test=test.replace(needle,extra+needle.replace("checks,actual_eas", "checks,complete_manifest_source_files:240,complete_manifest_members:files.length,real_scaled_asset_paths_checked:true,actual_eas"))
test=test.replace('real-v12-operator-inert-boundaries','real-v15-r3-operator-full-manifest-inert-boundaries')
out=B/'tools/final-release-20261211/test-final-v15-operator-r3.cjs'
assert not out.exists();out.write_text(test,encoding='utf-8',newline='\n')
inv=json.loads((old/'SOURCE-INVENTORY.json').read_bytes())
assert len(inv['inventory'])==240
for row in inv['inventory']:assert sha(new/'source'/row['path'])==row['sha256']
assert sha(new/'PUBLIC-SOURCE.tar')==sha(old/'PUBLIC-SOURCE.tar')
print(json.dumps({'status':'TOOLING_CORRECTION_PREPARED_NOT_SEALED','source_files_unchanged':240,'public_archive_unchanged':True,'old_attempts_preserved':True,'eas_calls':0,'production_changed':False}))
