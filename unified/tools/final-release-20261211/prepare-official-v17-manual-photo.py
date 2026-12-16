"""Freeze a review-only ordinary-photo candidate; never submits a build."""
from pathlib import Path,PurePosixPath
import hashlib,io,json,subprocess,tarfile
B=Path(__file__).resolve().parents[2];M=B/'mobile';OLD=B/'releases/android-final-v16-20261211-r2';R=B/'releases/android-final-v17-20261211-r1'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
read=lambda p:json.loads(p.read_bytes())
encode=lambda v:(json.dumps(v,indent=2)+'\n').encode()
assert not R.exists(),'PRESERVE_CANDIDATE'
assert sha(OLD/'REVIEW-SHA256SUMS.txt')=='93a15842ea6bbf247e330f2a42008546aab48d520ae50c5c31e61a306c708b6a'
for line in(OLD/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 pin,name=line.split('  ',1);p=OLD/name
 assert p.resolve().is_relative_to(OLD)and p.is_file()and not p.is_symlink()and sha(p)==pin,'PRESERVED_REVIEW_CHANGED'
rows=read(OLD/'SOURCE-INVENTORY.json')['inventory'];assert len(rows)==244
changed={
 'src/features/module01aIntegration/CapturedRegistrationScreen.tsx',
 'src/features/module01aIntegration/IntegrationScreen.tsx',
 'src/features/module01aIntegration/basicCapabilities.ts',
 'src/features/module01aIntegration/client.ts',
 'src/features/registrationIntake/CaptureDraftProvider.tsx',
 'src/features/registrationIntake/captureFiles.ts'}
added='src/features/registrationIntake/original/ManualFacePhoto.tsx'
inputs={}
for row in rows:
 name=row['path'];p=OLD/'source'/name;assert sha(p)==row['sha256']
 if name in changed:
  assert (M/name).is_file()and sha(M/name)!=row['sha256'];inputs[name]=(M/name).read_bytes()
 else:
  if name not in{'android/app/build.gradle','eas.json'}:assert sha(M/name)==row['sha256'],'UNREVIEWED_CURRENT_SOURCE_DELTA'
  inputs[name]=p.read_bytes()
assert added not in inputs;inputs[added]=(M/added).read_bytes()
ignore=inputs['.easignore'].decode();assert '!'+added not in ignore
inputs['.easignore']=(ignore.rstrip()+'\n!'+added+'\n').encode()
gradle=inputs['android/app/build.gradle'].decode();assert gradle.count('versionCode 16')==1
inputs['android/app/build.gradle']=gradle.replace('versionCode 16','versionCode 17').encode()
scope=dict(schema='oroconnect.android-build-scope.v4',date='2026-12-11',status='REVIEW_CANDIDATE_CHECKS_PENDING_NO_CLOUD_SUBMISSION',
 project_id='611892ec-c705-455a-99dd-8983f07c95ae',project='@ianjames123/oroconnect-mobile',android_package='com.oroconnect.mobile',
 version_code=17,version_name='1.0.0',signer_sha256='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
 api='https://oroconnect.tech/api/index.php',release_scope='basic-ocr-manual-review',
 previous_v16_manifest_sha256=sha(OLD/'REVIEW-SHA256SUMS.txt'),previous_v16_apk_sha256='11156537e50545bcdd9ad4cd2722bd9581fb854e09aa9394170c82c21825e4b1',
 changes=['Ordinary camera face-photo capture/preview/retake; no automated face processing',
 'Encrypted, consent-bound multipart photo upload and read-only resume reconciliation',
 'Bounded Android permission handoff; background privacy retirement preserved',
 'Gmail OTP remains in Review; staff manual activation remains mandatory'],
 native_dependencies_unchanged=True,enhanced_native_modules_retained_but_not_called_in_basic_path=True,
 new_eas_build_authorized=False,cloud_builds_submitted=0,automatic_retry=False,paid_fallback=False,
 physical_photo_registration_acceptance='NOT_TESTED',genuine_gmail_photo_flow='NOT_NEWLY_TESTED_PRIOR_GMAIL_EVIDENCE_PRESERVED',
 production_changed=False,public_registration_enabled=False,sms_enabled=False,publication_authorized=False)
R.mkdir();(R/'BUILD-SCOPE.json').write_bytes(encode(scope));binding=sha(R/'BUILD-SCOPE.json')
eas=json.loads(inputs['eas.json']);eas['build']['consolidated-release']['env'].update(OROCONNECT_RELEASE_VERSION_CODE='17',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256=binding)
inputs['eas.json']=encode(eas)
inventory=[]
for name,raw in sorted(inputs.items()):
 assert not PurePosixPath(name).is_absolute()and'..'not in PurePosixPath(name).parts
 p=R/'source'/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
 inventory.append(dict(path=name,bytes=len(raw),sha256=hashlib.sha256(raw).hexdigest()))
(R/'SOURCE-INVENTORY.json').write_bytes(encode(dict(files=len(inventory),inventory=inventory,public_build_binding_sha256=binding,source_uploaded=False,build_started=False)))
(R/'SOURCE-SHA256SUMS.txt').write_text(''.join(v['sha256']+'  '+v['path']+'\n'for v in inventory),encoding='ascii')
with tarfile.open(R/'PUBLIC-SOURCE.tar','x',format=tarfile.USTAR_FORMAT)as archive:
 for row in inventory:
  info=tarfile.TarInfo(row['path']);info.size=row['bytes'];info.mode=0o755 if row['path']=='android/gradlew'else 0o644;info.uid=info.gid=info.mtime=0
  archive.addfile(info,io.BytesIO(inputs[row['path']]))
with tarfile.open(R/'PUBLIC-SOURCE.tar')as archive:
 assert len(archive.getmembers())==245
 for member,row in zip(archive.getmembers(),inventory):assert member.isfile()and member.name==row['path']and hashlib.sha256(archive.extractfile(member).read()).hexdigest()==row['sha256']
(R/'PUBLIC-ARCHIVE-INTEGRITY.json').write_bytes(encode(dict(status='PASS',files=245,sha256=sha(R/'PUBLIC-SOURCE.tar'),source_uploaded=False,build_started=False,credentials_included=False)))
(R/'V16-TO-V17-DELTA.json').write_bytes(encode(dict(changed=sorted(changed|{'.easignore','eas.json','android/app/build.gradle'}),added=[added],removed=[],native_dependency_graph_unchanged=True,production_changed=False)))
link=subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(R/'source/node_modules'),str(M/'node_modules')],capture_output=True)
assert link.returncode==0,'LOCAL_DEPENDENCY_JUNCTION_REQUIRED'
checker=(B/'tools/check-android-v16-candidate.cjs').read_text()
for old,new in [('android-final-v16-20261211-r1','android-final-v17-20261211-r1'),('versionCode===16','versionCode===17'),("context.flavor))==='16'","context.flavor))==='17'"),('ORO_V16_CHECK_LABEL','ORO_V17_CHECK_LABEL'),('V16','V17')]:
 assert old in checker;checker=checker.replace(old,new)
