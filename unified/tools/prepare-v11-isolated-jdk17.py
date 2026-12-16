"""Checksum-verified official JDK archive, local only; no system installation."""
from pathlib import Path,PurePosixPath
import hashlib,json,stat,subprocess,time,urllib.request,zipfile
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-SINGLE-JVM-ASSEMBLY-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and not prior['application_started']
crash=(D/'android/hs_err_pid4916.log').read_text(errors='replace')
assert 'EXCEPTION_ACCESS_VIOLATION' in crash and 'JRE version: OpenJDK Runtime Environment (21.0.9)' in crash
root=D/'tooling/temurin17';assert not root.exists(),'PRESERVE_PREVIOUS_JDK_DOWNLOAD'
root.mkdir();archive=root/'official-jdk.zip'
url='https://github.com/adoptium/temurin17-binaries/releases/download/jdk-17.0.21.1%2B2/OpenJDK17U-jdk_x64_windows_hotspot_17.0.21.1_2.zip'
expected='eafba0944f777abdc74d5aad16049c9b5a1275b6ce99e2939ba9f7f3e6f08c87'
count=0;digest=hashlib.sha256();began=time.monotonic()
with urllib.request.urlopen(url,timeout=30) as response,archive.open('xb') as output:
 assert response.url.startswith(('https://github.com/','https://release-assets.githubusercontent.com/'))
 while True:
  data=response.read(1024*1024)
  if not data:break
  count+=len(data);assert count<=191150540 and time.monotonic()-began<300
  digest.update(data);output.write(data)
  if count%(32*1024*1024)==0:print(json.dumps({'status':'OFFICIAL_JDK_DOWNLOADING','bytes':count}),flush=True)
assert count==191150540 and digest.hexdigest()==expected,'OFFICIAL_JDK_CHECKSUM_REQUIRED'
with zipfile.ZipFile(archive) as z:
 entries=z.infolist();assert len(entries)<10000 and sum(e.file_size for e in entries)<800*1024**2
 for e in entries:
  p=PurePosixPath(e.filename)
  assert not p.is_absolute() and '..' not in p.parts and '\\' not in e.filename and not stat.S_ISLNK(e.external_attr>>16)
  assert (root/e.filename).resolve().is_relative_to(root.resolve())
 z.extractall(root)
homes=[p.parent.parent for p in root.glob('*/bin/java.exe')];assert len(homes)==1
home=homes[0]
version=subprocess.run([str(home/'bin/java.exe'),'-Xmx64m','-version'],capture_output=True,text=True,timeout=15,check=True)
assert '17.0.21.1' in version.stderr
source=(B/'tools/run-v11-single-jvm-assembly.py').read_text()
source=source.replace('SINGLE-JVM-ASSEMBLY','ISOLATED-JDK17-ASSEMBLY').replace('SINGLE_JVM_ASSEMBLY','ISOLATED_JDK17_ASSEMBLY')
source=source.replace('C:/Program Files/Android/Android Studio/jbr',home.as_posix())
source=source.replace("'java_heap_max_mib':640","'java_heap_max_mib':640,'build_java_runtime':'ISOLATED_TEMURIN_17.0.21.1'")
target=B/'tools/run-v11-isolated-jdk17-assembly.py';assert not target.exists();target.write_text(source,encoding='utf-8')
receipt={'status':'OFFICIAL_JDK17_WORKSPACE_TOOL_VERIFIED','url':url,'bytes':count,'sha256':expected,
 'java_home':home.relative_to(D).as_posix(),'java_version':'17.0.21.1','global_environment_changed':False,
 'registry_or_services_changed':False,'application_source_changed':False,'production_changed':False,
 'eas_builds':0,'prior_jbr_failure_preserved':True}
with(E/'ISOLATED-JDK17-VERIFICATION.json').open('x') as f:json.dump(receipt,f,indent=2)
print(json.dumps(receipt),flush=True)
