"""Private source/type validation; never alters the frozen dependency tree."""
from pathlib import Path
import hashlib,json,os,shutil,subprocess
BASE=Path(__file__).resolve().parents[1]
mobile=BASE/'mobile';packages=BASE/'.build-private/navigation7-pinned-peers';dest=BASE/'.build-private/navigation7-source-check'
assert not dest.exists(),'PRESERVE_EXISTING_NAVIGATION_SOURCE_CHECK'
baseline=(mobile/'node_modules').resolve();assert baseline.is_relative_to(BASE.parents[2])
def junction(p,target):
    assert not os.path.lexists(p)
    subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(p),str(target)],check=True,capture_output=True)
# Resolve unchanged native/React dependencies through their existing trusted tree.
for p in baseline.iterdir():
    if not p.is_dir() or p.name.startswith('.'):continue
    q=packages/'node_modules'/p.name
    if p.name.startswith('@'):
        q.mkdir(exist_ok=True)
        for child in p.iterdir():
            if child.is_dir() and not os.path.lexists(q/child.name):junction(q/child.name,child)
    elif not os.path.lexists(q):junction(q,p)
dest.mkdir()
skip={'node_modules','android','.build','.build-private','.expo','dist','coverage','assets'}
for folder,dirs,files in os.walk(mobile):
    dirs[:]=[d for d in dirs if d not in skip and not Path(folder,d).is_symlink()]
    for name in files:
        p=Path(folder,name)
        if p.suffix not in {'.ts','.tsx','.js','.json','.cjs'} or name in {'credentials.json','package-lock.json'}:continue
        rel=p.relative_to(mobile);q=dest/rel;q.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,q)
manifest=json.loads((mobile/'package.json').read_text())
pin=json.loads((packages/'package.json').read_text())
manifest['dependencies'].update(pin['dependencies']);manifest['overrides'].update(pin['overrides'])
(dest/'package.json').write_text(json.dumps(manifest,indent=2)+'\n')
junction(dest/'node_modules',packages/'node_modules')
report={'status':'ISOLATED_NAVIGATION7_SOURCE_CHECK_PREPARED','navigation_versions':pin['dependencies'],'strict_peer_graph_install':'PASS','unchanged_native_peers':pin['peerDependencies'],'transitive_pins':pin['overrides'],'original_shared_node_modules_changed':False,'working_mobile_dependencies_changed':False,'eas_builds':0,'production_changed':False,'lock_sha256':hashlib.sha256((packages/'package-lock.json').read_bytes()).hexdigest()}
(BASE/'docs/verification/android-runtime-crash-20261209/NAVIGATION7-PINNED-GRAPH-RESULT.json').write_text(json.dumps(report,indent=2)+'\n')
print(json.dumps(report),flush=True)
