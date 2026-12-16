"""Version the consumed R2 source with only SDK admission correction. No remote action."""
from pathlib import Path
import hashlib,json,shutil
BASE=Path(__file__).resolve().parents[1]
OLD=BASE/'releases/android-20261208-r2'
NEW=BASE/'releases/android-20261209-r3'
def digest(raw):return hashlib.sha256(raw).hexdigest()
def encode(value):return (json.dumps(value,indent=2)+'\n').encode()
def main():
    if NEW.exists():raise RuntimeError('PRESERVE_EXISTING_CORRECTION')
    manifest=OLD/'REVIEW-SHA256SUMS.txt'
    assert digest(manifest.read_bytes())=='351da015ed515ca40a9728f169bf1df3a2f42f61631674e16ca0063b696f7353'
    for line in manifest.read_text().splitlines():
        pin,name=line.split('  ',1);assert digest((OLD/name).read_bytes())==pin
    inventory=json.loads((OLD/'SOURCE-INVENTORY.json').read_bytes())
    assert inventory['files']==229
    for item in inventory['inventory']:assert digest((OLD/'source'/item['path']).read_bytes())==item['sha256']
    failure=json.loads((BASE/'docs/verification/official-local-integration-20261208-r1/android-r2-failure/SANITIZED-RESULT.json').read_bytes())
    assert failure['build_id']=='8f00640c-5ee8-406f-9e9c-46201f44b835'
    assert any('Failed to find Build Tools revision 36.0.0' in f['message']for f in failure['findings'])
    NEW.mkdir();source=NEW/'source';source.mkdir()
    for item in inventory['inventory']:
        target=source/item['path'];target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(OLD/'source'/item['path'],target)
    scope=json.loads((OLD/'BUILD-SCOPE.json').read_bytes())
    scope.update(date='2026-12-09',transformation='Exact frozen R2 source; add EAS post-install Android SDK36 availability hook, allow it in upload inventory, update package script and public build digest. No app behavior, dependency versions, native/signing or endpoint changes.',
        supersedes_candidate=failure['build_id'],new_build_requires_review_after_build_failure=True,
        sdk_packages=['build-tools;36.0.0','platforms;android-36'],automatic_sdk_license_acceptance=False)
    scope.pop('new_build_requires_review_after_signing_incident',None)
    binding=encode(scope);pin=digest(binding);(NEW/'BUILD-SCOPE.json').write_bytes(binding)
    profile=json.loads((source/'eas.json').read_bytes());profile['build']['consolidated-release']['env']['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256']=pin
    (source/'eas.json').write_bytes(encode(profile))
    package=json.loads((source/'package.json').read_bytes());assert 'eas-build-post-install'not in package['scripts']
    package['scripts']['eas-build-post-install']='node eas-ensure-android-sdk.cjs';(source/'package.json').write_bytes(encode(package))
    hook='eas-ensure-android-sdk.cjs';shutil.copyfile(BASE/'tools/ensure-android-sdk.cjs',source/hook)
    ignore=source/'.easignore';ignore.write_text(ignore.read_text(encoding='utf-8')+'\n!'+hook+'\n',encoding='utf-8',newline='\n')
    final=[];changes=[]
    for name in sorted([x['path']for x in inventory['inventory']]+[hook]):
        raw=(source/name).read_bytes();final.append({'path':name,'bytes':len(raw),'sha256':digest(raw)})
        old=next((v['sha256']for v in inventory['inventory']if v['path']==name),None)
        if old!=digest(raw):changes.append(name)
    assert changes==['.easignore','eas-ensure-android-sdk.cjs','eas.json','package.json'],changes
    (NEW/'SOURCE-INVENTORY.json').write_bytes(encode({'files':len(final),'bytes':sum(v['bytes']for v in final),'public_build_binding_sha256':pin,'source_uploaded':False,'build_started':False,'inventory':final}))
    (NEW/'SOURCE-SHA256SUMS.txt').write_text(''.join(v['sha256']+'  '+v['path']+'\n'for v in final),encoding='utf-8',newline='\n')
    for name in ['remote-metadata.cjs']:shutil.copyfile(OLD/name,NEW/name)
    start=(OLD/'start-build.cjs').read_text(encoding='utf-8').replace('actual_files===229&&inventory.files===229','actual_files===230&&inventory.files===230')
    (NEW/'start-build.cjs').write_text(start,encoding='utf-8',newline='\n')
    notes='''ANDROID VERSION11 SDK CORRECTION -- REVIEW BEFORE ONE NEW BUILD
R2 failed: Android Build Tools revision36.0.0 missing on the remote worker.
The failed build and all signing/source evidence remain untouched.
Only four uploaded leaves change: package.json, eas.json public review digest,
.easignore allowlist, and one EAS-only SDK availability hook. App code, package,
version11, original signing guard, official HTTPS endpoint and all gates remain.
No npm dependencies or Expo/React Native versions change. SDK manager installs
only exact missing Android build dependencies in the disposable EAS worker;
existing packages are reused. No automatic license acceptance or VPS operations.
Retain free-plan medium resources, public links and existing remote credentials.
One new submission only AFTER exact review approval; no retries or paid fallback.
This is a candidate, not a completed APK. It must pass artifact signer/package,
endpoint/checksum and device checks before publication. Other modules may deploy
with document submissions restricted and real biometric processing disabled.
'''
    (NEW/'APPROVAL-NOTES.txt').write_text(notes,encoding='utf-8',newline='\n')
    print(json.dumps({'status':'SDK_CORRECTED_SOURCE_PREPARED_NOT_SUBMITTED','files':len(final),'changed_uploaded_leaves':changes,'public_build_binding_sha256':pin,'new_build_submitted':False}))
if __name__=='__main__':main()
