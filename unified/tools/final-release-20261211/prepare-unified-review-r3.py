"""Freeze coordinated public source/assets/migration review. Never deploys."""
from pathlib import Path,PurePosixPath
import hashlib,json
B=Path(__file__).resolve().parents[2];R=B/'releases/final-runtime-integration-20261211-r3';D=B/'docs'
receipt=D/'verification/FINAL-RUNTIME-INTEGRATION-REVIEW-20261211-r3.json'
assert not R.exists()and not receipt.exists(),'PRESERVE_REVIEW_SNAPSHOT'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
names={v['source']for v in json.loads((B/'releases/final-runtime-integration-20261211-r2/SOURCE-INVENTORY.json').read_bytes())}
for directory in ['backend/config','backend/controllers','backend/helpers','backend/integration','backend/services','backend/migrations','backend/bin','backend/cron','backend/routes','backend/templates','backend/tests','frontend/src']:
    for p in (B/directory).rglob('*'):
        if p.is_file()and p.suffix in {'.php','.json','.js','.jsx','.css','.ts','.tsx','.txt','.html'}:names.add(p.relative_to(B).as_posix())
for p in (B/'tools/final-release-20261211').glob('*'):
    if p.is_file()and p.suffix in {'.py','.cjs','.php'}:names.add(p.relative_to(B).as_posix())
names.update([
 'frontend/vitest.config.js','tools/build-final-official-basic-r3.cjs','tools/local-development/run-final-official-basic-compile-r3.py',
 'docs/FINAL-COORDINATED-RELEASE-PROGRESS-20261211.txt','docs/FINAL-OFFICIAL-V15-BUILD-CONTINUATION-20261211.txt',
 'docs/verification/official-coordinated-release-current-20261211.json',
 'docs/verification/basic-existing-storage-20261211-r1/RESULT.json',
 'docs/verification/final-migration-preflight-20261211-r1/RESULT.json',
 'docs/verification/final-admin-queue-states-20261211-r1/RECONCILED-RESULT.json',
 'docs/verification/final-admin-queue-states-20261211-r2/RESULT.json',
 'docs/verification/final-official-basic-20261211-r3/COMPILE.json',
 'docs/verification/final-official-basic-20261211-r3/SOURCE-INVENTORY.json',
 'docs/verification/final-official-ui-20261211-r3/RESULT.json',
 'docs/verification/final-official-ui-20261211-r4/RESULT.json',
 'docs/verification/final-official-ui-20261211-r4/390-registration-intake.png',
 'docs/verification/final-official-ui-20261211-r4/1440-registration-intake-invalid.png',
 'docs/verification/final-official-build-tooling-r3-sealed-20261211.json',
 'docs/verification/final-official-build-tooling-r3-sealed-gate-20261211.json',
 'docs/verification/official-v15-preflight-path-stop-20261211-r1.json',
])
source=[]
for name in sorted(names):
    rel=PurePosixPath(name);p=B/name
    assert not rel.is_absolute()and'..'not in rel.parts and p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(B)
    assert not any(v.lower()in{'.env','uploads','private','node_modules','vendor','.git'}for v in rel.parts)
    assert '.private.'not in p.name.lower()and p.suffix.lower()not in{'.apk','.jks','.keystore','.sql','.env'}
    raw=p.read_bytes();assert len(raw)<8*1024**2 and b'-----BEGIN PRIVATE KEY-----\n'not in raw and b'-----BEGIN RSA PRIVATE KEY-----\n'not in raw
    source.append({'source':name,'copy':'review-source/'+name,'bytes':len(raw),'sha256':hashlib.sha256(raw).hexdigest()})
R.mkdir()
for row in source:
    p=R/row['copy'];p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes((B/row['source']).read_bytes());assert sha(p)==row['sha256']
(R/'SOURCE-INVENTORY.json').write_text(json.dumps(source,indent=2)+'\n')
c=json.loads((D/'verification/final-official-basic-20261211-r3/COMPILE.json').read_bytes());built=B/c['output_directory']
for name,digest in [('index.html',c['index_sha256'])]+[(v['route'].lstrip('/'),v['sha256'])for v in c['assets']]:
    assert sha(built/name)==digest;p=R/'held-official-assets'/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes((built/name).read_bytes())
sql=D/'verification/final-migration-preflight-20261211-r1/REVIEW-ONLY-ADDITIVE-PDF.sql'
assert sha(sql)=='c1ac60694cee3eae866782149c616f02df7ce5b69f9c84744cc9cb49a70e56b7'
(R/'REVIEW-ONLY-ADDITIVE-PDF.sql').write_bytes(sql.read_bytes())
build=json.loads((B/'releases/android-final-v15-20261211-r3/BUILD-SUBMISSION.json').read_bytes())
components={'status':'COORDINATED_UNIFIED_REVIEW_NOT_DEPLOYMENT_AUTHORIZATION','website_api':c['api'],'website_assets':c['assets'],
 'android_build_id':build['builds'][0]['id'],'android_version_code':15,
 'android_review_sha256':sha(B/'releases/android-final-v15-20261211-r3/REVIEW-SHA256SUMS.txt'),
 'android_source_inventory_sha256':build['source_inventory_sha256'],'one_cloud_build_submitted':True,
 'source_files':len(source),'private_configuration_included':False,'database_dump_included':False,
 'native_production_registration_accepted':False,'native_private_sms_dispatch_accepted':False,
 'production_registration_activation_authorized':False,'approved_document_policy_present':False,
 'existing_domain':'https://oroconnect.tech','existing_database':'oro_live_v2','existing_android_package':'com.oroconnect.mobile',
 'original_signer_sha256':'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
 'production_changed':False,'deployment_operator_included':False,'production_deployable':False}
