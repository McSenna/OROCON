"""One-shot preservation of the accepted 2138 checkpoint, without nesting old ZIPs."""
from pathlib import Path
import hashlib,zipfile,json
r=Path(__file__).resolve().parents[1]
def sha(p):
    with p.open('rb')as f:return hashlib.file_digest(f,'sha256').hexdigest()
m=r/'SHA256SUMS.txt';pin='99ab2278f82a53dca7e1d70dcffa7f52f37575a9287b480930618afaafe45a57';assert sha(m)==pin
rows=[x.split('  ',1)for x in m.read_text(encoding='utf-8').splitlines()];assert len(rows)==2138
for h,n in rows:assert(r/n).resolve().is_relative_to(r.resolve())and sha(r/n)==h,n
p=r/'docs/checkpoints/gestures-before-2138-20261204.zip'
with zipfile.ZipFile(p,'x',compression=zipfile.ZIP_DEFLATED)as z:
    for _,n in rows:
        if not n.endswith('.zip'):z.write(r/n,n)
    z.write(m,'SHA256SUMS.txt');z.write(r/'CHECKPOINT-ORIGINAL-PLAN-20261204.json','CHECKPOINT-ORIGINAL-PLAN-20261204.json')
with zipfile.ZipFile(p)as z:assert z.testzip()is None
v={'status':'PASS','entries_verified':2138,'manifest_sha256':pin,'archive_sha256':sha(p),'note':'Existing ZIPs retained unchanged in place, with hashes in preserved manifest.','production_operations':0}
(r/'docs/checkpoints/gestures-before-VERIFIED.json').open('x',encoding='utf-8').write(json.dumps(v,indent=2)+'\n');print(json.dumps(v))
