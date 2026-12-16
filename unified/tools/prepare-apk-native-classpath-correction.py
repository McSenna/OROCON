"""Seal a dependency correction after a real CameraX compiler linkage check.

The compiler probe covers the exact missing future API using pinned Android
binaries. A full Kotlin release build and device acceptance remain separate.
"""
from pathlib import Path
import hashlib,json,shutil
BASE=Path(__file__).resolve().parents[1]
OLD=BASE/'releases/android-20261209-r5'
NEW=BASE/'releases/android-20261209-r6'
GRADLE='modules/oroconnect-kyc/android/build.gradle'
def digest(raw):return hashlib.sha256(raw).hexdigest()
def encode(v):return (json.dumps(v,indent=2)+'\n').encode()
def main():
    assert not (NEW/'BUILD-SCOPE.json').exists(),'PRESERVE_EXISTING_PACKET'
    result=json.loads((NEW/'CAMERA-FUTURE-LINKAGE-RESULT.json').read_bytes())
    assert result['status']=='REAL_CAMERAX_FUTURE_COMPILER_LINKAGE_PASS' and result['signing_credentials_read']is False
    assert result['results']==[{'guava_present':False,'exit_code':1,'class_generated':False},{'guava_present':True,'exit_code':0,'class_generated':True}]
    native_result=json.loads((NEW/'NATIVE-FOCUSED-COMPILE-RESULT.json').read_bytes())
    assert digest((OLD/'REVIEW-SHA256SUMS.txt').read_bytes())=='0805a071b3777e77f115df049b6e907b24c578174d0796043fc85cb86d52422f'
    for line in (OLD/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
        pin,name=line.split('  ',1);assert digest((OLD/name).read_bytes())==pin
    prior=json.loads((OLD/'SOURCE-INVENTORY.json').read_bytes());source=NEW/'source'
    changed=[]
    for v in prior['inventory']:
        assert digest((OLD/'source'/v['path']).read_bytes())==v['sha256']
        if digest((source/v['path']).read_bytes())!=v['sha256']:changed.append(v['path'])
    assert changed==[GRADLE],changed
    before=(OLD/'source'/GRADLE).read_text(encoding='utf-8')
    after=(source/GRADLE).read_text(encoding='utf-8')
    added="\n  // CameraX exposes ListenableFuture; the transitive empty marker is not its class.\n  implementation 'com.google.guava:guava:33.3.1-android'"
    assert before==after.replace(added,''),'EXACT_SINGLE_DEPENDENCY_CORRECTION_REQUIRED'
    scope=json.loads((OLD/'BUILD-SCOPE.json').read_bytes())
    scope.update(transformation='Preserve frozen R5 application, SDK hook and native camera code. Add explicit com.google.guava:guava:33.3.1-android to the existing native camera module compile/runtime dependency declarations; update eas.json public source binding only. A real CameraX compiler linkage probe must pass before submission. The full local Kotlin/Gradle check is recorded separately, including its limitations. Complete release compilation, original signing and physical-device acceptance remain required.',
        supersedes_candidate='007140a0-b169-4c6d-bc97-35ea99ff8c2b',
        hosted_release_and_physical_android_acceptance='OFFICIAL_R7_PUBLIC_HASHES_AND_OWNER_ANALYTICS_STYLING_PASS; OWNER_ADMIN_OTP_AND_CORRECTED_READS_PASS; GENUINE_QWEN_APPLICATION_PASS; PHYSICAL_ANDROID_PENDING')
    binding=encode(scope);(NEW/'BUILD-SCOPE.json').write_bytes(binding)
    profile=json.loads((source/'eas.json').read_bytes());profile['build']['consolidated-release']['env']['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256']=digest(binding)
    (source/'eas.json').write_bytes(encode(profile))
    final=[];changed=[]
    for v in prior['inventory']:
        raw=(source/v['path']).read_bytes();final.append({'path':v['path'],'bytes':len(raw),'sha256':digest(raw)})
        if digest(raw)!=v['sha256']:changed.append(v['path'])
    assert set(changed)=={GRADLE,'eas.json'} and len(final)==230
    (NEW/'SOURCE-INVENTORY.json').write_bytes(encode({'files':230,'bytes':sum(x['bytes']for x in final),'public_build_binding_sha256':digest(binding),'inventory':final}))
    (NEW/'SOURCE-SHA256SUMS.txt').write_text(''.join(v['sha256']+'  '+v['path']+'\n'for v in final),encoding='utf-8',newline='\n')
    start=(OLD/'start-build.cjs').read_text(encoding='utf-8')
    anchor="  const profile=JSON.parse(fs.readFileSync(path.join(source,'eas.json'),'utf8')).build['consolidated-release'];"
    assert start.count(anchor)==1
    guard="  const linkage=read('CAMERA-FUTURE-LINKAGE-RESULT.json');\n  check(linkage.status==='REAL_CAMERAX_FUTURE_COMPILER_LINKAGE_PASS'&&linkage.results.length===2&&linkage.results[0].exit_code!==0&&linkage.results[1].exit_code===0&&linkage.results[1].class_generated===true&&linkage.signing_credentials_read===false,'ACTUAL_CAMERAX_COMPILER_LINKAGE_REQUIRED_BEFORE_UPLOAD');\n"
    (NEW/'start-build.cjs').write_text(start.replace(anchor,guard+anchor),encoding='utf-8',newline='\n')
    shutil.copyfile(OLD/'remote-metadata.cjs',NEW/'remote-metadata.cjs')
    (NEW/'APPROVAL-NOTES.txt').write_text('''ONE FRESH FREE-PLAN VERSION11 BUILD -- OWNER APPROVAL REQUIRED
Prior build007140a0 passed SDK/CMake and reached native Kotlin compilation.
It failed because CameraX exposes ListenableFuture, while an empty transitive
marker provides no compile-time class. Add an explicit Guava Android dependency
to the existing native module. Do not force an empty marker or duplicate classes.
A real compiler probe against pinned CameraX binaries fails without Guava and
compiles getInstance/addListener/get successfully with the proposed dependency.
The full local Gradle/Kotlin check remains recorded separately; it is not a
release compilation pass. Earlier local checks stopped at a Windows Groovy
class-loading error in react-native-screens, before the camera module compiled.
No navigation or camera source was changed to suppress that local error.
Full signed release compilation and device acceptance remain required. The
230-file archive and full Expo config are
checked again.228 uploaded files, including all camera/KYC/TS/native identity,
SDK hook and lockfiles, remain byte-identical to R5. Only module build.gradle and
the eas.json public source digest differ. Existing SDK checks are reused.
Keep com.oroconnect.mobile, versionCode11, existing Expo project, original signing
key, official HTTPS API, Free allowance, medium resources and frozen credentials.
No paid service, new project/key, duplicate active build or automatic retry.
No biometric or document policy is enabled. Do not publish until the actual
finished APK passes package/signature/checksum/runtime-configuration checks.
''',encoding='utf-8',newline='\n')
    (NEW/'TOOLCHAIN-REVIEW.json').write_bytes(encode({'status':'CAMERAX_BINARY_COMPILER_REGRESSION_PASS_NOT_SUBMITTED',
        'failed_build_id':scope['supersedes_candidate'],'actual_failure':'ListenableFuture absent from native KYC release compile classpath',
        'correction':'implementation com.google.guava:guava:33.3.1-android','changed_uploaded_leaves':changed,
        'other_uploaded_leaves_byte_identical':228,'camera_future_compiler_probe':result,'local_full_gradle_check':native_result,'full_signed_release_compilation':'PENDING_CLOUD_BUILD',
        'prior_sdk_hook_checks_reused':25,'model_or_kyc_behavior_changed':False,'new_build_submitted':False,'production_changed':False,
        'primary_sources':['https://developer.android.com/develop/background-work/background-tasks/asynchronous/listenablefuture','https://raw.githubusercontent.com/google/guava/master/futures/listenablefuture9999/pom.xml']}))
    print(json.dumps({'status':'NATIVE_CLASSPATH_PACKET_PREPARED_NO_SUBMISSION','files':230,'changed_uploaded_leaves':changed,'camera_future_compiler_probe':'PASS','local_full_gradle_check':native_result['status']}))
if __name__=='__main__':main()
