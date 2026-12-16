"""Use an isolated official Ninja binary for the captured Windows path failure.

No SDK installation, registry change, dependency change, EAS call or production key.
"""
from pathlib import Path
import hashlib,io,json,subprocess,urllib.request,zipfile
B=Path(__file__).resolve().parents[1];W=B.parents[2]
D=W/'.build-exact-v11-x86';E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-SHORT-NATIVE-PATHS-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and not prior['application_started']
log=(E/'EXACT-V11-X86-SHORT-NATIVE-PATHS-COMPILE.log').read_text(errors='replace')
assert 'Filename longer than 260 characters' in log
target=D/'tooling/ninja-1.12.1';assert not target.exists(),'PRESERVE_TOOL_DOWNLOAD'
url='https://github.com/ninja-build/ninja/releases/download/v1.12.1/ninja-win.zip'
with urllib.request.urlopen(url,timeout=30) as response:
 assert response.url.startswith(('https://github.com/','https://release-assets.githubusercontent.com/'))
 raw=response.read(1048577)
assert len(raw)==275425
with zipfile.ZipFile(io.BytesIO(raw)) as archive:
 assert archive.namelist()==['ninja.exe']
 binary=archive.read('ninja.exe');assert binary.startswith(b'MZ') and len(binary)<1048576
target.mkdir(parents=True);(target/'ninja-win.zip').write_bytes(raw)
exe=target/'ninja.exe';exe.write_bytes(binary)
result=subprocess.run([str(exe),'--version'],capture_output=True,text=True,timeout=10,check=True)
assert result.stdout.strip()=='1.12.1'
header=W/'development/defense2/.build/kyc-recovery-gradle/caches/8.14.3/transforms/671c59e154d2b8d20f53fb122a5fc460/transformed/react-android-0.81.5-release/prefab/modules/reactnative/include/boost/preprocessor/punctuation/detail/is_begin_parens.hpp'
assert header.exists() and len(str(header))>260
probe=target/'long-path.ninja'
probe.write_text('build probe: phony '+header.as_posix().replace(':','$:')+'\n',encoding='utf-8')
check=subprocess.run([str(exe),'-f',str(probe),'-n','probe'],capture_output=True,text=True,timeout=10)
assert check.returncode==0,'ISOLATED_LONG_PATH_PROBE_FAILED'
init=D/'long-path-ninja-diagnostic.gradle';assert not init.exists()
text=(D/'short-path-native-diagnostic.gradle').read_text()
text=text.replace('p.android.defaultConfig.externalNativeBuild.cmake.arguments.addAll([',
 'p.android.defaultConfig.externalNativeBuild.cmake.arguments.addAll([\n        "-DCMAKE_MAKE_PROGRAM='+exe.as_posix()+'",')
init.write_text(text,encoding='utf-8')
source=(B/'tools/run-v11-short-native-paths.py').read_text()
source=source.replace('SHORT-NATIVE-PATHS','LONG-PATH-NINJA').replace('SHORT_NATIVE_PATHS','LONG_PATH_NINJA')
source=source.replace('../short-path-native-diagnostic.gradle','../long-path-ninja-diagnostic.gradle')
runner=B/'tools/run-v11-long-path-ninja.py';assert not runner.exists();runner.write_text(source,encoding='utf-8')
receipt={'status':'ISOLATED_NINJA_LONG_PATH_PROBE_PASS','source_url':url,'bytes':len(raw),
 'archive_sha256':hashlib.sha256(raw).hexdigest(),'binary_sha256':hashlib.sha256(binary).hexdigest(),
 'version':'1.12.1','long_path_characters':len(str(header)),'sdk_changed':False,
 'registry_changed':False,'application_started':False,'physical_crash_cause':'UNCONFIRMED'}
with(E/'ISOLATED-NINJA-LONG-PATH-PROBE.json').open('x') as f:json.dump(receipt,f,indent=2)
print(json.dumps(receipt))
