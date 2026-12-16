"""Regenerate one fail-closed local upload inventory. NO EAS/upload/build/network."""
from pathlib import Path
import hashlib,json,shutil,os
root=Path(__file__).resolve().parents[1];mobile=root/'mobile'
accepted=root.parent/'eas-module01b-existing-project-20261202-r1/upload-source'
review=json.loads((root/'docs/REGISTRATION-NATIVE-CHANGES.json').read_text(encoding='utf-8'))
def reviewed_native_host(name,digest,reviewed):
    # Existing Feature13 FLAG_SECURE patch, not an arbitrary native exception.
    # Provenance: FINAL-INTEGRATION-SOURCE.json exact MainActivity after_sha256.
    if name=='android/app/src/main/java/com/oroconnect/mobile/kycdev/MainActivity.kt':
        return digest=='b4c5548199daea95e348eef1ccf97a9a48149b555c85eb869d8147b2fd66075b'
    return name in {'android/app/build.gradle','android/app/src/main/AndroidManifest.xml'} and reviewed.get(name)==digest
# Reviewed native host fixes (Kotlin/KSP/AWS/Gradle) are part of the existing handoff.
for path in (accepted/'android').rglob('*'):
    if path.is_symlink():raise RuntimeError('Unexpected native source alias')
    if not path.is_file():continue
    if path.suffix.lower()in('.keystore','.jks'):raise RuntimeError('Signing key excluded')
    target=mobile/path.relative_to(accepted);target.parent.mkdir(parents=True,exist_ok=True)
    if target.exists():
        if hashlib.sha256(target.read_bytes()).digest()!=hashlib.sha256(path.read_bytes()).digest():
            name=path.relative_to(accepted).as_posix()
            if not reviewed_native_host(name,hashlib.sha256(target.read_bytes()).hexdigest(),review['sha256']):raise RuntimeError('Reviewed native host changed: '+name)
    else:raise RuntimeError('Reviewed native host missing: '+str(path.relative_to(accepted)))
eas=json.loads((mobile/'eas.json').read_text(encoding='utf-8'))
env=eas['build']['module01b-development']['env']
for key in ('EXPO_PUBLIC_MODULE01A_INTEGRATION','EXPO_PUBLIC_MODULE01A_CAPTURE_INTAKE','EXPO_PUBLIC_MODULE01B_KYC_TRANSPORT','EXPO_PUBLIC_MODULE01B_SYNTHETIC_CAPTURE'):env.pop(key,None)
env['EXPO_PUBLIC_UNIFIED_LAB']='1';env['EXPO_PUBLIC_UNIFIED_API_BASE']='http://127.0.0.1:33939/api/index.php'
assert eas['build']['consolidated-release']['env']['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256']=='UNAPPROVED_REQUIRED_BEFORE_BUILD','Review approved release separately before changing its source inventory.'
allowed=[]
root_files={'App.tsx','app.json','app.config.js','package.json','package-lock.json','eas.json','metro.config.js','babel.config.js','index.js','tsconfig.json','.npmrc'}
for folder,dirs,files in os.walk(mobile,followlinks=False):
    relative=Path(folder).relative_to(mobile)
    dirs[:]=[d for d in dirs if not (Path(folder)/d).is_symlink() and d not in {'node_modules','tests','.git','.expo','.build','.build-private','.gradle','build','dist'}]
    for name in files:
        path=Path(folder)/name;rel=path.relative_to(mobile)
        if path.is_symlink():raise RuntimeError('Source file alias')
        if rel.parts[0] not in {'src','modules','assets','android','plugins'} and rel.as_posix() not in root_files:continue
        if name.startswith('.env')or path.suffix.lower()in{'.keystore','.jks','.log','.hprof','.apk','.aab'}:raise RuntimeError('Private/build artifact in candidate source')
        allowed.append(rel.as_posix())
parents=set()
for name in allowed:
    for parent in Path(name).parents:
        if parent.as_posix()!='.':parents.add(parent.as_posix())
# Unignore parent directories without unignoring unlisted children. Exact leaves only.
lines=['**']
for name in sorted(parents,key=lambda s:(s.count('/'),s)):lines.extend(['!'+name,'!'+name+'/'])
lines.extend('!'+name for name in sorted(allowed));lines.append('!.easignore')
(mobile/'.easignore').write_text('\n'.join(lines)+'\n',encoding='utf-8')
allowed.append('.easignore')
inventory=[]
for name in sorted(allowed):
    p=mobile/name;inventory.append({'path':name,'bytes':p.stat().st_size,'sha256':hashlib.sha256(p.read_bytes()).hexdigest()})
report={'status':'LOCAL_SCOPE_PREPARED_NOT_UPLOADED','files':len(inventory),'bytes':sum(x['bytes']for x in inventory),
    'expo_owner':'ianjames123','expo_project':'oroconnect-mobile','project_id':'611892ec-c705-455a-99dd-8983f07c95ae',
    'profiles':['module01b-development','consolidated-release'],'release_profile':'FAIL_CLOSED_UNAPPROVED','apk_identity':'com.oroconnect.mobile.kycdev','official_identity_preserved':'com.oroconnect.mobile',
    'genuine_biometrics_enabled':False,'production_signing_keys_included':False,'public_build_access_approved':False,'inventory':inventory}
(root/'docs/MOBILE-UPLOAD-SCOPE.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
print(json.dumps({k:v for k,v in report.items()if k!='inventory'}))