check=B/'tools/check-android-v17-candidate.cjs';assert not check.exists();check.write_text(checker,encoding='utf-8')
runner=(B/'tools/run-android-v16-check.py').read_text()
for old,new in [('android-final-v16-20261211-r1','android-final-v17-20261211-r1'),('check-android-v16-candidate.cjs','check-android-v17-candidate.cjs'),('v16-release-export','v17-release-export'),('ORO_V16_CHECK_LABEL','ORO_V17_CHECK_LABEL'),('VERSION16','VERSION17')]:
 assert old in runner;runner=runner.replace(old,new)
run=B/'tools/run-android-v17-check.py';assert not run.exists();run.write_text(runner,encoding='utf-8')
(R/'REVIEW-NOTES.txt').write_text('''OROCONNECT CODE17 - REVIEW CANDIDATE ONLY, NOT BUILT OR DEPLOYED
The same official project, package, API and signer are preserved. The native
dependency graph and all other accepted v16 mobile features remain unchanged.
Basic registration now supports an ordinary front-camera photo for manual staff
review, independently of all automated biometric services. Gmail OTP remains in
Review. No matching, embeddings, scores, liveness or automatic activation occurs.

Code17 is necessary: frozen v16 deliberately rejects a server-required photo
capability and cannot expose this new compiled camera controller via a flag.
Original signed v16 and its evidence are preserved. Do not uninstall to upgrade.

Prebuild checks and physical registration acceptance are separate requirements.
Actual localhost PHP/Tesseract/MariaDB photo approval/rejection/retention passed;
native widgets and local OTP substitution do not prove physical Android/Gmail.
Public registration remains disabled pending the controller's approval of the
single consolidated identity/ordinary-photo/privacy/access/retention decision.
TextBee remains postponed. No source upload, EAS build or publication is started.
''',encoding='utf-8')
print(json.dumps(dict(status='CODE17_REVIEW_SOURCE_FROZEN_PREBUILD_PENDING',files=245,archive_sha256=sha(R/'PUBLIC-SOURCE.tar'),build_submitted=False,production_changed=False)))
