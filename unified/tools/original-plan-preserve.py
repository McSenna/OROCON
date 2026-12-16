"""Preserve only files to be edited; verify the complete accepted checkpoint first."""
from pathlib import Path
import hashlib,json,zipfile
r=Path(__file__).resolve().parents[1]
pin='ae3ac09ea238a24b18718fe659fd87fc6d86ba9229d14f8d27cfaf54d6273f4f'
def sha(p):
    with p.open('rb') as f:return hashlib.file_digest(f,'sha256').hexdigest()
m=r/'SHA256SUMS.txt';assert sha(m)==pin
rows=[x.split('  ',1)for x in m.read_text(encoding='utf-8').splitlines()];assert len(rows)==2104
for h,n in rows:
    p=r/n;assert p.resolve().is_relative_to(r)and sha(p)==h,n
paths=['SHA256SUMS.txt','CHECKPOINT-GAP-CLOSURE-20261204.json',
 'backend/services/UnifiedServerAuthority.php','docs/ENGINEERING-REQUIREMENT-CLOSURE.csv',
 'docs/MASTER-COMPLETION.csv','docs/OWNER-EXTERNAL-ACTIONS.txt','docs/REGISTRATION-CAPABILITIES.csv']
p=r/'docs/checkpoints/original-plan-before-20261204.zip'
with zipfile.ZipFile(p,'x',compression=zipfile.ZIP_DEFLATED)as z:
    for name in paths:z.write(r/name,name)
with zipfile.ZipFile(p)as z:assert z.testzip()is None
v={'status':'PASS','verified_manifest_entries':2104,'manifest_sha256':pin,
 'archive_sha256':sha(p),'preserved_paths':paths,'scope':'Before bytes of every existing file permitted to change in this task; all other pinned bytes retained in place.',
 'production_operations':0,'services_started':0}
(r/'docs/checkpoints/original-plan-before-VERIFIED.json').open('x',encoding='utf-8').write(json.dumps(v,indent=2)+'\n')
print(json.dumps(v))
