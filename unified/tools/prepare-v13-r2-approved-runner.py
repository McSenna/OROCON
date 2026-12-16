"""Prepare an unexecuted runner that requires a fresh explicit manifest argument."""
from pathlib import Path,PurePosixPath
import hashlib,json,tarfile
B=Path(__file__).resolve().parents[1];OLD=B/'releases/android-v13-20261210-r1';R=B/'releases/android-v13-20261210-r2';S=R/'source'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest();read=lambda p:json.loads(p.read_bytes())
pin='3ee0c19b7ff8ef88c476ed56f022c805a290f3782367695f1471e4340d955527'
assert sha(R/'REVIEW-SHA256SUMS.txt')==pin
for line in(R/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 digest,name=line.split('  ',1);p=PurePosixPath(name);assert not p.is_absolute()and'..'not in p.parts
 assert not(R/name).is_symlink()and sha(R/name)==digest
inv=read(R/'SOURCE-INVENTORY.json');assert inv['files']==232
for v in inv['inventory']:assert not(S/v['path']).is_symlink()and sha(S/v['path'])==v['sha256']
assert sha(R/'BUILD-SCOPE.json')==inv['public_build_binding_sha256']
for p in read(R/'BUILD-SCOPE.json')['evidence'].values():assert sha(B/p['path'])==p['sha256']
for v in read(R/'RELEASE-EXPORT-INTEGRITY.json')['files']:assert sha(S/'.build-private/v13-release-export-r2'/v['path'])==v['sha256']
assert sha(R/'PUBLIC-SOURCE.tar')==read(R/'PUBLIC-ARCHIVE-INTEGRITY.json')['sha256']
with tarfile.open(R/'PUBLIC-SOURCE.tar')as t:
 assert len(t.getmembers())==232
 for m,v in zip(t.getmembers(),inv['inventory']):assert m.isfile()and m.name==v['path']and hashlib.sha256(t.extractfile(m).read()).hexdigest()==v['sha256']
assert sha(OLD/'REVIEW-SHA256SUMS.txt')=='4ae4f7bee156734ec582ee22e8c4c0efa86f27098413a4d8bc5972b28d8292e0'
assert not any((R/n).exists()for n in ['BUILD-ATTEMPT.json','BUILD-SUBMISSION.json','OWNER-ONE-BUILD-AUTHORIZATION.json'])
raw=(B/'tools/submit-authorized-android-v13.py').read_text(encoding='utf-8').replace('android-v13-20261210-r1','android-v13-20261210-r2').replace('4ae4f7bee156734ec582ee22e8c4c0efa86f27098413a4d8bc5972b28d8292e0',pin).replace('c7bb175950bd00782cd6f142bb409875e364e40c778c2c3e8344346c048c2cf7',sha(R/'start-build.cjs'))
raw=raw.replace('import ast,ctypes,hashlib,json,os,subprocess,time','import ast,ctypes,hashlib,json,os,subprocess,sys,time')
needle='sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()'
assert needle in raw
raw=raw.replace(needle,"assert sys.argv[1:]==['--approved-review-sha256',REVIEW],'FRESH_OWNER_EXPLICIT_R2_MANIFEST_APPROVAL_REQUIRED_NO_ACTION'\n"+needle)
dest=B/'tools/submit-authorized-android-v13-r2.py'
with dest.open('x',encoding='utf-8')as f:f.write(raw)
result={'status':'R2_SEALED_REVIEW_SOURCE_ARCHIVE_EXPORT_PROOFS_RECHECK_PASS_RUNNER_UNEXECUTED','review_sha256':pin,'runner_sha256':sha(dest),'source_files':232,'new_eas_builds':0,'production_changed':False,'fresh_explicit_owner_approval_required':True}
with(R/'INDEPENDENT-FINAL-READBACK.json').open('x',encoding='utf-8')as f:json.dump(result,f,indent=2)
print(json.dumps(result))
