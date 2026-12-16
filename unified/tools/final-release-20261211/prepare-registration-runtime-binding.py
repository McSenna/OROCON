"""Add a real source binding to inactive registration drafts; no server access."""
from pathlib import Path,PurePosixPath
import hashlib,json,re,shutil,tarfile
B=Path(__file__).resolve().parents[2];old=B/'releases/registration-activation-v16-20261211-r1';R=B/'releases/registration-activation-v16-20261211-r2'
assert not R.exists(),'PRESERVE_RUNTIME_BINDING_REVIEW'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(old/'REVIEW-SHA256SUMS.txt')=='b468315409d556f0ca0e970716cd9a91d3b10247896aa3e3f4018582cc2e2880'
proof=json.loads((B/'docs/verification/registration-activation-packet-check-20261211-r1.json').read_bytes());assert proof['status']=='REGISTRATION_ACTIVATION_REVIEW_PACKET_CHECK_PASS'
payload=B/'releases/official-coordinated-deployment-20261211-r3/PRODUCTION-PAYLOAD.tar'
assert sha(payload)=='c3f8b06d2dd92f017eb06ca1f2b811f48069c973cd48619abea8e6a5e8c214ec'
rows={};excluded=[]
with tarfile.open(payload,'r:')as archive:
 for entry in archive:
  name=entry.name;path=PurePosixPath(name)
  assert entry.isfile()and not path.is_absolute()and'..'not in path.parts and name not in rows
  assert re.fullmatch(r'[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*',name)
  # The actual private policy manifest forbids SQL/keystores/APKs and .env.
  if path.suffix.lower()=='.sql':excluded.append(name);continue
  assert not name.startswith('.')and path.name!='.env'and path.suffix.lower()not in{'.apk','.jks','.keystore'}
  stream=archive.extractfile(entry);h=hashlib.sha256()
  for block in iter(lambda:stream.read(1024*1024),b''):h.update(block)
  rows[name]=h.hexdigest()
assert len(rows)+len(excluded)==666
for name in ['backend/services/BasicRegistrationProductionPolicy.php','backend/services/BasicRegistrationPrivatePolicy.php','backend/services/BasicRegistrationProductionRuntime.php','backend/integration/router.php','backend/integration/Authorization.php']:
 assert name in rows and rows[name]==sha(B/name)
shutil.copytree(old,R)
manifest=R/'BASIC-RUNTIME-SOURCE-SHA256SUMS.txt'
manifest.write_text(''.join(rows[n]+'  '+n+'\n'for n in sorted(rows)),encoding='utf-8',newline='\n')
digest=sha(manifest)
for name in ['drafts/release.DRAFT.json','PRIVATE-CONFIGURATION-CHANGESET.DRAFT.json']:
 p=R/name;v=json.loads(p.read_bytes())
 if name.startswith('drafts/'):v['source_manifest_sha256']=digest
 else:v['intended_after_approval']['source_manifest']['sha256']=digest
 p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8',newline='\n')
record={'status':'EXACT_REVIEWED_PAYLOAD_SOURCE_BINDING_PREPARED_NOT_DEPLOYED','source_manifest_sha256':digest,'source_members':len(rows),'sql_metadata_excluded_by_private_manifest_contract':excluded,'source_bytes_changed':False,
 'previous_review':old.relative_to(B).as_posix(),'previous_manifest_sha256':sha(old/'REVIEW-SHA256SUMS.txt'),'previous_inactive_draft_denial_checks':39,'draft_validation_reused_unchanged_denials':True,
 'policy_approvals_present':False,'server_paths_and_acceptance_pending':True,'production_changed':False,'new_builds':0}
(R/'RUNTIME-BINDING-REVIEW.json').write_text(json.dumps(record,indent=2)+'\n',encoding='utf-8')
readme=R/'README.txt';text=readme.read_text();text+='''
CURRENT SOURCE-BINDING REVISION
BASIC-RUNTIME-SOURCE-SHA256SUMS.txt is derived from the exact reviewed production
payload, with backend/... and public/... paths relative to the release root.
Install its finalized private copy outside DocumentRoot only under authorization.
The corresponding real source digest is populated in the inactive release/config
drafts. No approval, acceptance, reviewer, expiry, path or secret was invented.
SQL metadata is deliberately excluded by the private-policy manifest contract;
the original exact payload still retains it. Its reviewed hash/DDL authority is
separate. Neither source verification nor this packet grants migration authority.
The original inactive draft packet and its39 denial checks remain preserved.
''';readme.write_text(text,encoding='utf-8',newline='\n')
(R/'REVIEW-SHA256SUMS.txt').unlink()
allrows=[]
for p in sorted(R.rglob('*')):
 if p.is_file():allrows.append(sha(p)+'  '+p.relative_to(R).as_posix()+'\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(allrows),encoding='utf-8',newline='\n')
record.update(current_review=R.relative_to(B).as_posix(),current_manifest_sha256=sha(R/'REVIEW-SHA256SUMS.txt'),packet_members=len(allrows))
(B/'docs/verification/registration-runtime-binding-20261211-r2.json').write_text(json.dumps(record,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':record['status'],'packet':record['current_review'],'packet_members':len(allrows),'source_members':len(rows),'manifest_sha256':record['current_manifest_sha256'],'production_changed':False,'new_builds':0}))
