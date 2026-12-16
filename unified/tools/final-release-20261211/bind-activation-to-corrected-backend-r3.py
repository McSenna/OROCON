"""Rebind inactive activation drafts to the affected-tested backend revision."""
from pathlib import Path
import hashlib,json,shutil
B=Path(__file__).resolve().parents[2];P=B/'releases/registration-activation-v16-20261211-r2';R=B/'releases/registration-activation-v16-20261211-r3';W=B/'releases/official-coordinated-deployment-20261211-r4'
assert not R.exists(),'PRESERVE_ACTIVATION_REVISION'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(P/'REVIEW-SHA256SUMS.txt')=='1cb83cbebf096435d068dd8b22f735cf8bf94a5452671c77f52273bcdfafb36a'
assert sha(W/'REVIEW-SHA256SUMS.txt')=='459bff8209f81c9465250cb685d125a675f3b6d4a68c290b61fb5b4d3de6a1d4'
proof=json.loads((B/'docs/verification/coordinated-production-payload-20261211-r5/RESULT.json').read_bytes());assert proof['status']=='PASS'
shutil.copytree(P,R)
inventory=json.loads((W/'PAYLOAD-INVENTORY.json').read_bytes())['inventory'];source={v['path']:v['sha256']for v in inventory if not v['path'].endswith('.sql')};assert len(source)==665
manifest=R/'BASIC-RUNTIME-SOURCE-SHA256SUMS.txt';manifest.write_text(''.join(source[n]+'  '+n+'\n'for n in sorted(source)),encoding='utf-8',newline='\n');digest=sha(manifest)
for name in ['drafts/release.DRAFT.json','PRIVATE-CONFIGURATION-CHANGESET.DRAFT.json']:
 p=R/name;v=json.loads(p.read_bytes())
 if name.startswith('drafts/'):v['source_manifest_sha256']=digest
 else:
  v['intended_after_approval']['source_manifest']['sha256']=digest
  v['preserve_existing_values'].append('preserved_admin_statuses exact existing mapping only;no expanded staff or identity-review grant')
 p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8',newline='\n')
p=R/'RELEASE-COMPONENTS.json';v=json.loads(p.read_bytes());v['backend_admin'].update(directory=W.relative_to(B).as_posix(),manifest_sha256=sha(W/'REVIEW-SHA256SUMS.txt'),payload_sha256=sha(W/'PRODUCTION-PAYLOAD.tar'))
p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
p=R/'RUNTIME-BINDING-REVIEW.json';v=json.loads(p.read_bytes());v.update(source_manifest_sha256=digest,previous_review=P.relative_to(B).as_posix(),previous_manifest_sha256=sha(P/'REVIEW-SHA256SUMS.txt'),backend_review=W.relative_to(B).as_posix(),backend_changed_runtime_members=['backend/services/OfficialStaffCompatibility.php','backend/services/BasicRegistrationProductionPolicy.php'],new_native_acceptance_claimed=False)
p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
p=R/'README.txt';text=p.read_text();text+='''
CURRENT R3 ACTIVATION REVIEW
The source binding now targets official-coordinated-deployment-20261211-r4.
Its two affected-tested runtime changes preserve the exact existing staff
compatibility mapping when basic registration is admitted. No identity-review
permission is granted. Reviewer accounts still need explicit assignment and
verified administrator status. Five policy artifacts remain byte-identical,
unapproved and inactive. Signed v16 is unchanged; no rebuild is needed.
''';p.write_text(text,encoding='utf-8')
(R/'REVIEW-SHA256SUMS.txt').unlink()
rows=[]
for p in sorted(R.rglob('*')):
 if p.is_file():rows.append(sha(p)+'  '+p.relative_to(R).as_posix()+'\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(rows),encoding='utf-8',newline='\n')
out={'status':'INACTIVE_ACTIVATION_REBOUND_TO_CORRECTED_BACKEND','packet':R.relative_to(B).as_posix(),'manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'backend_review':W.relative_to(B).as_posix(),'backend_manifest_sha256':sha(W/'REVIEW-SHA256SUMS.txt'),'source_manifest_sha256':digest,'source_members':665,'policy_artifacts_changed':False,'institutional_approval_added':False,'public_registration_enabled':False,'new_builds':0,'production_changed':False}
(B/'docs/verification/registration-corrected-backend-binding-20261211-r3.json').write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8');print(json.dumps(out))
