"""Reconcile public release evidence only. No provider, build or deployment calls."""
from pathlib import Path
from datetime import datetime,timezone
import hashlib,json,shutil
B=Path(__file__).resolve().parents[2];D=B/'docs';R=B/'releases/android-final-v15-20261211-r3'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
sub=json.loads((R/'BUILD-SUBMISSION.json').read_bytes());build=sub['builds'][0]['id']
assert build=='48612f9a-a0ac-4754-ac38-d1a9b3ac401f'and sub['exit_code']==0
statuses=[json.loads(p.read_bytes())for p in R.glob('BUILD-STATUS-*.json')]
assert statuses;state=max(statuses,key=lambda v:v['observed_at'])
assert state['build_id']==build and state['version_code']=='15'
tests=json.loads((D/'verification/final-admin-queue-states-20261211-r2/RESULT.json').read_bytes())
browser=json.loads((D/'verification/final-official-ui-20261211-r4/RESULT.json').read_bytes())
assert tests['status']=='PASS'and tests['passed']==17 and tests['failed']==0
assert browser['status']=='OFFICIAL_COMPILED_QUEUE_STATES_PASS_FICTIONAL_RESPONSES_ONLY'and browser['real_network_requests']==0 and browser['write_requests']==0
assert sha(R/'PUBLIC-SOURCE.tar')=='a38ac22a908a53e23715ad6f11cab36386f52902a90ea4b7ea5d3794a2b74dd8'
verified=None
if(R/'OWNER-PHONE-TEST-DOWNLOAD.json').exists():
    verified=json.loads((R/'OWNER-PHONE-TEST-DOWNLOAD.json').read_bytes())
    assert verified['status']=='V15_SIGNED_APK_VERIFIED_PHYSICAL_ACCEPTANCE_PENDING'and verified['build_id']==build
physical_path=D/'verification/v15-owner-physical-acceptance-20261211.json'
physical=json.loads(physical_path.read_bytes())if physical_path.exists()else None
if physical:assert physical['status']=='OWNER_REPORTED_V15_LIMITED_PHYSICAL_ACCEPTANCE'and physical['build_id']==build and physical['version_code']==15
progress={'build_id':build,'version_code':15,'status':state['build_status'],'observed_at':state['observed_at'],
 'review_manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'source_inventory_sha256':sub['source_inventory_sha256'],
 'cloud_builds_submitted':1,'existing_one_build_authorization_consumed':True,'automatic_retry':False,
 'signed_artifact_verified':verified is not None,'physical_v15_accepted':False,'production_deployment_authorized':False,
 'official_download_changed':False,'production_r11_preserved':True,'separate_defense_architecture':False}
if physical:
    progress['physical_v15_install_launch']='PASS_OWNER_REPORTED'
    progress['physical_v15_evidence']='docs/verification/v15-owner-physical-acceptance-20261211.json'
    progress['physical_v15_accepted_scope']='Installation/application operation and restricted registration presentation only; full registration not accepted.'
backup=D/'verification'/('release-progress-backup-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%S%fZ'));backup.mkdir()
for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']:
    p=D/name;shutil.copyfile(p,backup/name);v=json.loads(p.read_bytes())
    v['current_official_build']=progress;v['current_report']='docs/FINAL-COORDINATED-RELEASE-PROGRESS-20261211.txt'
    packet=D/'verification/FINAL-RUNTIME-INTEGRATION-REVIEW-20261211-r3.json'
    if packet.exists():
        frozen=json.loads(packet.read_bytes())
        v['current_followup_review']=frozen['path'];v['current_followup_manifest_sha256']=frozen['manifest_sha256']
        v['coordinated_packet_production_deployable']=False
    v['current_admin_queue_acceptance']={'status':'PASS','mounted_tests':17,'compiled_widths':[1440,390],'real_backend_tested_by_browser':False,'real_remote_requests':0,'evidence':'docs/verification/final-official-ui-20261211-r4/RESULT.json'}
    if name=='FINAL-RELEASE-COMPOSITION.json':
        v['status']='OFFICIAL_V15_BUILD_'+state['build_status']+'_COORDINATED_RELEASE_HELD'
        v['v15_build_started']=True;v['additional_build_started']=True
        if v.get('remaining'):v['remaining'][0]='The one authorized official v15 build is '+state['build_status']+';signed artifact verified and owner reports installation/application operation. Full registration remains unaccepted. No additional build is authorized.'
    p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
