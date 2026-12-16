"""Hash/backup only; never opens databases, services or provider connections."""
from pathlib import Path
import hashlib,json,zipfile
r=Path(__file__).resolve().parents[1]
def sha(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
pin='676e6b536a8c78d015186e65eb60c9178cbec2a618df58b71bca275f184cca7d'
m=r/'SHA256SUMS.txt';assert sha(m)==pin
lines=m.read_text(encoding='utf-8').splitlines();assert len(lines)==3000
for line in lines:
 digest,path=line.split('  ',1);assert (r/path).resolve().is_relative_to(r) and sha(r/path)==digest,path
a=r/'docs/checkpoints/complaint-automation-before-20261205.zip'
with zipfile.ZipFile(a,'x',zipfile.ZIP_DEFLATED)as z:
 z.write(m,'SHA256SUMS.txt')
 for line in lines:
  _,path=line.split('  ',1)
  if not path.startswith(('docs/checkpoints/','docs/verification/')) and Path(path).suffix in ['.php','.py','.jsx','.js','.ts','.tsx','.cjs','.csv','.json','.txt','.sql'] and (r/path).stat().st_size<8_000_000:z.write(r/path,path)
o=r/'docs/verification/complaint-automation-20261205-r1';o.mkdir(parents=True,exist_ok=True)
v={'status':'PASS','manifest_entries':len(lines),'manifest_sha256':pin,'before_archive_sha256':sha(a),'production_operations':0}
(o/'BASELINE.json').open('x',encoding='utf-8').write(json.dumps(v,indent=2)+'\n');print(json.dumps(v))
