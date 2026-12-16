"""Accepted source verification and local preservation only; no service operations."""
from pathlib import Path
import hashlib, json, zipfile
r = Path(__file__).resolve().parents[1]
def sha(p):
    h = hashlib.sha256()
    with p.open('rb') as f:
        for b in iter(lambda: f.read(1048576), b''): h.update(b)
    return h.hexdigest()
pin = '0cee6c3c92a761690be0de912672da0571a26d63d543da93ef7bffab8018a888'
m = r / 'SHA256SUMS.txt'
assert sha(m) == pin
lines = m.read_text(encoding='utf-8').splitlines()
assert len(lines) == 3065
for line in lines:
    digest, path = line.split('  ', 1)
    assert (r/path).resolve().is_relative_to(r) and sha(r/path) == digest, path
a = r / 'docs/checkpoints/final-integration-before-20261206.zip'
with zipfile.ZipFile(a, 'x', zipfile.ZIP_DEFLATED) as z:
    z.write(m, 'SHA256SUMS.txt')
    for line in lines:
        _, path = line.split('  ', 1)
        if not path.startswith(('docs/checkpoints/', 'docs/verification/')) and (r/path).stat().st_size < 8_000_000 and (Path(path).suffix in ['.php','.py','.jsx','.js','.ts','.tsx','.cjs','.csv','.json','.txt','.sql','.kt','.java','.gradle','.xml'] or path == 'mobile/.easignore'):
            z.write(r/path, path)
o = r / 'docs/verification/final-integration-20261206-r1'
o.mkdir(parents=True, exist_ok=True)
v = dict(status='PASS', manifest_entries=len(lines), manifest_sha256=pin, before_archive_sha256=sha(a), production_operations=0)
with (o/'BASELINE.json').open('x', encoding='utf-8') as f: json.dump(v, f, indent=2)
print(json.dumps(v))
