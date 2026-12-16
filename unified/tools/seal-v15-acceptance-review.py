"""Seal a held source/evidence review. No executable deployment/build operator."""
from pathlib import Path
import hashlib,json,shutil
B=Path(__file__).resolve().parents[1];D=B/'docs';V=D/'verification/v15-integration-20261210-r1';R=B/'releases/android-v15-20261210-r1';P=B/'releases/v15-integration-local-review-20261210-r1'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest();read=lambda p:json.loads(p.read_bytes())
def write(p,v):p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
assert not P.exists(),'PRESERVE_V15_REVIEW';assert read(R/'PREFLIGHT-RESOURCE.json')['status']=='PASS';preflight=read(R/'PREBUILD-SOURCE-CHECKS.json');assert preflight['status']=='PASS'and len(preflight['checks'])==653
v=read(V/'ACCEPTANCE-STATUS.json');v['v15_candidate'].update(source_configuration_native_archive_checks=653,preflight='PASS',native_dependencies_changed=False);write(V/'ACCEPTANCE-STATUS.json',v)
notes='''V15 PUBLIC CANDIDATE - HELD, NOT A BUILD AUTHORIZATION

Source: 240 allowlisted public files; package com.oroconnect.mobile; version code15;
existing Expo project and original signing-certificate binding; official HTTPS API.
Accepted v14 native/dependency/networking stack is retained. No credential, private
policy, OTP, identity image, resident database, APK or signing key is in this source
archive. Existing CameraX/MLKit/YuNet/SFace components are preserved.

Passed: 653 frozen-source/config/dependency/native parser/autolinking/archive
checks, source-bound v15 Hermes export, TypeScript, 319 administrator frontend
checks, mobile533-case sweep plus affected19-case correction, 17 selected backend
suites and genuine one-email local registration/manual activation/fresh login.
The original mobile sweep failure and backend harness failures are preserved and
explained in docs/V15-INTEGRATION-ACCEPTANCE-REPORT.txt.

This candidate changes the mobile registration entry/receipt/status path only.
Server capabilities must authorize each workflow before camera capture mounts.
It does not confer public registration, biometric or automatic identity approval.
Physical v15 basic registration and final signed artifact verification remain.

BUILD HOLD: complete/review/test the independent production basic server adapter;
bind authorized policies/notices/profiles/reviewer/retention/key/Masterlist rules;
check fresh Free quota,active builds and remote original signer; obtain one exact
manifest build authorization. No cloud build/upload has been performed.

No production cutover,public registration,official APK replacement,paid service,
TextBee activation or automatic retry is authorized. TextBee is postponed and is
not a v15 blocker. Production R11 and the accepted original-signed v14 are intact.
'''
(R/'REVIEW-NOTES.txt').write_text(notes,encoding='utf-8')
candidate_files=[R/n for n in ['BUILD-SCOPE.json','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','PUBLIC-SOURCE.tar','PUBLIC-ARCHIVE-INTEGRITY.json','V14-TO-V15-DELTA.json','PREBUILD-SOURCE-CHECKS.json','ARCHIVE-INSPECTION.json','PREFLIGHT-RESOURCE.json','REVIEW-NOTES.txt']]
candidate_files+=[R/'source'/x['path']for x in read(R/'SOURCE-INVENTORY.json')['inventory']]
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in sorted(candidate_files)),encoding='ascii')
P.mkdir();sources=['backend/services/RegistrationMailAcceptance.php','backend/services/BasicRegistrationLocalRuntime.php','backend/integration/Authorization.php','backend/tests/RegistrationMailAcceptanceTest.php','backend/tests/RegistrationMailLocalBoundaryTest.php','backend/tests/DocumentCreateLockingTest.php','mobile/app.config.js','mobile/tests/releaseBuildConfig.test.cjs','mobile/tests/kycRegistrationHandoff.test.cjs']
for n in sources:
 p=P/'review-source'/n;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/n,p)
for n in ['ACCEPTANCE-STATUS.json','GMAIL-REGISTRATION-RESULT.json','GMAIL-RESERVATION-METADATA.json','BACKEND-REGRESSION-RECONCILED.json','BACKEND-LOCKING-CORRECTION.json','HERMES-EXPORT.json']:
 p=P/'sanitized-evidence'/n;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(V/n,p)
