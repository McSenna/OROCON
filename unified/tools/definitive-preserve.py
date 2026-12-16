"""Read/verify and exclusively archive the authorized1526 checkpoint before edits."""
from pathlib import Path
import hashlib,json,zipfile
r=Path(__file__).resolve().parents[1];m=r/'SHA256SUMS.txt';sha=lambda b:hashlib.sha256(b).hexdigest()
assert sha(m.read_bytes())=='48dc87aeb63c8a3437f5995cdc3c9ad958ad9ff1a726696c2244664693481c3f'
lines=m.read_text().splitlines();assert len(lines)==1526
for line in lines:
    pin,name=line.split('  ',1);p=r/name;assert p.resolve().is_relative_to(r.resolve());assert sha(p.read_bytes())==pin,name
archive=r/'docs/checkpoints/unified-1526-20261203.zip'
with zipfile.ZipFile(archive,'x',compression=zipfile.ZIP_DEFLATED)as z:
    for line in lines:z.write(r/line.split('  ',1)[1],line.split('  ',1)[1])
    z.write(m,'SHA256SUMS.txt')
with zipfile.ZipFile(archive)as z:assert z.testzip()is None
receipt={'status':'PASS','entries':1526,'manifest_sha256':sha(m.read_bytes()),'archive_sha256':sha(archive.read_bytes()),'production_operations':False}
(r/'docs/checkpoints/unified-1526-VERIFIED.json').open('x').write(json.dumps(receipt,indent=2)+'\n')
print(json.dumps(receipt))
