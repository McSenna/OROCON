"""Stage test entry against frozen v16. No service, device, network or build action."""
from pathlib import Path, PurePosixPath
import hashlib, json, os, subprocess, tarfile
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent
P=B/'releases/android-final-v16-20261211-r2'
O=B/'.build-private/native-registration-acceptance-v16-r1';D=O/'project'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
assert not O.exists(),'PRESERVE_PREVIOUS_NATIVE_WORKSPACE'
assert sha(P/'PUBLIC-SOURCE.tar')=='d9a16dfd0248783094b7b7585a478f45b426793ddd5f135e3793a77cd2079bd0','FROZEN_V16_ARCHIVE_REQUIRED'
inventory=json.loads((P/'SOURCE-INVENTORY.json').read_bytes())['inventory']
expected={r['path']:r for r in inventory};assert len(expected)==244
with tarfile.open(P/'PUBLIC-SOURCE.tar','r:') as tar:
 members=tar.getmembers();seen=set();contents={}
 for m in members:
  n=PurePosixPath(m.name)
  assert m.isfile() and not n.is_absolute() and '..'not in n.parts and '\\'not in m.name and m.name not in seen and m.name in expected,'EXACT_REGULAR_SOURCE_ONLY'
  seen.add(m.name);r=expected[m.name];assert m.size==r['bytes']
  raw=tar.extractfile(m).read();assert hashlib.sha256(raw).hexdigest()==r['sha256'],'SOURCE_MEMBER_CHANGED';contents[m.name]=raw
 assert seen==set(expected)
O.mkdir(parents=True);(O/'.htaccess').write_text('Require all denied\n',encoding='ascii');D.mkdir()
for name,raw in contents.items():
 dest=D/name;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(raw)
overrides={
 'NativeRegistrationAcceptance.tsx':T/'NativeRegistrationAcceptance.tsx',
 'acceptanceTransport.ts':T/'transport.ts',
 'src/config/localExpoGo.ts':T/'localExpoGo.ts',
 'app.config.js':T/'app.config.cjs',
}
for name,p in overrides.items():(D/name).write_bytes(p.read_bytes())
(D/'index.js').write_text("import 'react-native-gesture-handler';\nimport { registerRootComponent } from 'expo';\nimport App from './NativeRegistrationAcceptance';\nregisterRootComponent(App);\n",encoding='utf-8')
# No native build, EAS profile or project credential configuration in this harness.
(D/'eas.json').write_text('{"build":{}}\n',encoding='ascii')
(D/'.env.local').write_text('EXPO_PUBLIC_NATIVE_REGISTRATION_ACCEPTANCE=1\nEXPO_PUBLIC_LOCAL_EXPO_GO=1\nEXPO_PUBLIC_UNIFIED_API_BASE=http://127.0.0.1:33939/api/index.php\n',encoding='ascii')
pkg=json.loads((D/'package.json').read_bytes());pkg['scripts']={'start':'expo start --localhost --port 8081 --max-workers 1'}
(D/'package.json').write_text(json.dumps(pkg,indent=2)+'\n',encoding='utf-8')
# Reuse installed dependencies; no install/download. A junction is scoped here.
modules=B/'mobile/node_modules';assert modules.is_dir(),'EXISTING_LOCAL_DEPENDENCIES_REQUIRED'
q=lambda s:"'"+str(s).replace("'","''")+"'"
command="$ErrorActionPreference='Stop'; New-Item -ItemType Junction -Path "+q(D/'node_modules')+' -Target '+q(modules.resolve())+' | Out-Null'
result=subprocess.run(['powershell.exe','-NoProfile','-NonInteractive','-Command',command],capture_output=True,timeout=20)
assert result.returncode==0 and(D/'node_modules').is_dir(),'LOCAL_DEPENDENCY_JUNCTION_REQUIRED'
unchanged=[n for n,r in expected.items()if sha(D/n)==r['sha256']]
changed=sorted(set(expected)-set(unchanged))
assert changed==['app.config.js','eas.json','index.js','package.json','src/config/localExpoGo.ts'],'HARNESS_ONLY_CHANGES_REQUIRED'
out={'status':'ISOLATED_NATIVE_WORKSPACE_PREPARED_NOT_STARTED','frozen_v16_source_members':244,
 'unchanged_source_members':len(unchanged),'test_only_overrides':changed,
 'shared_registration_security_and_native_sources_unchanged':True,'dependency_installations':0,
 'backend':'EXISTING_FICTIONAL_LOCALHOST_33939','database_created':False,'production_changed':False,
 'emulator_started':False,'device_accessed':False,'metro_started':False,'network_requests':0,
 'native_tests_executed':False,'new_apks':0,'cloud_builds':0,
 'source_pins':{n:sha(D/n)for n in ['NativeRegistrationAcceptance.tsx','acceptanceTransport.ts',*changed]}}
(O/'PREPARATION.json').write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8')
(B/'docs/verification/native-registration-workspace-20261211-r1.json').write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8')
print(json.dumps(out))
