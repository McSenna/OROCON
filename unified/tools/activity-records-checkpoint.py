"""Local source custody only; never starts a service or connects to a database."""
from pathlib import Path
import hashlib,json,sys,zipfile
r=Path(__file__).resolve().parents[1]
out=r/'docs/verification/activity-records-20261204-r1'
def sha(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
pin='aa476511da34f0998224029d065f7d2d4b383faf6d11146bda7da02b08c42e4f'
assert sys.argv[1]=='prepare'
manifest=r/'SHA256SUMS.txt';assert sha(manifest)==pin
lines=manifest.read_text().splitlines();assert len(lines)==2738
for line in lines:
 digest,path=line.split('  ',1);assert (r/path).resolve().is_relative_to(r) and sha(r/path)==digest,path
archive=r/'docs/checkpoints/activity-records-before-20261204.zip'
assert not archive.exists()
with zipfile.ZipFile(archive,'x',zipfile.ZIP_DEFLATED)as z:
 z.write(manifest,'SHA256SUMS.txt')
 for line in lines:
  _,path=line.split('  ',1)
  if not path.startswith(('docs/checkpoints/','docs/verification/')) and Path(path).suffix in ['.php','.py','.jsx','.js','.ts','.tsx','.cjs','.csv','.json','.txt'] and (r/path).stat().st_size<8_000_000:z.write(r/path,path)
out.mkdir(parents=True,exist_ok=True)
report={'status':'PASS','manifest_entries':2738,'manifest_sha256':pin,'before_archive_sha256':sha(archive),'production_operations':0}
(out/'BASELINE.json').open('x',encoding='utf-8').write(json.dumps(report,indent=2)+'\n')
print(json.dumps(report))
