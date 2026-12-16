"""Bind completed artifact/component receipts without approving or activating policy."""
from pathlib import Path
import hashlib,json,shutil,socket

B=Path(__file__).resolve().parents[2]
P=B/'releases/registration-activation-v17-20261211-r1'
R=B/'releases/registration-activation-v17-20261211-r2'
A=B/'releases/android-final-v17-20261211-r3'
W=B/'releases/official-coordinated-deployment-20261211-r6'
V=B/'docs/verification'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
read=lambda p:json.loads(p.read_bytes())
def write(p,v):p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8',newline='\n')
assert not R.exists(),'PRESERVE_SUCCESSOR_PACKET'
assert sha(P/'REVIEW-SHA256SUMS.txt')=='708cfc5287c9edab60e66ca2e31d1a15a6e011878b9d3bdf7d492930f77f88a4'
for line in (P/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
    digest,name=line.split('  ',1)
    assert sha(P/name)==digest,'PREVIOUS_PACKET_CHANGED'
assert sha(A/'REVIEW-SHA256SUMS.txt')=='c6bf36a69672b03db76552747deaec17897316a9a0c80c91f213dca0a2a6227e'
assert sha(W/'REVIEW-SHA256SUMS.txt')=='53016819bf931e9121064967537f1b045f9a3a73b198e50642ec7ebe1e316e6c'
apk=read(A/'OWNER-PHONE-TEST-DOWNLOAD.json')
assert apk['status']=='V17_SIGNED_APK_VERIFIED_PHYSICAL_ACCEPTANCE_PENDING'
assert apk['build_id']=='b56d0aac-7c74-48d1-83e5-f84b018ed41c' and apk['version_code']==17
assert apk['sha256']=='78c8db8b6d8abac2c86a6c521a513a3b6eb60535a8fde59f2e0571e374be68e0'
assert apk['signer_sha256']=='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b'
assert apk['package']=='com.oroconnect.mobile' and apk['api']=='https://oroconnect.tech/api/index.php'
assert not apk['physical_device_tested'] and not apk['official_website_changed']
linux=read(V/'v17-native-linux-components-20261211-r3.json')
assert linux['status']=='NATIVE_LINUX_COMPONENTS_PASS' and len(linux['tests'])==6
assert all(t['exit_code']==0 for t in linux['tests']) and not linux['production_changed']
apache_photo=read(V/'closed-apache-components-20261211-r2.json')
assert apache_photo['component_response']['phase']=='DATABASE'
assert apache_photo['component_response']['checks_passed']==11
apache=read(V/'closed-apache-components-20261211-r4.json')
assert apache['status']=='CLOSED_APACHE_COMPONENTS_PASS'
assert apache['temporary_server_stopped'] and apache['temporary_database_shutdown_clean']
assert apache['prior_local_closed_state_preserved'] and not apache['database_initialized']
assert apache['database_writes']==0 and not apache['production_ubuntu_tested']
for port in (33941,33975):
    with socket.socket() as probe:
        probe.settimeout(1)
        assert probe.connect_ex(('127.0.0.1',port))!=0,'TEMPORARY_SERVICE_STILL_LISTENING'
shutil.copytree(P,R)
(R/'REVIEW-SHA256SUMS.txt').unlink()
for p in (P/'drafts').glob('*.json'):
    assert sha(p)==sha(R/'drafts'/p.name),'DRAFT_CHANGED'
assert sha(P/'PRIVATE-CONFIGURATION-CHANGESET.DRAFT.json')==sha(R/'PRIVATE-CONFIGURATION-CHANGESET.DRAFT.json')
components=read(R/'RELEASE-COMPONENTS.json')
components.update(status='VERIFIED_CODE17_HELD_BACKEND_REGISTRATION_HANDOFF',apk_rebuild_required=False,
                  new_build_authorized=False,approved_one_build_consumed=True,additional_builds_authorized=False)
components['android'].update(apk_sha256=apk['sha256'],bytes=apk['bytes'],test_download_url=apk['test_download_url'],
                            signed_artifact_acceptance='PASS',physical_full_registration='NOT_TESTED')
components['component_acceptance']={
    'ubuntu_php_8_3_6_suites':'PASS_SIX_SUITES_NO_DATABASE_OR_APACHE_HTTP',
    'windows_apache_multipart_crypto':'PASS_ELEVEN_CHECKS_BEFORE_PRESERVED_DATABASE_STOP',
    'windows_apache_database_tesseract':'PASS_FIVE_CHECKS_SEPARATE_TARGETED_CONTINUATION',
    'production_apache_application_http':'NOT_TESTED',
    'physical_code17_registration':'NOT_TESTED',
    'new_photo_workflow_gmail_delivery':'NOT_TESTED_LOCAL_CAPTURE_USED_PRIOR_GENUINE_GMAIL_EVIDENCE_PRESERVED'}
write(R/'RELEASE-COMPONENTS.json',components)
bindings=read(R/'RUNTIME-BINDING-REVIEW.json')
bindings.update(previous_review=P.relative_to(B).as_posix(),previous_manifest_sha256=sha(P/'REVIEW-SHA256SUMS.txt'),
                signed_artifact_verified=True,public_registration_enabled=False,sms_enabled=False,
                production_apache_acceptance_added=False,physical_acceptance_added=False)
write(R/'RUNTIME-BINDING-REVIEW.json',bindings)
evidence=R/'evidence';evidence.mkdir()
receipt_paths=[A/'OWNER-PHONE-TEST-DOWNLOAD.json',V/'v17-native-linux-components-20261211-r3.json',
               V/'closed-apache-components-20261211-r2.json',V/'closed-apache-components-20261211-r4.json']
for p in receipt_paths:shutil.copyfile(p,evidence/p.name)
write(R/'ACCEPTANCE-EVIDENCE.json',dict(
    status='EXACT_SCOPED_RECEIPTS_REUSED_NO_UNAFFECTED_TEST_RERUN',
    receipts=[dict(path=p.relative_to(B).as_posix(),sha256=sha(p))for p in receipt_paths],
    inactive_draft_bytes_unchanged=True,prior_draft_denial_checks=47,
    prior_draft_denial_result='PASS_FROM_PREVIOUS_EXECUTION_REUSED_WITH_IDENTICAL_DRAFTS',
    temporary_ports_closed=[33941,33975],production_changed=False,
    actual_controller_approval=False,native_production_application_acceptance=False,physical_registration_acceptance=False))
(R/'NATIVE-ACCEPTANCE-AND-CUTOVER.txt').write_text('''CODE17 COORDINATED REGISTRATION - REMAINING ORDERED GATES
This successor supersedes copied historical v16/666-file instructions. The exact
670-file backend/admin payload remains unchanged. One approved code17 build has
finished and its signed APK is verified; no further build is authorized here.

1. Controller/delegated official completes ONE six-group decision and approved
   attachments: eligibility/Masterlist; ID plus ordinary photo/OCR; notices;
   retention/access/keys; named manual reviewers/activation; Gmail OTP limits.
   Do not apply draft null/false fields or invent accepted/native receipts.
2. With specific privileged staging/acceptance authorization, prepare an immutable
   reviewed release outside current R11 routing. Preserve protected configuration,
   existing administrators, accounts, sessions, keys, files and Gmail references.
   Establish the approved closed test execution scope before public admission;
   do not set a required physical acceptance flag true just to start testing.
3. Create and verify current encrypted production backup plus isolated restore;
   verify exact production schema/storage/recovery/SAPI/Gmail prerequisites.
   Local Windows Apache components and Ubuntu PHP CLI suites are evidence with
   limited scope. They do not establish production Apache HTTP acceptance.
4. Execute only reviewed additive migrations under approved writer closure;
   keep new photo/PDF DDL and document-policy approvals distinct. No DDL has
   been executed by this packet. Do not seed fictional data into oro_live_v2.
5. Complete closed production-runtime and physical code17 registration checks:
   Account/Masterlist -> ID/Tesseract -> camera photo/preview/retake -> Review/
   genuine Gmail OTP -> pending submission -> encrypted owner/staff evidence ->
   manual decision -> activation -> login/session. Include denied ownership,
   duplicates, OTP failures, no/ambiguous match, rejection and correction paths.
   No embeddings, automated face comparison, liveness or biometric scores.
6. Request consolidated production cutover/public registration authorization only
   after actual policy/runtime/physical requirements pass. Keep TextBee and
   automated identity activation disabled. Official APK publication remains held.

Rollback source/routing and prior reviewed config while retaining committed rows,
new tables/evidence, keys, audit and erasure tombstones. No automatic DROP or old
live database restore. Use the existing coordinated cutover/rollback runbook.
''',encoding='utf-8',newline='\n')
(R/'README.txt').write_text('''VERIFIED CODE17 / INACTIVE REGISTRATION ACTIVATION HANDOFF
One approved Free-plan build finished. RELEASE-COMPONENTS.json binds its verified
APK, original package/signer/official API and unchanged 670-file backend/admin
release. Earlier sealed packets and stop receipts remain preserved.

All private configuration/policy drafts are byte-identical to the inactive r1
packet. The prior 47 actual draft-denial checks are reused; no approval, reviewer
assignment, native/physical acceptance flag or production capability was added.
The evidence directory contains scoped component receipts, including the earlier
Apache stop. Windows Apache continuation passed database/Tesseract without
repeating the eleven prior photo checks. Temporary services shut down cleanly.

Read NATIVE-ACCEPTANCE-AND-CUTOVER.txt for current gates, superseding historical
v16 copied notes. Obtain one actual controller decision with approved attachments,
closed production/physical acceptance, current backup/restore and explicit
cutover authorization. Do not apply these drafts, open public registration,
publish the APK, start SMS or automated biometrics/account activation.
''',encoding='utf-8',newline='\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in sorted(R.rglob('*'))if p.is_file()),encoding='ascii',newline='\n')
for line in (R/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
    digest,name=line.split('  ',1);assert sha(R/name)==digest
result=dict(status='V17_VERIFIED_ARTIFACT_AND_INACTIVE_DEPLOYMENT_HANDOFF_READY',
    packet=R.relative_to(B).as_posix(),manifest_sha256=sha(R/'REVIEW-SHA256SUMS.txt'),
    apk_sha256=apk['sha256'],build_id=apk['build_id'],builds_submitted=1,automatic_retry=False,
    production_changed=False,public_registration_enabled=False,official_download_changed=False,
    sms_sent=0,temporary_services_closed=True,physical_acceptance='NOT_TESTED',
    production_apache_application_acceptance='NOT_TESTED',institutional_approval='PENDING')
write(V/'v17-final-registration-handoff-20261211-r2.json',result)
print(json.dumps(result))
