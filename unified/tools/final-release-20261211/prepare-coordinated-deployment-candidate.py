"""Freeze production-only files and a held deployment plan. Never contacts a host."""
from pathlib import Path, PurePosixPath
import hashlib,io,json,tarfile
B=Path(__file__).resolve().parents[2]
PREVIOUS=B/'releases/final-runtime-integration-20261211-r3'
R=B/'releases/official-coordinated-deployment-20261211-r1'
read=lambda p:json.loads(p.read_bytes())
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
encode=lambda value:(json.dumps(value,indent=2)+'\n').encode()
assert not R.exists(),'PRESERVE_COORDINATED_CANDIDATE'
assert sha(PREVIOUS/'REVIEW-SHA256SUMS.txt')=='3c74c5dc220df88f62cf814a25a5918578019e58a3ac31ed326c61e98c6a4a5b'
for line in(PREVIOUS/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
    pin,name=line.split('  ',1)
    assert sha(PREVIOUS/name)==pin,'HISTORICAL_REVIEW_CHANGED'
mail=read(B/'docs/verification/basic-admin-mail-correction-20261211-r1/RESULT.json')
assert mail['status']=='PASS'and len(mail['tests'])==5
for name,pin in mail['source_sha256'].items():assert sha(B/name)==pin,'TESTED_MAIL_CORRECTION_CHANGED'
assert b'"status":"PASS"'in(B/'docs/verification/integration-fixture-isolation-20261211.log').read_bytes().replace(b'\x00',b'')
compiled=read(B/'docs/verification/final-official-basic-20261211-r3/COMPILE.json')
assert compiled['status']=='FINAL_OFFICIAL_BASIC_ASSETS_COMPILE_PASS_NOT_DEPLOYED'
for row in read(B/'docs/verification/final-official-basic-20261211-r3/SOURCE-INVENTORY.json'):
    assert sha(B/'frontend'/row['path'])==row['sha256'],'ACCEPTED_FRONTEND_SOURCE_CHANGED'

inputs={};provenance={}
def add(name,p,origin):
    rel=PurePosixPath(name)
    assert not rel.is_absolute()and'..'not in rel.parts and name not in inputs
    assert p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(B.parents[2]),'PUBLIC_INPUT_CUSTODY_REQUIRED'
    assert not any(v.lower()in{'.env','.git','uploads','private','node_modules','tests','synthetic'}for v in rel.parts)
    assert p.suffix.lower()not in{'.jks','.keystore','.key','.apk','.sql','.env'}and'.private.'not in p.name.lower()
    raw=p.read_bytes()
    assert len(raw)<20*1024**2 and b'-----BEGIN PRIVATE KEY-----'not in raw and b'-----BEGIN RSA PRIVATE KEY-----'not in raw
    inputs[name]=raw;provenance[name]=origin

# Select existing reviewed runtime files; never publish the review/test directory.
prefixes=('backend/config/','backend/controllers/','backend/helpers/','backend/services/',
          'backend/routes/','backend/migrations/','backend/bin/','backend/cron/')
explicit={'backend/index.php','backend/unified-router.php','backend/composer.json','backend/composer.lock',
          'backend/integration/Profile.php','backend/integration/Authorization.php','backend/integration/router.php'}
corrections={'backend/integration/Authorization.php','backend/integration/router.php'}
for row in read(PREVIOUS/'SOURCE-INVENTORY.json'):
    name=row['source']
    if name in explicit or(name.startswith(prefixes)and name.endswith('.php')):
        assert not any(v in PurePosixPath(name).parts for v in ('tests','synthetic'))
        p=B/name
        if name not in corrections:assert sha(p)==row['sha256'],'UNREVIEWED_RUNTIME_DELTA'
        add(name,p,'held-reviewed-runtime'if name not in corrections else'affected-tested-correction')
assert explicit.issubset(inputs),'ENTRYPOINT_AND_LOCKS_REQUIRED'
for p in sorted((B/'backend/templates').glob('*.pdf')):add('backend/templates/'+p.name,p,'existing-original-template-not-issuance-approval')
assert all('backend/templates/'+n in inputs for n in ['barangay-business-clearance.pdf','certification.pdf','certificate-of-indigency.pdf'])

# Retain the exact installed/accepted locked dependency tree, without fetching
# packages or following arbitrary links. The source vendor junction is known.
vendor=(B/'backend/vendor').resolve()
assert vendor.is_dir()and vendor.is_relative_to(B.parents[2]),'EXISTING_VENDOR_CUSTODY_REQUIRED'
locked={p['name']:p for p in read(B/'backend/composer.lock')['packages']}
installed=read(vendor/'composer/installed.json')
actual={p['name']:p for p in installed['packages']}
assert set(actual)==set(locked)and not installed.get('packages-dev',[]),'EXACT_NON_DEV_DEPENDENCIES_REQUIRED'
for name,p in locked.items():
    assert p['version']==actual[name]['version']and p['source']['reference']==actual[name]['source']['reference'],'LOCKED_DEPENDENCY_REFERENCE_CHANGED'
allowed_vendor={PurePosixPath(name).parts[0]+'/'+PurePosixPath(name).parts[1]for name in locked}
for p in sorted(vendor.rglob('*')):
    if p.is_dir():continue
    rel=p.relative_to(vendor).as_posix()
    assert not p.is_symlink(),'NO_VENDOR_LINK_IN_RELEASE'
    parts=PurePosixPath(rel).parts
    if rel=='autoload.php'or parts[0]=='composer'or('/'.join(parts[:2])in allowed_vendor):
        if any(v.lower()in{'tests','.git','.github','examples','test'}for v in parts):continue
        add('backend/vendor/'+rel,p,'existing-locked-non-dev-dependency')

built=B/compiled['output_directory']
for p in sorted(built.rglob('*')):
    if p.is_dir():continue
    rel=p.relative_to(built)
    if 'empty-build-env'in rel.parts:continue
    assert p.suffix.lower()in{'.html','.js','.css','.svg','.png','.jpg','.jpeg','.webp','.ico','.woff','.woff2','.ttf'},'STATIC_PUBLIC_ASSET_ONLY'
    add('public/'+rel.as_posix(),p,'accepted-official-compiled-asset')
assert hashlib.sha256(inputs['public/index.html']).hexdigest()==compiled['index_sha256']
for row in compiled['assets']:assert hashlib.sha256(inputs['public'+row['route']]).hexdigest()==row['sha256']

R.mkdir();payload=R/'payload';payload.mkdir()
rows=[]
for name,raw in sorted(inputs.items()):
    p=payload/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
    rows.append({'path':name,'bytes':len(raw),'sha256':hashlib.sha256(raw).hexdigest(),'provenance':provenance[name]})
(R/'PAYLOAD-INVENTORY.json').write_bytes(encode({'schema':'oroconnect.production-payload.v1','files':len(rows),'inventory':rows}))
with tarfile.open(R/'PRODUCTION-PAYLOAD.tar','x',format=tarfile.USTAR_FORMAT)as tf:
    for row in rows:
        member=tarfile.TarInfo(row['path']);member.size=row['bytes'];member.mode=0o444;member.uid=member.gid=member.mtime=0
        tf.addfile(member,io.BytesIO(inputs[row['path']]))
sql=B/'docs/verification/final-migration-preflight-20261211-r1/REVIEW-ONLY-ADDITIVE-PDF.sql'
assert sha(sql)=='c1ac60694cee3eae866782149c616f02df7ce5b69f9c84744cc9cb49a70e56b7'
(R/'REVIEW-ONLY-ADDITIVE-PDF.sql').write_bytes(sql.read_bytes())
plan={'schema':'oroconnect.coordinated-deployment-plan.v1','status':'HELD_NO_PRODUCTION_EXECUTION_AUTHORIZATION',
      'host':'srv2145834','domain':'https://oroconnect.tech','api':'https://oroconnect.tech/api/index.php',
      'database':'oro_live_v2','services':['apache2.service','mariadb.service'],
      'production_base':'R11','new_backend_root':'/opt/oroconnect-official-release-20261211-final/backend',
      'new_public_root':'/opt/oroconnect-official-release-20261211-final/public',
      'private_root':'PRESERVE_EXISTING_APPROVED_PRIVATE_ROOT_AND_UPLOAD_BINDING',
      'payload_sha256':sha(R/'PRODUCTION-PAYLOAD.tar'),'payload_files':len(rows),
      'vhost_sha256':{'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663',
                     'oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'},
      'schema_read_only_compatibility':'PASS_OWNER_RETURN_NO_DDL_EXECUTED',
      'new_tables':['document_pdf_artifacts','document_pdf_heads','document_pdf_events'],
      'migration_sql_sha256':sha(sql),'migration_executed':False,
      'registration_enabled':False,'document_issuance_enabled':False,'sms_worker_enabled':False,
      'facial_verification_required':False,'private_configuration_included':False,
      'apk_included':False,'apk_publication':'ONLY_AFTER_FINAL_SIGNED_APK_PHYSICAL_ACCEPTANCE_AND_EXPLICIT_AUTHORIZATION',
      'required_receipts':['exact-reviewed-release-authorization','maintenance-writer-closure',
                          'current-encrypted-backup-integrity','isolated-restore-verification',
                          'fresh-compatible-pdf-schema-check','native-apache-private-runtime-acceptance',
                          'native-sms-dispatch-acceptance-or-explicitly-disabled-sms',
                          'final-apk-signer-checksum-and-physical-acceptance'],
      'policy_decisions':'docs/OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt',
      'rollback':'Restore R11 source and both Apache routes; retain committed records, new PDF tables/artifacts, private keys and delivery reservations. Never auto-DROP or restore live DB.',
      'production_changed':False,'automatic_retry':False}
(R/'DEPLOYMENT-PLAN.json').write_bytes(encode(plan))
(R/'DEPENDENCIES.json').write_bytes(encode({'status':'EXISTING_NON_DEV_LOCK_REFERENCE_MATCH',
    'packages':[{'name':name,'version':p['version'],'reference':p['source']['reference']}for name,p in sorted(locked.items())],
    'downloaded_packages':0,'installed_packages':0,'composer_lock_sha256':sha(B/'backend/composer.lock')}))
(R/'REVIEW-NOTES.txt').write_text('''OFFICIAL OROCONNECT COORDINATED DEPLOYMENT CANDIDATE - HELD
This contains actual runtime-only backend files, the accepted official frontend,
the three original PDF templates and the existing locked non-dev dependencies.
Tests, local inbox/identities/configs, demo web pages, tools and SQL execution
entry points are not public payload. Backend lives outside DocumentRoot; only
the official router is mapped through the preserved Apache API rewrite.

Two backend corrections follow the earlier held review: basic-scope admin OTP
uses the existing protected Gmail mail service, and test fixture loading is lazy
and explicitly restricted to isolated-development. They do not grant production
registration, evidence processing, financial access or SMS dispatch authority.

This packet is NOT authorized for deployment. There is no automatic apply script.
The exact private runtime artifacts/acceptance and release-window backup/restore
must exist before the final authorization and guarded cutover can be completed.
The SQL is review-only, three additive tables; no production statement ran.
No key, account, API/domain/database, Qwen configuration or signing identity is
replaced. The current SMS physical receipt is preserved; no extra SMS is sent.

Read docs/OFFICIAL-COORDINATED-CUTOVER-RUNBOOK-20261211.txt for the exact phases,
backup/restore scope, native-runtime acceptance boundaries and rollback limits.
The restored mobile candidate is separately reviewed code16, not yet built or
authorized. Preserve signed v15 and its source as historical acceptance evidence.
''',encoding='utf-8')
print(json.dumps({'status':'COORDINATED_PRODUCTION_PAYLOAD_PREPARED_VERIFICATION_PENDING',
    'files':len(rows),'payload_sha256':sha(R/'PRODUCTION-PAYLOAD.tar'),
    'test_or_private_payload_files':0,'production_changed':False,'sms_sent':0,'cloud_builds':0}))
