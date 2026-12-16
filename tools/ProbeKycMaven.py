"""Public artifact reachability only; no SDK/provider or application requests."""
import hashlib,json,time,urllib.request,urllib.error
from pathlib import Path
targets=[('central-coroutines','https://repo.maven.apache.org/maven2/org/jetbrains/kotlinx/kotlinx-coroutines-android/1.10.2/kotlinx-coroutines-android-1.10.2.pom'),('central-smithy','https://repo.maven.apache.org/maven2/aws/smithy/kotlin/identity-api/1.5.27/identity-api-1.5.27.pom')]
results=[]
for label,url in targets:
    r={'label':label,'url':url,'tls_verification_disabled':False};start=time.monotonic()
    try:
        with urllib.request.urlopen(url,timeout=10) as response:r.update({'status':response.status,'bounded_read_bytes':len(response.read(8192))})
    except Exception as e:r['error_type']=type(e).__name__
    r['seconds']=round(time.monotonic()-start,2);results.append(r)
root=Path(__file__).resolve().parents[1];(root/'reports/module01b-build-recovery/MAVEN-NETWORK.json').write_text(json.dumps(results,indent=2)+'\n');print(json.dumps(results))
