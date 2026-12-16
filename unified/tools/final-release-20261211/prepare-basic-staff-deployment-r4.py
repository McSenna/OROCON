"""Review revision for two affected backend files; never deploys or reads secrets."""
from pathlib import Path
import hashlib,io,json,shutil,tarfile
B=Path(__file__).resolve().parents[2];P=B/'releases/official-coordinated-deployment-20261211-r3';R=B/'releases/official-coordinated-deployment-20261211-r4'
assert not R.exists(),'PRESERVE_CORRECTED_BACKEND_REVIEW'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(P/'REVIEW-SHA256SUMS.txt')=='14ddbe0eea116e160556722204db127e0be1eab6bd944a44a707ab8bca328c18'
proof=json.loads((B/'docs/verification/basic-staff-scope-correction-20261211-r1/RESULT.json').read_bytes());assert proof['status']=='PASS'
changed=['backend/services/OfficialStaffCompatibility.php','backend/services/BasicRegistrationProductionPolicy.php']
inventory=json.loads((P/'PAYLOAD-INVENTORY.json').read_bytes())['inventory'];assert len(inventory)==666
for name in changed:assert proof['source_sha256'][name]==sha(B/name)
R.mkdir()
for row in inventory:
 name=row['path'];old=P/'payload'/name;assert old.is_file()and sha(old)==row['sha256'],'PRIOR_HELD_PAYLOAD_CHANGED'
 p=R/'payload'/name;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/name if name in changed else old,p)
 if name in changed:row.update(bytes=p.stat().st_size,sha256=sha(p),provenance='affected-tested-admitted-basic-scope-preserved-staff-compatibility')
inventory.sort(key=lambda v:v['path'])
(R/'PAYLOAD-INVENTORY.json').write_text(json.dumps({'schema':'oroconnect.production-payload.v1','files':len(inventory),'inventory':inventory},indent=2)+'\n',encoding='utf-8',newline='\n')
with tarfile.open(R/'PRODUCTION-PAYLOAD.tar','x',format=tarfile.USTAR_FORMAT)as archive:
 for row in inventory:
  info=tarfile.TarInfo(row['path']);info.size=row['bytes'];info.mode=0o444;info.uid=info.gid=info.mtime=0
  archive.addfile(info,io.BytesIO((R/'payload'/row['path']).read_bytes()))
plan=json.loads((P/'DEPLOYMENT-PLAN.json').read_bytes());plan.update(payload_sha256=sha(R/'PRODUCTION-PAYLOAD.tar'),previous_payload_preserved=P.relative_to(B).as_posix(),previous_review_manifest_sha256=sha(P/'REVIEW-SHA256SUMS.txt'),changed_runtime_members=changed,
 preserved_staff_scope_correction='Retain existing exact administrator compatibility only under admitted core/basic release;no identity reviewer or financial authority added.',sms_worker_enabled=False,registration_enabled=False)
(R/'DEPLOYMENT-PLAN.json').write_text(json.dumps(plan,indent=2)+'\n',encoding='utf-8',newline='\n')
for name in ['DEPENDENCIES.json','REVIEW-ONLY-ADDITIVE-PDF.sql','INSTITUTIONAL-DECISIONS.txt']:
 shutil.copyfile(P/name,R/name)
shutil.copyfile(B/'docs/OFFICIAL-COORDINATED-CUTOVER-RUNBOOK-20261211.txt',R/'CUTOVER-RUNBOOK.txt')
apk=json.loads((B/'releases/android-final-v16-20261211-r2/OWNER-PHONE-TEST-DOWNLOAD.json').read_bytes())
(R/'MOBILE-CANDIDATE-REFERENCE.json').write_text(json.dumps({'status':'RETAIN_EXISTING_SIGNED_V16_NO_REBUILD','build_id':apk['build_id'],'version_code':16,'apk_sha256':apk['sha256'],'signer_sha256':apk['signer_sha256'],'package':apk['package'],'physical_basic_registration':'PENDING_SERVER_ADMISSION'},indent=2)+'\n',encoding='utf-8')
notes=(P/'REVIEW-NOTES.txt').read_text()+'''
CURRENT R4 CORRECTION - NO PRODUCTION EXECUTION
Two runtime members change: OfficialStaffCompatibility.php now recognizes an
admitted basic scope through the same private-release verifier; the basic policy
allows only absent/empty or the existing exact id1/unverified compatibility map.
This preserves existing services on scope transition without changing account
statuses, granting identity-review permission or bypassing financial guards.
Five affected inert/SQLite suites pass. No native/private production proof is
inferred. No app build, schema/fee/policy change, SMS, email or deployment occurs.
All other664 payload members retain the previous exact bytes. Tests remain
outside production. Existing signed code16 is referenced without rebuilding.
'''
(R/'REVIEW-NOTES.txt').write_text(notes,encoding='utf-8',newline='\n')
(R/'CORRECTION-EVIDENCE.json').write_text(json.dumps(proof,indent=2)+'\n',encoding='utf-8')
rows=[]
for p in sorted(R.rglob('*')):
 if p.is_file():rows.append(sha(p)+'  '+p.relative_to(R).as_posix()+'\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(rows),encoding='utf-8',newline='\n')
out={'status':'CORRECTED_BASIC_STAFF_BACKEND_REVIEW_PREPARED_NOT_DEPLOYED','packet':R.relative_to(B).as_posix(),'manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'payload_sha256':sha(R/'PRODUCTION-PAYLOAD.tar'),'files':666,'changed_members':changed,'unchanged_payload_members':664,'signed_v16_unchanged':True,'production_changed':False,'registration_enabled':False,'sms_sent':0}
(B/'docs/verification/basic-staff-backend-review-20261211-r4.json').write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8');print(json.dumps(out))
