"""Freeze reviewed public source only;no executable cutover or EAS admission."""
from pathlib import Path,PurePosixPath
import hashlib,io,json,sys,tarfile
assert sys.argv[1:]in [[],['--screen-acceptance-r2']],'KNOWN_LOCAL_REVIEW_REQUIRED'
revision='r2'if sys.argv[1:]else'r1'
B=Path(__file__).resolve().parents[1];O=B/('releases/consolidated-local-review-20261210-'+revision)
assert not O.exists(),'PRESERVE_EXISTING_SOURCE_REVIEW'
checkpoint=json.loads((B/'docs/verification/local-baseline-20261209/ADMIN-REDESIGN-CHECKPOINT.json').read_text())
assert checkpoint['passed_distinct_assertions']==checkpoint['frontend_distinct_assertions'],'FRONTEND_REVIEW_REQUIRED'
inventory=json.loads((B/'docs/verification/local-baseline-20261209/SOURCE-INVENTORY.json').read_text())
assert isinstance(inventory,list)and len(inventory)>1000,'CONSOLIDATED_SOURCE_INVENTORY_REQUIRED'
for file in sorted((B/'tools/local-development').iterdir()):
 if file.is_file()and file.suffix in ['.py','.php','.cjs','.cmd']:
  raw=file.read_bytes();inventory.append({'path':file.relative_to(B).as_posix(),'bytes':len(raw),'sha256':hashlib.sha256(raw).hexdigest()})
inventory=sorted(inventory,key=lambda r:r['path'])
O.mkdir();archive=O/'PUBLIC-SOURCE-REVIEW.tar'
with tarfile.open(archive,'x',format=tarfile.PAX_FORMAT)as tar:
 for row in inventory:
  name=row['path'];rel=PurePosixPath(name);file=B.joinpath(*rel.parts)
  assert not rel.is_absolute()and'..'not in rel.parts and not file.is_symlink()and file.resolve().is_relative_to(B),'SOURCE_CUSTODY_REQUIRED'
  assert file.suffix.lower()not in ['.apk','.jks','.keystore','.gpg','.db','.key']and not name.endswith('.env'),'NO_PRIVATE_OR_RELEASE_ARTIFACTS_ALLOWED'
  raw=file.read_bytes();assert len(raw)==row['bytes']and hashlib.sha256(raw).hexdigest()==row['sha256'],'CURRENT_SOURCE_INVENTORY_REQUIRED'
  info=tarfile.TarInfo(name);info.size=len(raw);info.mode=0o444;info.mtime=0;info.uid=info.gid=0;tar.addfile(info,io.BytesIO(raw))
release={'status':'CONSOLIDATED_LOCAL_SOURCE_REVIEW_HELD_NOT_DEPLOYABLE','source_files':len(inventory),'source_archive_sha256':hashlib.file_digest(archive.open('rb'),'sha256').hexdigest(),
 'original_package':'com.oroconnect.mobile','planned_corrected_version_code':12,'original_signer_sha256':'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
 'official_api':'https://oroconnect.tech/api/index.php','production_preserved':'R11','new_eas_builds':0,
 'local_compiled_assets_must_never_be_published':True,'cutover_operator_included':False,'production_credentials_included':False,'database_or_identity_records_included':False,
 'acceptance_matrix':'docs/FINAL-MODULE-ACCEPTANCE.json','engineering_checkpoint':'docs/verification/local-baseline-20261209/ADMIN-REDESIGN-CHECKPOINT.json',
 'evidence_pins':{name:hashlib.sha256((B/name).read_bytes()).hexdigest()for name in ['AUTHORITATIVE-BASELINE.json','docs/FINAL-MODULE-ACCEPTANCE.json','docs/verification/local-baseline-20261209/ADMIN-REDESIGN-CHECKPOINT.json','docs/verification/local-development-20261210/LOCAL-ADMIN-REDESIGN-R2-READINESS.json']},
 'release_gates':['Actual v11 native crash diagnosis and demonstrated correction','Version12 native configuration/Doctor and available runtime verification','Separately authorized reviewed free-plan build only when ready','Original package/signer/digest verification and actual startup/device acceptance','Consolidated official-endpoint build/deployment review and guarded live acceptance','Institutional identity and document-policy activation remain separately restricted']}
if revision=='r2':
 mobile='docs/verification/local-development-20261210/ACTUAL-MOBILE-SCREEN-INTEGRATION.json'
 assert json.loads((B/mobile).read_text())['executed_checks']==37,'ACTUAL_MOBILE_SCREEN_CHECKPOINT_REQUIRED'
 release.update(previous_local_review_preserved='releases/consolidated-local-review-20261210-r1',actual_mobile_screen_checkpoint=mobile)
 for name in [mobile,'docs/verification/local-development-20261210/MOBILE-SCREEN-HTTP-r1.json','docs/verification/local-development-20261210/MOBILE-DOCUMENT-SCREEN-HTTP-r4.json']:
  release['evidence_pins'][name]=hashlib.sha256((B/name).read_bytes()).hexdigest()
 evidence=O/'EVIDENCE';evidence.mkdir()
 for name,pin in release['evidence_pins'].items():
  raw=(B/name).read_bytes();assert hashlib.sha256(raw).hexdigest()==pin;(evidence/Path(name).name).write_bytes(raw)
(O/'REVIEW.json').write_text(json.dumps(release,indent=2)+'\n',encoding='utf-8')
(O/'SOURCE-INVENTORY.json').write_text(json.dumps(inventory,indent=2)+'\n',encoding='utf-8')
(O/'RUN-SHEET.txt').write_text('LOCAL SOURCE REVIEW ONLY - NO DEPLOYMENT OR CLOUD BUILD COMMAND\n\nThis packet freezes the consolidated public application source. It contains no production data,private accounts,keys or credentials. Existing synthetic testing source remains private maintenance tooling and is excluded from production navigation.\n\nR11 and its verified backups/rollback evidence remain authoritative. No migration,restore,model benchmark or production switch is requested. Review scheduled-email DDL and private runtime/unit/policy activation separately;the dispatcher remains disabled.\n\nThe current compiled localhost UI uses a loopback API and must never be copied to production. Generate and verify one official-endpoint frontend only after consolidated admission. No version12 release is approved or ready while the actual Android startup defect is unconfirmed. Retain the crash notice and original diagnostic APK.\n\nAfter native diagnosis and adequate verification,request one explicitly approved free-plan version12 build using the existing project,package and signer. Verify the actual resulting APK and physical startup before official publication. Prepare the exact guarded deployment/rollback commands against then-current production custody;do not reuse historical operators blindly. Never restore an older database over newer resident records.\n',encoding='utf-8')
files=sorted(p for p in O.rglob('*')if p.is_file());(O/'REVIEW-SHA256SUMS.txt').write_text(''.join(hashlib.sha256(p.read_bytes()).hexdigest()+'  '+p.relative_to(O).as_posix()+'\n'for p in files),encoding='ascii')
print(json.dumps({k:v for k,v in release.items()if k in ['status','source_files','source_archive_sha256','production_preserved','new_eas_builds']}))