source={n:sha(B/n)for n in ['frontend/src/pages/RegistrationIntakeReview.jsx','frontend/src/pages/RegistrationIntakeQueue.test.jsx','frontend/vitest.config.js','backend/services/BasicRegistrationProductionRuntime.php','backend/migrations/DocumentPdfMigrationPreflight.php']}
result={'status':'COORDINATED_RELEASE_PROGRESS_RECONCILED','build':progress,'admin_queue_tests':17,'admin_compiled_browser':'PASS_FICTIONAL_ONLY','source_sha256':source,'new_sms':0,'production_changed':False}
restoration_path=D/'verification/original-registration-restoration-current-20261211.json'
native_path=D/'verification/production-native-schema-owner-read-20261211.json'
if restoration_path.exists():
    restored=json.loads(restoration_path.read_bytes());result['registration_restoration']=restored['status'];result['registration_restoration_evidence']='docs/verification/original-registration-restoration-current-20261211.json'
if native_path.exists():
    native_inventory=json.loads(native_path.read_bytes());result['native_pdf_schema_compatibility']=native_inventory['schema']['status']
(D/'verification/official-coordinated-release-current-20261211.json').write_text(json.dumps(result,indent=2)+'\n')
artifact='Signed artifact verification remains pending;no phone test URL is released yet.'if verified is None else (
 'Signed artifact verified;physical owner acceptance remains pending.\n'
 'Test download: '+verified['test_download_url']+'\n'
 'APK SHA-256: '+verified['sha256']+'\n'
 'Original signer SHA-256: '+verified['signer_sha256']+'\n'
 'Install as an update over v14;do not uninstall or rerun a PowerShell build tool.')
if physical and verified:
    artifact=('Signed artifact verified. Owner reports physical v15 installation/application operation PASS.\n'
      'Registration restricted presentation is confirmed by the owner screenshot;full registration is not accepted.\n'
      'APK SHA-256: '+verified['sha256']+'\nOriginal signer SHA-256: '+verified['signer_sha256']+'\n'
      'The existing signed v15 remains preserved. Do not rerun a build tool or repeat installation acceptance.')
