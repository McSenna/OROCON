"""Consumer configuration required by cached Amplify AAR metadata. No upgrade of
Expo/RN/AGP/AWS SDK, no prebuild, no cache reset, and no production configuration.
"""
import hashlib,json,urllib.request
from NativeAcceptanceBuild import HOST,REPORT,daemons
COORDINATE='com.android.tools:desugar_jdk_libs:2.1.5'
def render(body):
    if "applicationId 'com.oroconnect.mobile.kycdev'" not in body or 'coreLibraryDesugaring' in body:raise ValueError('UNRECOGNIZED_OR_ALREADY_CONFIGURED_HOST')
    a='android {\n';b='dependencies {\n'
    # Generated source may retain CRLF; use its exact newline form.
    nl='\r\n' if '\r\n' in body else '\n';a=a.replace('\n',nl);b=b.replace('\n',nl)
    if body.count(a)!=1 or body.count(b)!=1:raise ValueError('AMBIGUOUS_GRADLE_BLOCKS')
    body=body.replace(a,a+'    compileOptions { coreLibraryDesugaringEnabled true }'+nl,1)
    return body.replace(b,b+"    coreLibraryDesugaring '"+COORDINATE+"'"+nl,1)
def main():
    assert not daemons(),'BUILD_STILL_RUNNING'
    assert not (REPORT/'DESUGAR-CORRECTION.json').exists(),'CORRECTION_ALREADY_RECORDED'
    conflicts=json.loads((REPORT/'AAR-COMPATIBILITY.json').read_text())['conflicts']
    assert any('DESUGARING_REQUIRED' in r['reasons'] for r in conflicts)
    target=HOST/'android/app/build.gradle';before=target.read_bytes();after=render(before.decode('utf-8')).encode('utf-8')
    url='https://dl.google.com/dl/android/maven2/com/android/tools/desugar_jdk_libs/2.1.5/desugar_jdk_libs-2.1.5.pom'
    with urllib.request.urlopen(url,timeout=15) as response:assert response.status==200;pom=response.read(65537);assert len(pom)<=65536
    pin=hashlib.sha256(before).hexdigest();snapshot=REPORT/'before'/pin
    if not snapshot.exists():snapshot.write_bytes(before)
    target.write_bytes(after)
    r={'path':str(target),'before_sha256':pin,'after_sha256':hashlib.sha256(after).hexdigest(),'coordinate':COORDINATE,'public_pom_tls_verified':True,'public_pom_sha256':hashlib.sha256(pom).hexdigest(),'source':'https://github.com/google/desugar_jdk_libs/blob/master/CHANGELOG.md','npm_or_sdk_versions_changed':False,'production_operations':False}
    with (REPORT/'DESUGAR-CORRECTION.json').open('x') as f:json.dump(r,f,indent=2)
    print(json.dumps(r))
if __name__=='__main__':main()
