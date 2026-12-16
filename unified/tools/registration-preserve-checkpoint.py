"""Verify and exclusively archive the authorized prior local source checkpoint."""
from pathlib import Path
import hashlib, json, zipfile
root=Path(__file__).resolve().parents[1]
manifest=root/'SHA256SUMS.txt'
assert hashlib.sha256(manifest.read_bytes()).hexdigest()=='1cfe9f014c76468dd28cc312d5b16e0072548da6a965ca58b56651d5f402ea17'
members=[]
for line in manifest.read_text(encoding='utf-8').splitlines():
    pin,name=line.split('  ',1);p=root/name
    assert p.resolve().is_relative_to(root.resolve()) and not p.is_symlink()
    assert hashlib.sha256(p.read_bytes()).hexdigest()==pin,name
    members.append((p,name))
assert len(members)==1170 and len({n for _,n in members})==1170
folder=root/'docs/checkpoints';folder.mkdir(exist_ok=True)
archive=folder/'unified-1170-20261202.zip'
with zipfile.ZipFile(archive,'x',compression=zipfile.ZIP_DEFLATED) as z:
    for p,name in members:z.write(p,name)
    z.write(manifest,'SHA256SUMS.txt')
with zipfile.ZipFile(archive) as z:
    assert z.testzip() is None
    for line in z.read('SHA256SUMS.txt').decode().splitlines():
        pin,name=line.split('  ',1);assert hashlib.sha256(z.read(name)).hexdigest()==pin,name
result={'status':'PASS','manifest_entries':1170,'original_manifest_sha256':hashlib.sha256(manifest.read_bytes()).hexdigest(),
        'archive':archive.relative_to(root).as_posix(),'archive_sha256':hashlib.sha256(archive.read_bytes()).hexdigest(),
        'services_started':False,'network_calls':0}
with (folder/'unified-1170-VERIFIED.json').open('x',encoding='utf-8')as f:json.dump(result,f,indent=2)
print(json.dumps(result))
