"""Apply the typechecked local dependency correction; no cloud build or keys."""
from pathlib import Path
import hashlib,json,os,shutil,subprocess
B=Path(__file__).resolve().parents[1];M=B/'mobile';E=B/'docs/verification/android-runtime-crash-20261209'
candidate=B/'.build-private/navigation7-release-lock';modules=B/'.build-private/navigation7-pinned-peers/node_modules'
assert json.loads((E/'NAVIGATION7-SOURCE-TYPECHECK-RESULT.json').read_text())['exit_code']==0
log=(E/'NAVIGATION7-TARGETED-NATIVE-PINNED-FULL-LOCK.log').read_bytes()
assert 'up to date in' in log.decode('utf-16' if log.startswith(b'\xff\xfe') else 'utf-8',errors='replace')
comparison=json.loads((E/'NAVIGATION7-FULL-LOCK-COMPARISON.json').read_text())
allowed={'node_modules/@react-navigation/'+n for n in ['native','native-stack','bottom-tabs','elements','core','routers']}
allowed|={'node_modules/@react-navigation/core/node_modules/react-is','node_modules/use-sync-external-store'}
assert {r['path']for r in comparison['changes']}==allowed,'TARGETED_DEPENDENCY_DELTA_REQUIRED'
lock=json.loads((candidate/'package-lock.json').read_text())
for n,v in {'react':'19.1.0','react-native':'0.81.5','react-native-screens':'4.16.0','react-native-safe-area-context':'5.6.2'}.items():
    assert lock['packages']['node_modules/'+n]['version']==v
    assert json.loads((modules/n/'package.json').read_text())['version']==v
for n in ['native','native-stack','bottom-tabs','elements','core','routers']:
    assert json.loads((modules/'@react-navigation'/n/'package.json').read_text())['version']==lock['packages']['node_modules/@react-navigation/'+n]['version']
link=M/'node_modules';old=link.resolve();new=modules.resolve();workspace=B.parents[2]
assert os.path.isjunction(link) and old.is_relative_to(workspace) and new.is_relative_to(workspace) and old!=new
assert 'oroconnect-defense2-module01a-browser-fix-20261130-r1' in str(old)
for name in ['package.json','package-lock.json']:
    target=E/('MOBILE-BEFORE-NAVIGATION7-'+name);assert not target.exists();shutil.copyfile(M/name,target)
record={'status':'LOCAL_NAVIGATION7_CORRECTION_APPLIED_RUNTIME_PENDING','original_modules_target':str(old),'new_modules_target':str(new),'native_versions_preserved':comparison['native_versions'],'changes':comparison['changes'],'production_changed':False,'frozen_v11_source_changed':False,'eas_builds':0,'physical_crash_root_cause':'UNCONFIRMED'}
with (E/'LOCAL-NAVIGATION7-APPLY-ATTEMPT.json').open('x')as out:json.dump(record,out,indent=2)
# Nonrecursive unlink removes only the verified junction, never its shared target.
os.rmdir(link)
subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(link),str(new)],check=True,capture_output=True)
assert link.resolve()==new and old.is_dir()
for name in ['package.json','package-lock.json']:shutil.copyfile(candidate/name,M/name)
record['manifest_sha256']=hashlib.sha256((M/'package.json').read_bytes()).hexdigest()
record['lock_sha256']=hashlib.sha256((M/'package-lock.json').read_bytes()).hexdigest()
with (E/'LOCAL-NAVIGATION7-APPLY-RESULT.json').open('x')as out:json.dump(record,out,indent=2)
print(json.dumps(record),flush=True)
