"""Preserve first review and freeze the confirmed permission-unmount correction."""
from pathlib import Path
import hashlib,io,json,subprocess,tarfile
B=Path(__file__).resolve().parents[2];P=B/'releases/android-final-v17-20261211-r1';R=B/'releases/android-final-v17-20261211-r2'
read=lambda p:json.loads(p.read_bytes())
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
enc=lambda v:(json.dumps(v,indent=2)+'\n').encode()
assert not R.exists(),'PRESERVE_CORRECTED_CANDIDATE'
for name in ['TYPES-R2-RESOURCE.json','PREFLIGHT-R4-RESOURCE.json']:assert read(P/name)['status']=='PASS'
replaced={'src/features/registrationIntake/CaptureDraftProvider.tsx','src/features/module01aIntegration/CapturedRegistrationScreen.tsx'}
old=read(P/'SOURCE-INVENTORY.json');inputs={}
for row in old['inventory']:
 name=row['path'];assert sha(P/'source'/name)==row['sha256']
 inputs[name]=(B/'mobile'/name).read_bytes()if name in replaced else(P/'source'/name).read_bytes()
 if name in replaced:assert hashlib.sha256(inputs[name]).hexdigest()!=row['sha256']
scope=read(P/'BUILD-SCOPE.json');scope.update(previous_review_candidate='releases/android-final-v17-20261211-r1',
 permission_correction='Keep the live controller mounted during the explicit bounded Android permission activity only; no background upload authority',
 status='REVIEW_CANDIDATE_CHECKS_PENDING_NO_CLOUD_SUBMISSION')
R.mkdir();(R/'BUILD-SCOPE.json').write_bytes(enc(scope));binding=sha(R/'BUILD-SCOPE.json')
eas=json.loads(inputs['eas.json']);eas['build']['consolidated-release']['env']['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256']=binding;inputs['eas.json']=enc(eas)
rows=[]
for name,raw in sorted(inputs.items()):
 p=R/'source'/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw);rows.append(dict(path=name,bytes=len(raw),sha256=hashlib.sha256(raw).hexdigest()))
(R/'SOURCE-INVENTORY.json').write_bytes(enc(dict(files=len(rows),inventory=rows,public_build_binding_sha256=binding,source_uploaded=False,build_started=False)))
(R/'SOURCE-SHA256SUMS.txt').write_text(''.join(r['sha256']+'  '+r['path']+'\n'for r in rows),encoding='ascii')
with tarfile.open(R/'PUBLIC-SOURCE.tar','x',format=tarfile.USTAR_FORMAT)as archive:
 for row in rows:
  info=tarfile.TarInfo(row['path']);info.size=row['bytes'];info.mode=0o755 if row['path']=='android/gradlew'else 0o644;info.uid=info.gid=info.mtime=0;archive.addfile(info,io.BytesIO(inputs[row['path']]))
with tarfile.open(R/'PUBLIC-SOURCE.tar')as archive:
 assert len(archive.getmembers())==245
 for member,row in zip(archive.getmembers(),rows):assert member.name==row['path']and member.isfile()and hashlib.sha256(archive.extractfile(member).read()).hexdigest()==row['sha256']
(R/'PUBLIC-ARCHIVE-INTEGRITY.json').write_bytes(enc(dict(status='PASS',files=245,sha256=sha(R/'PUBLIC-SOURCE.tar'),source_uploaded=False,build_started=False,credentials_included=False)))
for name in['V16-TO-V17-DELTA.json','REVIEW-NOTES.txt']:(R/name).write_bytes((P/name).read_bytes())
link=subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(R/'source/node_modules'),str(B/'mobile/node_modules')],capture_output=True);assert link.returncode==0
for old,new in [('check-android-v17-candidate.cjs','check-android-v17-candidate-r2.cjs'),('run-android-v17-check.py','run-android-v17-check-r2.py')]:
 text=(B/'tools'/old).read_text().replace('android-final-v17-20261211-r1','android-final-v17-20261211-r2')
 if old.endswith('.py'):text=text.replace('check-android-v17-candidate.cjs','check-android-v17-candidate-r2.cjs')
 out=B/'tools'/new;assert not out.exists();out.write_text(text,encoding='utf-8')
print(json.dumps(dict(status='CODE17_PERMISSION_CORRECTION_FROZEN_NO_BUILD',files=245,archive_sha256=sha(R/'PUBLIC-SOURCE.tar'),build_submitted=False,production_changed=False)))
