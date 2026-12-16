"""Check only the new inactive source binding against the sealed inventory."""
from pathlib import Path,PurePosixPath
import hashlib,json,re,sys
assert sys.argv[1:]in([],['--corrected-backend-r3'])
current=bool(sys.argv[1:]);B=Path(__file__).resolve().parents[2]
R=B/('releases/registration-activation-v16-20261211-r3'if current else'releases/registration-activation-v16-20261211-r2')
old=B/('releases/registration-activation-v16-20261211-r2'if current else'releases/registration-activation-v16-20261211-r1')
W=B/('releases/official-coordinated-deployment-20261211-r4'if current else'releases/official-coordinated-deployment-20261211-r3')
O=B/('docs/verification/registration-runtime-binding-check-20261211-r3.json'if current else'docs/verification/registration-runtime-binding-check-20261211-r2.json')
assert not O.exists(),'PRESERVE_RUNTIME_BINDING_CHECK'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(R/'REVIEW-SHA256SUMS.txt')==('fd535808a1e6fda517c94ab279404e9f189a104eb2146b79115540bff141c552'if current else'1cb83cbebf096435d068dd8b22f735cf8bf94a5452671c77f52273bcdfafb36a')
entries={}
for line in(R/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 digest,name=line.split('  ',1);p=R/name;rel=PurePosixPath(name)
 assert not rel.is_absolute()and'..'not in rel.parts and name not in entries
 assert p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(R)and sha(p)==digest
 entries[name]=digest
assert len(entries)==15 and set(entries)=={p.relative_to(R).as_posix()for p in R.rglob('*')if p.is_file()and p.name!='REVIEW-SHA256SUMS.txt'}
assert sha(W/'REVIEW-SHA256SUMS.txt')==('459bff8209f81c9465250cb685d125a675f3b6d4a68c290b61fb5b4d3de6a1d4'if current else'14ddbe0eea116e160556722204db127e0be1eab6bd944a44a707ab8bca328c18')
sealed=dict((name,digest)for digest,name in(line.split('  ',1)for line in(W/'REVIEW-SHA256SUMS.txt').read_text().splitlines()))
assert sealed['PAYLOAD-INVENTORY.json']==sha(W/'PAYLOAD-INVENTORY.json')
inventory=json.loads((W/'PAYLOAD-INVENTORY.json').read_bytes())
expected={v['path']:v['sha256']for v in inventory['inventory']if not v['path'].endswith('.sql')};assert len(expected)==665
actual={}
manifest=R/'BASIC-RUNTIME-SOURCE-SHA256SUMS.txt';assert b'\r'not in manifest.read_bytes()
for line in manifest.read_text().splitlines():
 assert re.fullmatch(r'[a-f0-9]{64}  [A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*',line)
 digest,name=line.split('  ',1);assert name not in actual and'..'not in PurePosixPath(name).parts and not name.endswith('.sql')
 actual[name]=digest
assert actual==expected
digest=sha(manifest)
for name in ['basic','notices','profiles','retention','masterlist']:
 assert(R/('drafts/'+name+'.DRAFT.json')).read_bytes()==(old/('drafts/'+name+'.DRAFT.json')).read_bytes()
release=json.loads((R/'drafts/release.DRAFT.json').read_bytes());old_release=json.loads((old/'drafts/release.DRAFT.json').read_bytes())
assert release['source_manifest_sha256']==digest;release['source_manifest_sha256']=None;old_release['source_manifest_sha256']=None;assert release==old_release
config=json.loads((R/'PRIVATE-CONFIGURATION-CHANGESET.DRAFT.json').read_bytes());old_config=json.loads((old/'PRIVATE-CONFIGURATION-CHANGESET.DRAFT.json').read_bytes())
assert config['intended_after_approval']['source_manifest']['sha256']==digest
config['intended_after_approval']['source_manifest']['sha256']=None;old_config['intended_after_approval']['source_manifest']['sha256']=None
if current:
 assert config['preserve_existing_values'][-1]=='preserved_admin_statuses exact existing mapping only;no expanded staff or identity-review grant'
 config['preserve_existing_values'].pop()
assert config==old_config
prior=json.loads((B/'docs/verification/registration-activation-packet-check-20261211-r1.json').read_bytes())
assert prior['actual_php_draft_denial']['checks']==39
result={'status':'INACTIVE_REGISTRATION_RUNTIME_BINDING_CHECK_PASS','packet':R.relative_to(B).as_posix(),'manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'packet_files_verified':15,'runtime_entries_match_sealed_payload_inventory':665,
 'source_manifest_sha256':digest,'five_policy_drafts_byte_identical':True,'only_release_config_digest_and_review_notes_extended':True,
 'prior_39_inactive_draft_denial_checks_reused':True,'approval_or_acceptance_added':False,'existing_apk_backend_sources_changed':False,
 'native_runtime_tested':False,'private_configuration_loaded':False,'production_changed':False,'new_builds':0,'emails_sent':0,'sms_sent':0}
O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps(result))