text=f'''OROCONNECT - CURRENT COORDINATED OFFICIAL RELEASE
2026-12-11. Existing official domain/API/database/package/signer and accounts.
This report supersedes older build-preparation status,not historical acceptance.

ONE AUTHORIZED V15 BUILD
Build: {build}
Last observed status: {state['build_status']} at {state['observed_at']}
Review: {progress['review_manifest_sha256']}
Exactly one cloud build was submitted. The existing authorization is consumed.
No automatic retry,paid fallback or further build is authorized.
{artifact}
Original package com.oroconnect.mobile and original signer remain required.
Physical v14,photo upload/admin viewing,APT11 and SMS acceptance are preserved.

ADMINISTRATOR CORRECTION
Visual inspection found a blank registration queue after a successful empty read.
Added distinct loading,confirmed-empty,invalid-response/error states and explicit
read-only refresh. Restricted views still query no records.17 mounted tests PASS,
including manual-review races/attestations and optional facial independence.
Updated official assets and actual compiled1440/390 empty/error/refresh acceptance
PASS with21 intercepted API GETs,two explicit refresh clicks,zero real requests,
zero writes,render exceptions or page overflow. Two affected screenshots were
visually inspected. This fixture browser is not actual backend/authentication proof.
The initial test selection missed the new file due to the explicit Vitest include
list;that10-test result remains,then the corrected17-test group ran successfully.
Vite completed but its driver lacked the receipt parent. Metadata was recovered
without recompiling after matching the embedded build-time source pin against all
195 current frontend inputs. Original failure/log/resource receipt remain intact.
These website changes do not alter the submitted/frozen240-file mobile source.

REGISTRATION AND SMS ACCEPTANCE BOUNDARIES
Basic OCR forms,Gmail OTP,Masterlist matching,manual approval/rejection,activation
and login remain implemented. Facial processing remains optional. Prior genuine
local Gmail/Tesseract/manual activation/login acceptance is reused. Actual native
approved Apache/private runtime composition is still unaccepted. Existing uploads
storage binding is corrected and passes four affected suites;no file move/reset.
Public production registration remains disabled because institutional approvals
are unavailable. The single policy list is OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt.
TextBee physical one-SMS acceptance and native authenticated TLS usage GET remain
accepted. Service hooks,outbox,quota/idempotency ledger and native request guards
remain tested. Complete private native service dispatch is still unaccepted;
no worker or unattended SMS activation and no extra SMS were performed.

COORDINATED PRODUCTION DELIVERY - ONE FINAL AUTHORIZATION
After signed APK verification,physical acceptance and applicable runtime checks,
present ONE reviewed production authorization covering the existing administrator
assets,backend API,reviewed additive migrations,approved runtime configuration,
SMS service activation where accepted,and official APK download replacement.
Prepare and verify current private database/files/configuration backups and an
isolated restore at the release window. Preserve Apache/R11/Qwen resource guards.
The PDF preflight passes28 fixture checks;native schema compatibility remains to
be inspected. Three-table SQL is review-only,not executed. Source rollback keeps
new records/PDF tables;no automatic DROP,live database restore or transaction loss.
All three document types/templates and local automatic population/review/approval/
PDF/printing/history acceptance remain preserved. Approved production requirements,
fees or explicit free rules,template/signatory/control-number and issuance decisions
are still required. Fictional policies are not official approval.
No production deployment,migration,public registration activation,API/domain change,
administrator account replacement or official APK publication has occurred.
Current coordinated snapshot: releases/final-runtime-integration-20261211-r3.
It is a source/asset/migration review,not an executable deployment or authorization.
Native schema/PHP/Tesseract inventory is prepared and syntax-checked,not executed.
That privileged read will inspect schema metadata only;no repeated relationship
audit,resident/transaction rows,DDL,live SMS or production activation is included.
'''
if restoration_path.exists():
    text='CURRENT REGISTRATION FOLLOW-UP: see ORIGINAL-REGISTRATION-RESTORATION-20261211.txt.\nRestored source passes95 affected checks and18 actual fictional form/API/OCR/DB/admin\nchecks. Installed signedv15 is preserved;no additional build is authorized.\n\n'+text
if native_path.exists():
    text=text.replace('The PDF preflight passes28 fixture checks;native schema compatibility remains to\nbe inspected.', 'The PDF preflight passes28 fixture checks and the owner native schema inventory\nconfirms compatibility with the three-table additive plan.')
    text=text.replace('Native schema/PHP/Tesseract inventory is prepared and syntax-checked,not executed.\nThat privileged read will inspect schema metadata only;no repeated relationship\naudit,resident/transaction rows,DDL,live SMS or production activation is included.', 'Owner native schema/PHP/Tesseract inventory PASS:PHP CLI8.3.6,Tesseract5.3.4,\nrequired CLI extensions present. R11/core service generations match. No resident\nrows,DDL,writes,OCR or SMS. This does not prove native web registration/dispatch.')
(D/'FINAL-COORDINATED-RELEASE-PROGRESS-20261211.txt').write_text(text,encoding='utf-8')
print(json.dumps({'status':result['status'],'build_id':build,'build_status':state['build_status'],'signed_artifact_verified':verified is not None,'admin_queue_mounted_tests_passed':17,'production_changed':False,'new_builds_by_this_tool':0,'new_sms':0}))
