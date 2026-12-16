"""Evidence-bound private compiler/KSP adjustment; leaves npm/runtime pins intact."""
import hashlib,json,re,shutil,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];HOST=ROOT/'.build/kyc-recovery-host';REPORT=ROOT/'reports/module01b-build-recovery'
def sha(body):return hashlib.sha256(body).hexdigest()
def render(properties,build,profile):
    if profile.get('kotlin')!='2.2.21' or profile.get('ksp')!='2.2.21-2.0.4':raise RuntimeError('UNREVIEWED_COMPILER_PROFILE')
    if re.search(rb'(?m)^android\.kotlinVersion\s*=',properties):raise RuntimeError('UNEXPECTED_EXISTING_KOTLIN_OVERRIDE')
    needle=b"classpath('org.jetbrains.kotlin:kotlin-gradle-plugin')";marker=b'apply plugin: "expo-root-project"'
    if build.count(needle)!=1 or build.count(marker)!=1 or b'ext.kspVersion' in build:raise RuntimeError('UNRECOGNIZED_PRIVATE_ROOT_BUILD')
    properties += b'\n# Controlled provider compiler compatibility; npm baseline unchanged.\nandroid.kotlinVersion='+profile['kotlin'].encode()+b'\n'
    build=build.replace(needle,b"classpath('org.jetbrains.kotlin:kotlin-gradle-plugin:"+profile['kotlin'].encode()+b"')")
    build=build.replace(marker,b"ext.kspVersion = '"+profile['ksp'].encode()+b"'\n"+marker)
    return properties,build
def main():
    assert HOST.resolve().is_relative_to(ROOT) and not HOST.is_junction() and not (HOST/'node_modules').is_junction()
    if (REPORT/'NATIVE-COMPAT-PROFILE.json').exists():raise RuntimeError('COMPAT_PROFILE_ALREADY_RECORDED')
    probe=json.loads((REPORT/'NATIVE-COMPILE-CACHED-METADATA-PROBE.json').read_text());assert probe['exit_code']==0 and not probe['timed_out']
    error=(REPORT/'NATIVE-COMPILE-CACHED-R4.txt').read_text(errors='replace');assert 'metadata is 2.3.0, expected version is 2.1.0' in error
    profile=json.loads((ROOT/'mobile/modules/oroconnect-kyc/native-build-profile.json').read_text())
    assert sha((HOST/'package-lock.json').read_bytes())==profile['npm_lock_sha256']==sha((ROOT/'mobile/package-lock.json').read_bytes())
    probes=[]
    for url in ['https://repo.maven.apache.org/maven2/org/jetbrains/kotlin/kotlin-gradle-plugin/2.2.21/kotlin-gradle-plugin-2.2.21.pom','https://repo.maven.apache.org/maven2/com/google/devtools/ksp/symbol-processing-gradle-plugin/2.2.21-2.0.4/symbol-processing-gradle-plugin-2.2.21-2.0.4.pom']:
        with urllib.request.urlopen(url,timeout=10) as r:assert r.status==200;probes.append({'url':url,'status':r.status,'bounded_read_bytes':len(r.read(8192)),'tls_verified':True})
    files=[HOST/'android/gradle.properties',HOST/'android/build.gradle'];before=[p.read_bytes() for p in files];after=render(*before,profile)
    backup=REPORT/'native-toolchain-before';backup.mkdir(exist_ok=False)
    for file,body in zip(files,before):(backup/(file.name+'.before')).write_bytes(body)
    for file,body in zip(files,after):file.write_bytes(body)
    for name in ['android/build.gradle','native-build-profile.json']:shutil.copy2(ROOT/'mobile/modules/oroconnect-kyc'/name,HOST/'modules/oroconnect-kyc'/name)
    result={'profile':profile,'files':[{'path':str(p),'before_sha256':sha(a),'after_sha256':sha(b)} for p,a,b in zip(files,before,after)],'public_pom_probes':probes,'original_mobile_modified':False,'npm_lock_unchanged':True,'runtime_libraries_forced_or_downgraded':False,'metadata_checks_bypassed':False}
    (REPORT/'NATIVE-COMPAT-PROFILE.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
if __name__=='__main__':main()
