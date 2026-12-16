"""Verify and preserve the owner-accepted1851 checkpoint. No services/network."""
from pathlib import Path
import hashlib,json,zipfile
r=Path(__file__).resolve().parents[1]
def sha(p):
    h=hashlib.sha256()
    with p.open('rb')as f:
        for b in iter(lambda:f.read(1048576),b''):h.update(b)
    return h.hexdigest()
m=r/'SHA256SUMS.txt';pin='e6decc4e9df1bf240eff428d0fd825712a0b078cc7b03d7123dae3c3da43c253'
assert sha(m)==pin,'ACCEPTED_CHECKPOINT_PIN_MISMATCH'
entries=[line.split('  ',1)for line in m.read_text(encoding='utf-8').splitlines()]
assert len(entries)==1851
for digest,name in entries:
    p=r/name;assert p.resolve().is_relative_to(r.resolve())and sha(p)==digest,name
archive=r/'docs/checkpoints/unified-1851-20261203.zip'
with zipfile.ZipFile(archive,'x',compression=zipfile.ZIP_DEFLATED)as z:
    for _,name in entries:z.write(r/name,name)
    z.write(m,'SHA256SUMS.txt')
with zipfile.ZipFile(archive)as z:assert z.testzip()is None
receipt={'status':'PASS','entries':len(entries),'manifest_sha256':pin,'archive_sha256':sha(archive),
         'services_started':False,'production_operations':False}
(r/'docs/checkpoints/unified-1851-VERIFIED.json').open('x',encoding='utf-8').write(json.dumps(receipt,indent=2)+'\n')
print(json.dumps(receipt),flush=True)
