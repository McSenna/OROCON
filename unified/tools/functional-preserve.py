"""One-shot preservation and full verification of accepted2249 checkpoint."""
from pathlib import Path
import hashlib,zipfile,json
r=Path(__file__).resolve().parents[1]
def sha(p):
    with p.open('rb')as f:return hashlib.file_digest(f,'sha256').hexdigest()
m=r/'SHA256SUMS.txt';pin='1205937dea1fd25c086b3f37b862bcd4383b39dff92e9be7d88e60444c523ccc'
assert sha(m)==pin
rows=[x.split('  ',1)for x in m.read_text(encoding='utf-8').splitlines()];assert len(rows)==2249
for h,n in rows:assert(r/n).resolve().is_relative_to(r.resolve())and sha(r/n)==h,n
p=r/'docs/checkpoints/functional-before-2249-20261204.zip'
with zipfile.ZipFile(p,'x',compression=zipfile.ZIP_DEFLATED)as z:
    for _,n in rows:
        if not n.endswith('.zip'):z.write(r/n,n)
    z.write(m,'SHA256SUMS.txt');z.write(r/'CHECKPOINT-GESTURES-20261204.json','CHECKPOINT-GESTURES-20261204.json')
with zipfile.ZipFile(p)as z:assert z.testzip()is None
v={'status':'PASS','entries_verified':2249,'manifest_sha256':pin,'archive_sha256':sha(p),'older_archives':'unchanged in place','production_operations':0}
(r/'docs/checkpoints/functional-before-VERIFIED.json').open('x',encoding='utf-8').write(json.dumps(v,indent=2)+'\n');print(json.dumps(v))