shutil.copyfile(D/'V15-INTEGRATION-ACCEPTANCE-REPORT.txt',P/'ACCEPTANCE-REPORT.txt')
(P/'DO-NOT-DEPLOY.txt').write_text('LOCAL FOLLOW-UP REVIEW ONLY. The Gmail acceptance and fictional runtime adapter are NOT production admission code. No credentials/private policies or deployment/build operator included. The production basic adapter remains an explicitly reported implementation gap. Read ACCEPTANCE-REPORT.txt. No build or deployment authorization is requested by this packet.\n',encoding='utf-8')
write(P/'REVIEW.json',{'status':'LOCAL_ACCEPTANCE_REVIEW_HELD_NOT_DEPLOYABLE','genuine_gmail_registration':'PASS_FICTIONAL_IDENTITY','public_v15_candidate':str(R.relative_to(B)),'candidate_review_manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'production_changed':False,'new_eas_builds':0,'textbee':'POSTPONED_NOT_BLOCKER'})
files=sorted(p for p in P.rglob('*')if p.is_file());(P/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(P).as_posix()+'\n'for p in files),encoding='ascii')
write(D/'ANDROID-V15-RELEASE-STATUS.json',{'status':'SOURCE_PREFLIGHT_PASS_BUILD_HELD','package':'com.oroconnect.mobile','version_code':15,'official_api':'https://oroconnect.tech/api/index.php','original_signer_sha256':'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b','candidate':str(R.relative_to(B)),'public_archive_sha256':sha(R/'PUBLIC-SOURCE.tar'),'review_manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'source_files':240,'preflight_checks':653,'signed_apk_generated':False,'cloud_build_authorized':False,'cloud_build_submitted':False,'production_changed':False,'physical_v15':'NOT_TESTED','report':'docs/V15-INTEGRATION-ACCEPTANCE-REPORT.txt','technical_hold':'Independent production basic registration runtime/admission is not completed','textbee':'POSTPONED_NOT_BLOCKER'})
manifest=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';names={line.split('  ',1)[1]for line in manifest.read_text().splitlines()}
names.update(sources);names.update(p.relative_to(B).as_posix()for p in V.rglob('*')if p.is_file())
names.update([p.relative_to(B).as_posix()for p in candidate_files]);names.add(str((R/'REVIEW-SHA256SUMS.txt').relative_to(B)));names.update(p.relative_to(B).as_posix()for p in P.rglob('*')if p.is_file())
names.update(['docs/ANDROID-V15-RELEASE-STATUS.json','docs/V15-INTEGRATION-ACCEPTANCE-REPORT.txt','tools/prepare-v15-integration-campaign.py','tools/run-v15-client-regression.py','tools/reconcile-v15-acceptance-progress.py','tools/seal-v15-acceptance-review.py','tools/prepare-android-v15-registration-candidate.py','tools/check-android-v15-candidate.cjs','tools/run-android-v15-check.py','tools/run-v15-hermes-export.py','tools/run-v15-mobile-followup.py','tools/run-v15-backend-regression.py','tools/run-v15-backend-followup.py'])
for n in ['check-gmail-acceptance-metadata.py','prepare-gmail-registration-acceptance.py','send-one-registration-gmail.php','check-one-gmail-registration.cjs','accept-owner-inbox-code.py','check-gmail-reservation-metadata.py','fixture-gmail-masterlist.php']:
 names.add('tools/local-development/'+n)
manifest.write_text(''.join(sha(B/n)+'  '+n+'\n'for n in sorted(names)),encoding='utf-8')
print(json.dumps({'status':'V15_LOCAL_ACCEPTANCE_AND_PUBLIC_SOURCE_SEALED_BUILD_HELD','candidate_manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'public_archive_sha256':sha(R/'PUBLIC-SOURCE.tar'),'local_review_manifest_sha256':sha(P/'REVIEW-SHA256SUMS.txt'),'review_files':len(names),'cloud_builds_started':0,'production_changed':False}))