(R/'COORDINATED-COMPONENTS.json').write_text(json.dumps(components,indent=2)+'\n')
(R/'REVIEW-NOTES.txt').write_text('''COORDINATED OFFICIAL OROCONNECT - HELD SOURCE/ASSET/MIGRATION REVIEW
Existing website,API,database,accounts,package and signer. No defense architecture.
Read review-source/docs/FINAL-COORDINATED-RELEASE-PROGRESS-20261211.txt first.
This is NOT a web root or executable deployment operator. Do not publish tests,
integration tools,review receipts or source inventory as public production routes.
Original physical v14 and service/photo/SMS/Gmail/PDF/history evidence is retained.
One authorized v15 cloud build exists;this packet starts no build and cannot retry.

Latest changes: basic runtime reuses existing protected uploads storage;four
affected backend suites PASS. Additive PDF preflight28 fixture checks PASS;native
schema inspection/DDL unexecuted. Registration queue loading/empty/error/explicit
refresh and malformed response handling;17 affected mounted tests PASS. Actual
official compiled1440/390 browser checks PASS with fictional intercepted replies,
zero real requests/writes/render exceptions/overflow. Two screenshots inspected.
Earlier22-suite evidence applies only to unchanged source;do not inflate counts.
Native approved basic registration and full private SMS dispatch are NOT accepted
by fixture tests,static checks,one native usage GET or generic physical SMS alone.

Compiled official assets are held under held-official-assets. No APK,private key,
live policy/configuration,database dump or dependency installation is included.
REVIEW-ONLY-ADDITIVE-PDF.sql contains schema statements only;it has not been run.
Preserve all tables/records/PDF bytes across source rollback. No destructive DDL.
Unapproved registration/issuance remains disabled;fictional policies are not real
approval. Facial processing stays optional. Final physical,policy/runtime,backup/
restore and ONE consolidated deployment/publication authorization remain required.
''',encoding='utf-8')
(R/'DEPLOYMENT-SEQUENCE.HELD.txt').write_text('''HELD COORDINATED CUTOVER - NO PRODUCTION EXECUTION AUTHORITY
1. Verify this snapshot manifest and exact public dependency locks. Preserve R11,
   current Apache routing,existing uploads/accounts/records and Qwen safeguards.
2. Verify the finished one authorized v15 APK: original package/signer,code15,
   checksum,official embedded API/basic scope,native camera and cookie linkage.
   Physically accept upgrade from v14 and affected resident/basic workflows.
3. Review the ONE institutional decision list. Keep real registration/issuance
   disabled unless their actual approvals,reviewers/notices/custody are supplied.
   Never substitute local fictional policies or automatically approve identity.
4. Accept approved native Apache/PHP basic composition: HTTPS/origin/CSRF/session,
   source pins,Tesseract/Gmail,existing private uploads/encryption/mail quotas,
   Masterlist/duplicate rules,manual decisions/activation/login. No face requirement.
5. Accept private native TextBee service dispatch against committed IDs,scoped
   recipients/consent,source/key/device binding and durable quota/idempotency ledger.
   No extra live SMS without distinct test authorization. No retry of unknown sends.
6. Read-only inspect current oro_live_v2 table engines/ID types/existing PDF tables
   with DocumentPdfMigrationPreflight. Any existing/partial PDF schema requires
   exact review. Do not rely on IF NOT EXISTS as compatibility evidence.
7. At the authorized release window,make/verify CURRENT private database,uploads,
   evidence,configuration and source backups. Verify isolated restore,not live DB.
8. Request ONE consolidated authorization for exact website/backend source/assets,
   reviewed additive migrations,approved private runtime/SMS configuration and
   official APK replacement. Development/build authority is not deployment approval.
9. Only after approval,stage immutable production-only files/dependencies outside
   the public root,validate source/config/PHP/Apache and current vhost guards,and
   execute only compatible approved additive PDF DDL. No database reset/record edit.
10. Guarded atomic Apache cutover;preserve existing domain/API/database/signing
    identity/admin accounts. Do not install Nginx/PHP-FPM or restart Qwen. Activate
    only accepted/authorized services and retain Gmail/in-app channels separately.
11. On failed critical checks,restore prior routing/source while retaining all new
    records/PDF tables. No DROP or blind live database restore. Preserve failure.
12. Verify authorized existing records,roles,PDF/evidence permissions,notification
    ownership and resident statistics. After physical acceptance AND publication
    approval,replace the existing stable APK download and verify external bytes,
    package/code/certificate/checksum. Update notices accurately after publication.
''',encoding='utf-8')
files=sorted(p for p in R.rglob('*')if p.is_file())
manifest=R/'REVIEW-SHA256SUMS.txt';manifest.write_text(''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in files),encoding='utf-8',newline='\n')
for row in source:assert sha(B/row['source'])==row['sha256'],'SOURCE_CHANGED_DURING_REVIEW'
for line in manifest.read_text().splitlines():
    digest,name=line.split('  ',1);assert sha(R/name)==digest
result={'status':'COORDINATED_SOURCE_ASSET_MIGRATION_REVIEW_FROZEN_NOT_DEPLOYABLE','path':R.relative_to(B).as_posix(),'manifest_sha256':sha(manifest),
 'public_review_source_files':len(source),'manifest_files':len(files),'bytes':sum(p.stat().st_size for p in files)+manifest.stat().st_size,
 'android_build_id':build['builds'][0]['id'],'new_eas_builds_by_packet':0,'new_live_sms':0,
 'official_assets_browser_accepted_fictional_only':True,'private_configuration_included':False,'schema_ddl_executed':False,'production_changed':False,'production_deployable':False}
receipt.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
