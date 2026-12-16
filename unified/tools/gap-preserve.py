"""Verify and preserve the accepted 1956 checkpoint, offline and once only."""
from pathlib import Path
import hashlib,json,zipfile
r=Path(__file__).resolve().parents[1]
def sha(p):
    h=hashlib.sha256()
    with p.open('rb') as f:
        for b in iter(lambda:f.read(1048576),b''): h.update(b)
    return h.hexdigest()
m=r/'SHA256SUMS.txt';pin='3b58ba17647e4339b4076ac0ad40a66bcb44ff2c9f1461ead319a625c18944d3'
assert sha(m)==pin,'ACCEPTED_CHECKPOINT_PIN_MISMATCH'
entries=[line.split('  ',1) for line in m.read_text(encoding='utf-8').splitlines()]
assert len(entries)==1956
for digest,name in entries:
    p=r/name
    assert p.resolve().is_relative_to(r.resolve()) and sha(p)==digest,name
archive=r/'docs/checkpoints/unified-1956-20261204.zip'
with zipfile.ZipFile(archive,'x',compression=zipfile.ZIP_DEFLATED) as z:
    for _,name in entries: z.write(r/name,name)
    z.write(m,'SHA256SUMS.txt')
    z.write(r/'CHECKPOINT-ENGINEERING-20261204.json','CHECKPOINT-ENGINEERING-20261204.json')
with zipfile.ZipFile(archive) as z: assert z.testzip() is None
receipt={'status':'PASS','entries':len(entries),'manifest_sha256':pin,'archive_sha256':sha(archive),'services_started':False,'production_operations':False}
(r/'docs/checkpoints/unified-1956-VERIFIED.json').open('x',encoding='utf-8').write(json.dumps(receipt,indent=2)+'\n')
print(json.dumps(receipt),flush=True)
