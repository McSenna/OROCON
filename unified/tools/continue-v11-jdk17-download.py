"""Resume only the incomplete official tool archive; preserve the original bytes.

No cloud build, system installation or application source change.
"""
from pathlib import Path
import hashlib,json,shutil,time,urllib.request
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
root=D/'tooling/temurin17';original=root/'official-jdk.zip'
archive=root/'official-jdk-resumed.zip'
assert original.is_file() and original.stat().st_size==138412032
assert not archive.exists() and not (E/'ISOLATED-JDK17-VERIFICATION.json').exists(),'PRESERVE_PREVIOUS_ATTEMPT'
source=(B/'tools/prepare-v11-isolated-jdk17.py').read_text()
url='https://github.com/adoptium/temurin17-binaries/releases/download/jdk-17.0.21.1%2B2/OpenJDK17U-jdk_x64_windows_hotspot_17.0.21.1_2.zip'
expected='eafba0944f777abdc74d5aad16049c9b5a1275b6ce99e2939ba9f7f3e6f08c87'
count=original.stat().st_size;digest=hashlib.sha256()
with original.open('rb') as f:
 while chunk:=f.read(1024*1024):digest.update(chunk)
prior={'status':'INCOMPLETE_TOOL_DOWNLOAD_PROCESS_CLOSED','bytes':count,
 'partial_sha256':digest.hexdigest(),'failure_reason':'NOT_CAPTURED_NO_CAUSE_INFERRED',
 'original_preserved':True,'application_started':False,'eas_builds':0}
with(E/'ISOLATED-JDK17-INCOMPLETE-DOWNLOAD.json').open('x') as f:json.dump(prior,f,indent=2)
shutil.copyfile(original,archive)
began=time.monotonic()
try:
 request=urllib.request.Request(url,headers={'Range':f'bytes={count}-','User-Agent':'OroConnect-local-tool-verification'})
 with urllib.request.urlopen(request,timeout=30) as response:
  assert response.status==206 and response.headers['Content-Range']==f'bytes {count}-191150539/191150540','EXACT_RESUME_RANGE_REQUIRED'
  assert response.url.startswith(('https://github.com/','https://release-assets.githubusercontent.com/'))
  with archive.open('ab') as output:
   while data:=response.read(1024*1024):
    count+=len(data);assert count<=191150540 and time.monotonic()-began<600
    digest.update(data);output.write(data)
 assert count==191150540 and digest.hexdigest()==expected,'OFFICIAL_JDK_CHECKSUM_REQUIRED'
 # Reuse the reviewed extraction/version-check/runner-generation tail only.
 import stat,subprocess,zipfile
 from pathlib import PurePosixPath
 exec(compile(source[source.index('with zipfile.ZipFile(archive) as z:'):],str(B/'tools/prepare-v11-isolated-jdk17.py'),'exec'))
except Exception as error:
 report={'status':'JDK17_TOOL_CONTINUATION_STOP_PRESERVE','exception_type':type(error).__name__,
  'bytes':archive.stat().st_size,'original_partial_preserved':True,'eas_builds':0,'automatic_retry':False}
 with(E/'ISOLATED-JDK17-DOWNLOAD-CONTINUATION-RESULT.json').open('x') as f:json.dump(report,f,indent=2)
 print(json.dumps(report),flush=True)
 raise SystemExit(1)
