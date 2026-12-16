"""Seal completed review evidence, preserving all runtime acceptance limits."""
from pathlib import Path
import hashlib,json,re,shutil
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v17-20261211-r2';W=B/'releases/official-coordinated-deployment-20261211-r6'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not(R/'REVIEW-SHA256SUMS.txt').exists(),'PRESERVE_REVIEW_SEAL'
guard=read(R/'OPERATOR-GUARD-TEST.json');assert guard['status']=='PASS'and len(guard['checks'])==28 and guard['actual_eas_builds']==0 and guard['complete_manifest_source_files']==245
for name in ['TYPES-R2-RESOURCE.json','PREFLIGHT-R4-RESOURCE.json','REGISTRATION-TESTS-RESOURCE.json']:assert read(R/name)['status']=='PASS'
h=read(R/'HERMES-ARTIFACT-VERIFICATION.json');assert h['actual_hermes_disassembly_exit']==0 and h['all_metadata_assets_verified']is True and h['export_repeated']is False
assert read(R/'EXPORT-R2-RESOURCE.json')['safe_stop']=='CHECK_DEADLINE'
rows=read(R/'SOURCE-INVENTORY.json')['inventory']
for row in rows:assert sha(R/'source'/row['path'])==row['sha256'],'FROZEN_SOURCE_CHANGED'
assert not(R/'OWNER-V17-ONE-BUILD-AUTHORIZATION.json').exists()and not(R/'BUILD-ATTEMPT.json').exists()
assert read(B/'docs/verification/coordinated-production-payload-20261211-r7/RESULT.json')['status']=='PASS'
for line in(W/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 pin,name=line.split('  ',1);assert sha(W/name)==pin
proofs={
 'photo_approval_http':'docs/verification/manual-photo-registration-http-20261211-r1.json',
 'photo_rejection_retention':'docs/verification/manual-photo-rejection-retention-20261211-r1.json',
 'photo_resume_http':'docs/verification/manual-photo-resume-http-20261211-r1.json',
 'backend_regression':'docs/verification/manual-photo-backend-regression-20261211-r1/RESULT.json',
 'compiled_admin':'docs/verification/manual-photo-official-admin-compile-20261211-r1.json',
 'compiled_browser_stop':'docs/verification/manual-photo-browser-protocol-20261211-r1.json'}
assert read(B/proofs['photo_approval_http'])['status']=='ACTUAL_MANUAL_PHOTO_REGISTRATION_HTTP_PASS'
assert read(B/proofs['photo_resume_http'])['checks_passed']==11
assert read(B/proofs['photo_rejection_retention'])['status']=='ACTUAL_PHOTO_REJECTION_AND_RETENTION_PASS'
receipt=dict(status='AVAILABLE_REGISTRATION_REVIEW_CHECKS_PASS_NATIVE_AND_PRODUCTION_ACCEPTANCE_PENDING',
 source_inventory_sha256=sha(R/'SOURCE-INVENTORY.json'),registration_cases=143,typescript='PASS',
 source_config_dependency_autolink_archive_checks=len(read(R/'PREBUILD-SOURCE-CHECKS.json')['checks']),
 hermes='INDEPENDENT_BYTECODE_AND_ALL_ASSETS_VERIFIED_AFTER_EXPORT_WRAPPER_DEADLINE',export_process_pass_claimed=False,
 ordinary_photo='ENCRYPTED_MANUAL_REVIEW_ONLY',automated_biometric_calls=0,
 evidence={k:dict(path=v,sha256=sha(B/v))for k,v in proofs.items()},
 production_policy_unit_test=dict(checks=87,source='backend/tests/BasicRegistrationProductionPolicyTest.php',source_sha256=sha(B/'backend/tests/BasicRegistrationProductionPolicyTest.php'),actual_cli_exit=0,inert_metadata_only=True),
 prior_genuine_gmail_and_physical_evidence='PRESERVED_AT_ORIGINAL_SCOPE_NOT_REPEATED',
 backend_candidate=str(W.relative_to(B)),backend_manifest_sha256=sha(W/'REVIEW-SHA256SUMS.txt'),
 compiled_browser='NOT_ACCEPTED_EMPTY_TAB_PROTOCOL_TIMEOUT_NO_APPLICATION_REQUESTS',
 physical_new_photo_registration=False,native_production_apache=False,institutional_approval=False,
 sms_enabled=False,automatic_account_activation=False,production_changed=False,cloud_builds=0)
(R/'REGISTRATION-REVIEW-ACCEPTANCE.json').write_text(json.dumps(receipt,indent=2)+'\n')
tooling=R/'tooling';tooling.mkdir()
tools=['tools/final-release-20261211/test-final-v17-operator.cjs','tools/final-release-20261211/verify-produced-v17-hermes.py',
 'tools/run-android-v17-check-r2.py','tools/check-android-v17-candidate-r2.cjs',
 'mobile/tests/manualPhotoClient.test.cjs','mobile/tests/manualFacePhoto.test.cjs','mobile/tests/registrationPermissionHandoff.test.cjs',
 'mobile/tests/registrationCaptureHandoff.test.cjs','mobile/tests/originalRegistrationFlow.test.cjs',
 'backend/tests/BasicRegistrationProductionPolicyTest.php']
bindings=[]
for name in tools:
 p=B/name;dest=tooling/p.name;assert not dest.exists();shutil.copyfile(p,dest);bindings.append(dict(source=name,sha256=sha(p),review_copy=dest.relative_to(R).as_posix()))
(R/'REVIEW-TOOLING.json').write_text(json.dumps(bindings,indent=2)+'\n')
with(R/'REVIEW-NOTES.txt').open('a',encoding='utf-8')as f:f.write('''
FINAL REVIEW CHECKPOINT
143 affected registration cases, TypeScript and the real Expo/EAS parser,
dependency/autolinking/exact archive checks passed. The produced 4.8MB Hermes
bytecode was decoded successfully by the existing actual Hermes compiler and all
metadata assets verified. The exporter wrapper hit its600-second deadline after
writing the complete output; that process is NOT called a pass or silently rerun.
28 inert build-operator scenarios passed; no actual cloud requests/builds ran.

Local photo registration/manual approval/login, rejection/blocked login, encrypted
retention/tombstones and11 new owner-only receipt/resume checks passed. These use
fictional fixtures, substituted native widgets and captured local OTP. Existing
genuine Gmail evidence is preserved; no new real email or SMS was sent.
Compiled administrator assets and mounted components passed. Full compiled-browser
acceptance remains unconfirmed: even an empty-tab protocol request timed out.
Exact Android camera/registration and native production Apache acceptance remain
pending. Do not fabricate acceptance flags or institutionally approved policies.

This manifest authorizes nothing by itself. One separate exact-manifest Free-plan
build approval is required; previous v16 approval was consumed. The guarded
operator then freshly checks signer/project/quota/version/active builds, records
one attempt before submission, freezes credentials and never retries or pays.
Public registration, production cutover and official APK publication remain held.
''')
members=['source/'+row['path']for row in rows]
members += sorted(p.relative_to(R).as_posix()for p in R.iterdir()if p.is_file()and p.name not in{'REVIEW-SHA256SUMS.txt','REVIEW-TEST-MEMBERS.json'}and not p.name.endswith('.log'))
members += sorted(p.relative_to(R).as_posix()for p in tooling.iterdir())
assert len(members)==len(set(members))
(R/'REVIEW-TEST-MEMBERS.json').write_text(json.dumps(members,indent=2)+'\n')
members.append('REVIEW-TEST-MEMBERS.json')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(R/name)+'  '+name+'\n'for name in members),encoding='ascii')
for line in(R/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 pin,name=line.split('  ',1);assert re.fullmatch('[A-Za-z0-9_.@/-]+',name)and'..'not in name and sha(R/name)==pin
print(json.dumps(dict(status='CODE17_REVIEW_SEALED_NO_BUILD_NO_DEPLOYMENT',manifest_sha256=sha(R/'REVIEW-SHA256SUMS.txt'),source_files=245,review_members=len(members),registration_cases=143,operator_guards=28,production_changed=False)))
