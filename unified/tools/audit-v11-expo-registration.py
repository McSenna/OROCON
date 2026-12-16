"""Follow compiled Kotlin companion/lambda module registration in preserved DEX."""
from pathlib import Path
import json,re,subprocess,time
B=Path(__file__).resolve().parents[1];root=B/'.build-private/v11-startup-dex-r1';E=B/'docs/verification/android-runtime-crash-20261209'
assert (E/'EXACT-V11-STARTUP-DEX-AUDIT.json').exists()
results={}
for path in root.glob('classes*.dex'):
 names={v.decode('ascii') for v in re.findall(rb'Lexpo/modules/ExpoModulesPackageList[A-Za-z0-9_$/]*;',path.read_bytes())}
 if not names:continue
 p=subprocess.Popen(['C:/Users/USER/AppData/Local/Android/Sdk/build-tools/36.0.0/dexdump.exe','-d','-n',str(path)],stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,text=True,encoding='utf-8',errors='replace',creationflags=subprocess.CREATE_NO_WINDOW)
 current=None;began=time.monotonic()
 try:
  for line in p.stdout:
   assert time.monotonic()-began<90
   found=re.search(r"Class descriptor\s*:\s*'([^']+)'",line)
   if found:
    current=found[1] if found[1] in names else None
    if current:results[current]={'class_references':[],'symbolic_calls':[]}
   if not current:continue
   if 'const-class' in line or 'new-instance' in line:
    reference=re.search(r'L[A-Za-z0-9_$/]+;',line)
    if reference and reference[0] not in results[current]['class_references']:results[current]['class_references'].append(reference[0])
   if 'invoke-' in line:
    call=re.search(r'(invoke-[\w/-]+[^\r\n]+)',line)
    if call and len(results[current]['symbolic_calls'])<200:results[current]['symbolic_calls'].append(call[1].strip())
 finally:
  if p.poll() is None:p.kill()
  p.wait(timeout=10);p.stdout.close()
all_references={name for row in results.values() for name in row['class_references']}
report={'status':'COMPILED_EXPO_REGISTRATION_INSPECTED_NOT_RUNTIME_ACCEPTANCE','compiled_classes':results,
 'custom_camera_module_registered':'Lexpo/modules/oroconnectkyc/OroConnectKycModule;' in all_references,
 'expo_camera_module_registered':any('camera/CameraViewModule' in name for name in all_references),
 'runtime_executed':False,'physical_crash_cause':'UNCONFIRMED','production_requests':0,'eas_builds':0}
with(E/'EXACT-V11-EXPO-REGISTRATION-AUDIT.json').open('x') as f:json.dump(report,f,indent=2)
print(json.dumps({k:v for k,v in report.items() if k!='compiled_classes'}),flush=True)
