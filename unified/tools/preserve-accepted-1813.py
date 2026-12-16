"""Verify and archive the owner-accepted1813 checkpoint before continuing work."""
from pathlib import Path
import hashlib,json,zipfile
r=Path(__file__).resolve().parents[1];m=r/'SHA256SUMS.txt';sha=lambda b:hashlib.sha256(b).hexdigest()
pin='d35f26c0cca501f4e3fb0494235c98fec57ba6f3e7b8b385471aa77852b399ae'
assert sha(m.read_bytes())==pin,'ACCEPTED_MANIFEST_MISMATCH'
lines=m.read_text(encoding='utf-8').splitlines();assert len(lines)==1813
for line in lines:
 digest,name=line.split('  ',1);p=r/name;assert p.resolve().is_relative_to(r.resolve())and sha(p.read_bytes())==digest,name
archive=r/'docs/checkpoints/unified-1813-20261203.zip'
with zipfile.ZipFile(archive,'x',compression=zipfile.ZIP_DEFLATED)as z:
 for line in lines:
  name=line.split('  ',1)[1];z.write(r/name,name)
 z.write(m,'SHA256SUMS.txt')
with zipfile.ZipFile(archive)as z:assert z.testzip()is None
receipt={'status':'PASS','entries':1813,'manifest_sha256':pin,'archive_sha256':sha(archive.read_bytes()),'production_operations':False}
(r/'docs/checkpoints/unified-1813-VERIFIED.json').open('x',encoding='utf-8').write(json.dumps(receipt,indent=2)+'\n')
print(json.dumps(receipt))
