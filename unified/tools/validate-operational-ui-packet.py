"""Validate the frozen three-file packet without executing its operator."""
from pathlib import Path
import ast,hashlib,json,tarfile
base=Path(__file__).resolve().parents[1]
r=base/'releases/production-operational-ui-20261209-r1'
sha=lambda b:hashlib.sha256(b).hexdigest()
p=json.loads((r/'PREPARATION.json').read_bytes())
assert sha((r/'REVIEW-SHA256SUMS.txt').read_bytes())==p['review_sha256']
assert sha((r/'STAGE-AND-APPLY.COMMAND.txt').read_bytes())==p['command_sha256']
assert sha((r/'patch.tar').read_bytes())==p['archive_sha256']
review={name:pin for pin,name in (x.split('  ',1)for x in (r/'REVIEW-SHA256SUMS.txt').read_text().splitlines())}
for name,pin in review.items():assert sha((r/name).read_bytes())==pin
with tarfile.open(r/'patch.tar')as t:
    assert set(t.getnames())==set(review)|{'REVIEW-SHA256SUMS.txt'}
    for m in t:
        assert m.isfile()and m.uid==m.gid==0 and m.mode==0o400
        assert t.extractfile(m).read()==(r/m.name).read_bytes()
inventory=json.loads((r/'BASE-SOURCE-INVENTORY.json').read_bytes());assert len(inventory)==635
assert sha((r/'BASE-SOURCE-INVENTORY.json').read_bytes())==p['base_manifest_sha256']
patches=json.loads((r/'PATCH-INVENTORY.json').read_bytes())
assert len(patches)==3 and all(x['path'].startswith('public/')for x in patches)
tree=ast.parse((r/'operator.py').read_text());values={}
for n in tree.body:
    if isinstance(n,ast.Assign)and isinstance(n.targets[0],ast.Name):
        try:values[n.targets[0].id]=ast.literal_eval(n.value)
        except ValueError:pass
assert values['BASE_MANIFEST']==p['base_manifest_sha256']
source=(r/'operator.py').read_text()
for value in ["BASE=Path('/opt/oroconnect-official-release-20261209-r7')","NEXT=Path('/opt/oroconnect-official-release-20261209-r8')","CUTOVER=Path('/root/oroconnect-backups/official-admin-integration-20261209-r2')","len(patches)==3",'IDENTITY_POLICY_RESTRICTIONS_REQUIRED','PRIOR_ROUTING_RESTORED_NO_DATABASE_RESTORE']:
    assert value in source,value
assert 'subprocess'not in (r/'RUN-SHEET.txt').read_text()
result={'status':'FROZEN_OPERATIONAL_UI_PACKET_SCOPE_AND_INTEGRITY_PASS','archive_members':len(review)+1,'application_files':3,'base_files':635,'database_payload':False,'sealed_review_sha256':p['review_sha256'],'no_production_execution':True}
(r/'LOCAL-VALIDATION.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
print(json.dumps(result))
