"""Create an inactive successor to the reviewed unified production payload."""
from pathlib import Path
import hashlib,io,json,tarfile
B=Path(__file__).resolve().parents[2];OLD=B/'releases/official-coordinated-deployment-20261211-r5';R=B/'releases/official-coordinated-deployment-20261211-r6'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
read=lambda p:json.loads(p.read_bytes())
encode=lambda value:(json.dumps(value,indent=2)+'\n').encode()
assert not R.exists(),'PRESERVE_DEPLOYMENT_CANDIDATE'
assert sha(OLD/'REVIEW-SHA256SUMS.txt')=='f954374d93325c076292ba2de4cbf0f7b2a61022206d85e50e80c4592dc6e0cd'
for line in(OLD/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 pin,name=line.split('  ',1);p=OLD/name;assert p.resolve().is_relative_to(OLD)and p.is_file()and sha(p)==pin,'OLD_REVIEW_CHANGED'
changed={'backend/integration/router.php','backend/services/BasicRegistrationManualReview.php',
 'backend/services/BasicRegistrationProductionPolicy.php','backend/services/BasicRegistrationRetentionWorker.php',
 'backend/services/RegistrationIntakeJson.php','backend/services/RegistrationIntakeReviewService.php',
 'backend/services/RegistrationIntakeSubmissionService.php','backend/services/RegistrationRetention.php'}
added={'backend/services/RegistrationManualPhoto.php','backend/services/RegistrationManualPhotoPolicy.php'}
inputs={};origins={}
for row in read(OLD/'PAYLOAD-INVENTORY.json')['inventory']:
 name=row['path'];assert sha(OLD/'payload'/name)==row['sha256']
 if name.startswith('public/'):continue
 if name in changed:raw=(B/name).read_bytes();assert hashlib.sha256(raw).hexdigest()!=row['sha256']
 else:
  raw=(OLD/'payload'/name).read_bytes()
  if (B/name).is_file():assert sha(B/name)==row['sha256'],'UNREVIEWED_BACKEND_DELTA'
 inputs[name]=raw;origins[name]='manual-photo-correction'if name in changed else'unchanged-r5-reviewed-runtime'
for name in added:assert name not in inputs;inputs[name]=(B/name).read_bytes();origins[name]='manual-photo-ordinary-image-service'
c=read(B/'docs/verification/manual-photo-official-admin-compile-20261211-r1.json');assert c['status']=='MANUAL_PHOTO_OFFICIAL_FRONTEND_COMPILE_PASS_NOT_DEPLOYED'
for row in c['source_inventory']:assert sha(B/'frontend'/row['path'])==row['sha256'],'COMPILED_ADMIN_SOURCE_CHANGED'
for row in c['files']:
 p=B/c['output_directory']/row['path'];assert sha(p)==row['sha256'];name='public/'+row['path'];inputs[name]=p.read_bytes();origins[name]='compiled-official-admin-manual-photo'
R.mkdir();rows=[]
for name,raw in sorted(inputs.items()):
 assert '.private.'not in name.lower()and not any(part.lower()in{'tests','synthetic','.git','.env','node_modules','uploads','private'}for part in Path(name).parts)
 p=R/'payload'/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
 rows.append(dict(path=name,bytes=len(raw),sha256=hashlib.sha256(raw).hexdigest(),provenance=origins[name]))
(R/'PAYLOAD-INVENTORY.json').write_bytes(encode(dict(schema='oroconnect.production-payload.v1',files=len(rows),inventory=rows)))
with tarfile.open(R/'PRODUCTION-PAYLOAD.tar','x',format=tarfile.USTAR_FORMAT)as archive:
 for row in rows:
  info=tarfile.TarInfo(row['path']);info.size=row['bytes'];info.mode=0o644;info.uid=info.gid=info.mtime=0;archive.addfile(info,io.BytesIO(inputs[row['path']]))
for name in['CUTOVER-RUNBOOK.txt','DEPENDENCIES.json','INSTITUTIONAL-DECISIONS.txt','REVIEW-ONLY-ADDITIVE-PDF.sql']:(R/name).write_bytes((OLD/name).read_bytes())
migration=B/'backend/migrations/registration-manual-photos.sql';(R/'REVIEW-ONLY-REGISTRATION-MANUAL-PHOTOS.sql').write_bytes(migration.read_bytes())
plan=read(OLD/'DEPLOYMENT-PLAN.json');plan.update(payload_sha256=sha(R/'PRODUCTION-PAYLOAD.tar'),payload_files=len(rows),
 previous_payload_preserved=str(OLD.relative_to(B)),previous_review_manifest_sha256=sha(OLD/'REVIEW-SHA256SUMS.txt'),
 manual_photo_schema_acceptance='PASS_LOCAL_MARIADB_ONLY_NATIVE_PRODUCTION_METADATA_PENDING',
 manual_photo_table='registration_intake_manual_photos',manual_photo_migration_sha256=sha(migration),
 manual_photo_migration_executed=False,automated_biometrics_enabled=False,automatic_account_activation=False,
 sms_worker_enabled=False,photo_registration_apk='CODE17_REVIEW_CANDIDATE_NOT_YET_BUILT',
 production_changed=False)
plan['new_tables']=plan['new_tables']+['registration_intake_manual_photos']
plan['required_receipts'] += ['ordinary-photo-controller-approved-notice-access-retention','exact-photo-APK-native-acceptance','manual-photo-native-encryption-journal-retention-recovery']
(R/'DEPLOYMENT-PLAN.json').write_bytes(encode(plan))
draft=dict(status='INACTIVE_UNAPPROVED_DRAFT_DO_NOT_INSTALL',scope='basic-ocr-manual-registration',
 public_registration_authorized=False,real_id_processing_authorized=False,manual_photo_processing_authorized=False,
 biometric_processing_authorized=False,automatic_activation=False,provider_dispatch_enabled=False,
 flags=dict(OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED=False),
 basic_artifact=dict(manual_photo=dict(schema='oroconnect.manual-registration-photo.v1',enabled=False,required=True,
  manual_review_only=True,automated_processing=False,synthetic_only=False,effective_at=None,expires_at=None,
  approved_by=None,approval_reference=None,notice_version=None,notice_body=None,notice_sha256=None,retention_reference=None,access_reference=None)),
 accepted=dict(manual_photo_application_binding=False,manual_photo_staff_view=False,manual_photo_retention_recovery=False,physical_basic_registration=False),
 note='Fill only from the signed controller decision and actual acceptance receipts; no passwords or private keys belong here.')
(R/'INACTIVE-REGISTRATION-PHOTO-CONFIGURATION.json').write_bytes(encode(draft))
(R/'MOBILE-CANDIDATE-REFERENCE.json').write_bytes(encode(dict(candidate='releases/android-final-v17-20261211-r1',build_started=False,signed_v16_preserved=True,v16_can_use_existing_services=True,v16_cannot_capture_new_required_manual_photo=True,publication_authorized=False)))
(R/'REVIEW-NOTES.txt').write_text('''UNIFIED OROCONNECT REGISTRATION UPDATE - HELD, NOT DEPLOYED
Same official Apache/API/database/admin architecture; no parallel defense system.
Eight backend members change, two ordinary-photo services are added, and the
official administrator assets add protected side-by-side ID/photo review.
All other runtime/vendor/template bytes remain from the sealed r5 payload.

The new photo table and immutable erasure-audit triggers are additive and review
only. No SQL is run by this preparation. Existing PDF migration is retained;
registration-only deployment must not silently execute unrelated PDF migration.
TextBee/scheduled workers, automated biometrics and automatic activation stay off.

Configuration is an explicitly invalid/unapproved draft, never a live grant.
Real registration requires the single controller decision plus actual runtime
receipts. Exact native Android/Apache acceptance remains pending. Original v16,
R11, all production records/accounts/sessions and existing private keys remain.

Before cutover: current encrypted database/files/config/key backup; isolated
restore verification; closed writer window; exact-source/native web acceptance;
reviewed additive migration; existing privilege and normal admin OTP regression.
Rollback source/routes while retaining all later records, encrypted evidence,
additive tables, journal/tombstones and key custody. Never restore an old live DB
or DROP new tables automatically. See the unchanged detailed cutover runbook.
''',encoding='utf-8')
# Review manifests cover payload through its archive/inventory; no secrets included.
members=sorted(p for p in R.iterdir()if p.is_file())
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.name+'\n'for p in members),encoding='ascii')
verify=(B/'tools/final-release-20261211/verify-coordinated-deployment-candidate.py').read_text()
start=verify.index("assert sys.argv[1:]");end=verify.index('assert not O.exists()',start)
verify=verify[:start]+"assert sys.argv[1:]==[]\nR=B/'releases/official-coordinated-deployment-20261211-r6'\nr2=True\nrevision='r7'\nO=B/'docs/verification/coordinated-production-payload-20261211-r7'\n"+verify[end:]
verify=verify.replace("['r3','r4','r5','r6']","['r3','r4','r5','r6','r7']").replace("['r4','r5','r6']","['r4','r5','r6','r7']")
p=B/'tools/final-release-20261211/verify-manual-photo-deployment.py';assert not p.exists();p.write_text(verify,encoding='utf-8')
print(json.dumps(dict(status='HELD_UNIFIED_PHOTO_DEPLOYMENT_PREPARED',files=len(rows),manifest_sha256=sha(R/'REVIEW-SHA256SUMS.txt'),payload_sha256=sha(R/'PRODUCTION-PAYLOAD.tar'),production_changed=False,configuration_active=False)))
