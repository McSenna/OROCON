"""Freeze current public mobile source for one later owner-authorized build.

No build, credential download, database connection or production change.
Historical packets and failed runtime evidence remain intact.
"""
from pathlib import Path
import hashlib,json,os,shutil

B=Path(__file__).resolve().parents[1]
M=B/'mobile'
R=B/'releases/android-v12-20261210-r1'
OLD=B/'releases/android-20261209-r6'
SIGNER='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b'
def sha(v):return hashlib.sha256(v).hexdigest()
def enc(v):return (json.dumps(v,indent=2,ensure_ascii=False)+'\n').encode()
def put(name,value):
    p=R/name;p.parent.mkdir(parents=True,exist_ok=True)
    with p.open('xb')as f:f.write(value)
def main():
    assert not R.exists(),'PRESERVE_EXISTING_V12_CANDIDATE'
    # Use the previously reviewed public upload leaves, plus ALL current runtime
    # directories. Never recursively copy node_modules, build outputs or private files.
    old=json.loads((OLD/'SOURCE-INVENTORY.json').read_bytes())['inventory']
    leaves={v['path'] for v in old if v['path']not in ['.easignore','eas-ensure-android-sdk.cjs']}
    for rel in ['src','assets','modules/oroconnect-kyc']:
        for directory,dirs,names in os.walk(M/rel,followlinks=False):
            dirs[:]=sorted(d for d in dirs if d not in ['node_modules','build','.gradle','.cxx','tests','__pycache__']
                and not d.startswith('.') and not(Path(directory)/d).is_symlink()and not os.path.isjunction(Path(directory)/d))
            for n in names:
                p=Path(directory)/n
                if p.suffix in ['.ts','.tsx','.js','.json','.kt','.java','.xml','.gradle','.png','.webp','.jpg','.svg','.ttf','.otf']:
                    leaves.add(p.relative_to(M).as_posix())
    for rel in leaves:
        p=M/rel
        assert p.is_file()and not p.is_symlink()and p.stat().st_size<8*1024**2,rel
        assert not any(v in rel.lower()for v in ['credentials','keystore','local.properties','.env','/test','/build/']),rel
    R.mkdir(parents=True)
    scope={'schema':'oroconnect.android-build-scope.v2','date':'2026-12-10',
        'status':'CANDIDATE_PREPARATION_AUTHORIZED_BUILD_NOT_AUTHORIZED',
        'authorization_basis':'Owner requests current-source version12 compatibility candidate, available prebuild checks, then ONE explicit free-plan EAS build authorization. Exact physical version11 crash trace is unavailable and is not a candidate preparation prerequisite under this revised instruction.',
        'project_id':'611892ec-c705-455a-99dd-8983f07c95ae','project':'@ianjames123/oroconnect-mobile',
        'android_package':'com.oroconnect.mobile','version_code':12,'version_name':'1.0.0','signer_sha256':SIGNER,
        'api':'https://oroconnect.tech/api/index.php','subscription':'Free','resource_class':'medium',
        'release_scope':'core-services-kyc-disabled','paid_builds_authorized':False,'automatic_retry':False,
        'real_id_processing_authorized':False,'biometric_processing_authorized':False,
        'document_approval':'Server policies and explicit authorized staff govern;synthetic local policy acceptance does not authorize real fees or processing.',
        'publication_gate':'Original signer,package,version,API and checksum verification PLUS owner physical-device acceptance;existing website download unchanged until then.',
        'runtime_cause':'UNCONFIRMED;navigation6/screens4 mismatch corrected to compatible navigation7;source admission and dependencies tested;not proof of physical crash resolution.',
        'maintained_native_project':True,'native_camera_removed':False,'production_r11_changed':False,
        'baseline_reference':{'working_version':10,'build_id':'f61f832c-1db6-423b-9612-970c4abfc81e','sha256':'ea57c366ee733b2a9ca67d52beabf52ecedda14c425a908d7eb9ed79dd5b7bb9','failed_version':11,'build_id_v11':'71dc3096-8127-4a3e-bba1-c6ae71967c58'},
        'current_source_inputs':[{'path':n,'sha256':sha((M/n).read_bytes())}for n in sorted(leaves)],
        'transforms':['eas.json official code12 and public binding','native applicationId/versionCode literals for exact EAS parser','existing tested EAS-only SDK hook and package script','fresh deny-by-default exact upload allowlist']}
    binding=enc(scope);pin=sha(binding);put('BUILD-SCOPE.json',binding)
    for rel in sorted(leaves):put('source/'+rel,(M/rel).read_bytes())
    source=R/'source'
    profile=json.loads((source/'eas.json').read_bytes());target=profile['build']['consolidated-release']
    assert target['credentialsSource']=='remote'and target['autoIncrement']is False
    target['env']['OROCONNECT_RELEASE_VERSION_CODE']='12';target['env']['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256']=pin
    (source/'eas.json').write_bytes(enc(profile))
    g=source/'android/app/build.gradle';s=g.read_text(encoding='utf-8')
    for a,z in {"applicationId oroOfficialRelease ? 'com.oroconnect.mobile' : 'com.oroconnect.mobile.kycdev'":"applicationId 'com.oroconnect.mobile'", "versionCode oroOfficialRelease ? Integer.parseInt(System.getenv('OROCONNECT_RELEASE_VERSION_CODE') ?: '0') : 1":"versionCode 12"}.items():
        assert s.count(a)==1,a;s=s.replace(a,z)
    g.write_text(s,encoding='utf-8',newline='\n')
    package=json.loads((source/'package.json').read_bytes());package['scripts']['eas-build-post-install']='node eas-ensure-android-sdk.cjs'
    (source/'package.json').write_bytes(enc(package))
    put('source/eas-ensure-android-sdk.cjs',(B/'tools/ensure-android-native-sdk.cjs').read_bytes());leaves.add('eas-ensure-android-sdk.cjs');leaves.add('.easignore')
    directories=set()
    for n in leaves:
        for parent in Path(n).parents:
            if str(parent)!='.':directories.add(parent.as_posix())
    ignore='# Exact public v12 upload. Dependencies/private configuration/build outputs excluded.\n*\n'+''.join('!'+n+'\n!'+n+'/\n'for n in sorted(directories,key=lambda n:(n.count('/'),n)))+''.join('!'+n+'\n'for n in sorted(leaves))
    put('source/.easignore',ignore.encode())
    final=[{'path':n,'bytes':(source/n).stat().st_size,'sha256':sha((source/n).read_bytes())}for n in sorted(leaves)]
    put('SOURCE-INVENTORY.json',enc({'files':len(final),'bytes':sum(v['bytes']for v in final),'public_build_binding_sha256':pin,'inventory':final,'source_uploaded':False,'build_started':False}))
    put('SOURCE-SHA256SUMS.txt',''.join(v['sha256']+'  '+v['path']+'\n'for v in final).encode())
    prior={v['path']:v['sha256']for v in old}
    put('V11-TO-V12-SOURCE-DELTA.json',enc({'added':[v['path']for v in final if v['path']not in prior], 'changed':[v['path']for v in final if v['path']in prior and v['sha256']!=prior[v['path']]],'removed':sorted(set(prior)-leaves),'runtime_crash_cause_proven':False}))
    shutil.copyfile(OLD/'remote-metadata.cjs',R/'remote-metadata.cjs')
    print(json.dumps({'status':'VERSION12_SOURCE_FROZEN_NO_UPLOAD_NO_BUILD','files':len(final),'public_binding_sha256':pin,'root':str(R)}))
if __name__=='__main__':main()
