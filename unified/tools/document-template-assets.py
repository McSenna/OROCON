"""Copy existing original template bytes into the unified candidate, exclusively.
No document artwork/signature generation and no institutional approval inferred.
"""
from pathlib import Path
import hashlib, json

r=Path(__file__).resolve().parents[1]
original=r.parents[2]/'backend/templates'
target=r/'backend/templates'
out=r/'docs/verification/document-automation-20261204-r1/TEMPLATE-PROVENANCE.json'
if out.exists(): raise SystemExit('PRESERVE_EXISTING_PROVENANCE')
rows=[]
for name in ['barangay-business-clearance.pdf','certification.pdf','certificate-of-indigency.pdf']:
    source=original/name
    signature=lambda s:(s.st_dev,s.st_ino,s.st_size,s.st_mtime_ns)
    before=signature(source.stat())
    body=source.read_bytes()
    assert body.startswith(b'%PDF-') and 1000<len(body)<2_000_000
    assert signature(source.stat())==before
    target.mkdir(parents=True,exist_ok=True)
    with (target/name).open('xb') as f: f.write(body)
    digest=hashlib.sha256(body).hexdigest()
    assert hashlib.sha256((target/name).read_bytes()).hexdigest()==digest
    rows.append({'source':str(source),'candidate':'backend/templates/'+name,'sha256':digest,'bytes':len(body),'original_unchanged':True,'institutional_signatory_approval':'NOT INFERRED'})
out.open('x',encoding='utf-8').write(json.dumps(rows,indent=2)+'\n')
print(json.dumps(rows))
