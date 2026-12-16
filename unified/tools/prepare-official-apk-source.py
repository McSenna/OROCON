"""Prepare a versioned APK source copy; no Expo upload/build or server changes.

The public digest identifies this engineering-reviewed build scope, never an
institutional approval or permission for backend identity/financial operations.
"""
from pathlib import Path
import hashlib,json,shutil,sys

BASE=Path(__file__).resolve().parents[1]

def sha(raw):return hashlib.sha256(raw).hexdigest()
def encoded(value):return (json.dumps(value,indent=2,ensure_ascii=False)+'\n').encode('utf-8')

def main():
    correction=sys.argv[1:]==['--correct-native-metadata']
    if sys.argv[1:] and not correction:raise RuntimeError('REVIEWED_SOURCE_PREPARATION_MODE_REQUIRED')
    DEST=BASE/('releases/android-20261208-r2'if correction else'releases/android-20261208-r1')
    if DEST.exists():raise RuntimeError('PRESERVE_EXISTING_BUILD_SOURCE_NO_AUTOMATIC_REPREPARATION')
    inventory_raw=(BASE/'docs/MOBILE-UPLOAD-SCOPE.json').read_bytes()
    inventory=json.loads(inventory_raw)
    if inventory['project_id']!='611892ec-c705-455a-99dd-8983f07c95ae'or inventory['files']!=229:
        raise RuntimeError('REVIEWED_EXISTING_PROJECT_SCOPE_REQUIRED')
    source=BASE/'mobile';files=inventory['inventory']
    for entry in files:
        path=source/entry['path']
        if path.is_symlink()or not path.is_file()or sha(path.read_bytes())!=entry['sha256']:
            raise RuntimeError('REVIEWED_SOURCE_CHANGED_STOP')
    profile=json.loads((source/'eas.json').read_bytes())
    target=profile['build']['consolidated-release'];env=target['env']
    if target['credentialsSource']!='remote'or target['developmentClient']is not False or target['autoIncrement']is not False:
        raise RuntimeError('PRESERVED_REMOTE_SIGNING_PROFILE_REQUIRED')
    if env['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256']!='UNAPPROVED_REQUIRED_BEFORE_BUILD'or env['OROCONNECT_RELEASE_VERSION_CODE']!='11':
        raise RuntimeError('REVIEWED_OFFICIAL_VERSION11_PROFILE_REQUIRED')
    scope={'schema':'oroconnect.android-build-scope.v1','date':'2026-12-08',
        'authorization_basis':'Owner repeatedly requested the final standalone Android build using the existing project and signer; no purchase authorized.',
        'review_type':'ENGINEERING_BUILD_SCOPE_NOT_INSTITUTIONAL_APPROVAL',
        'baseline_upload_inventory_sha256':sha(inventory_raw),'transformation':'Copy exact inventory; replace only consolidated-release public review digest with SHA256 of this file.',
        'project':'@ianjames123/oroconnect-mobile','project_id':inventory['project_id'],'android_package':'com.oroconnect.mobile','version_code':11,
        'api':'https://oroconnect.tech/api/index.php','signer_sha256':'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
        'distribution':'PUBLIC_INTERNAL_LINKS_EXPLICITLY_RETAINED_BY_OWNER','resource_class':'medium','subscription':'Free',
        'release_scope':'core-services-kyc-disabled','real_id_processing_authorized':False,'biometric_processing_authorized':False,
        'automatic_account_activation_authorized':False,'institutional_approvals_fabricated':False,
        'backend_deployment_authorized_by_this_file':False,'paid_builds_authorized':False,
        'genuine_models_and_kyc_source_retained':True,'hosted_release_and_physical_android_acceptance':'NOT_YET_EXECUTED',
        'document_policy_status':'NO_APPROVED_FEES_REQUIREMENTS_OR_CASHIER_ASSIGNMENTS_FOUND; DO_NOT_INVENT_OR_ENABLE_RESTRICTED_ACTIONS'}
    if correction:
        scope['transformation']='Copy exact baseline inventory; replace public review digest; materialize only official applicationId and versionCode as literals for the EAS bare-project parser. Preserve all release/signing guards.'
        scope['supersedes_candidate']='e021d1fd-d533-4b87-a895-708cb2a62ca0; signing-scope incident preserved, not reused'
        scope['new_build_requires_review_after_signing_incident']=True
    binding=encoded(scope);pin=sha(binding)
    DEST.mkdir(parents=True);(DEST/'source').mkdir()
    (DEST/'BUILD-SCOPE.json').write_bytes(binding)
    for entry in files:
        path=DEST/'source'/entry['path'];path.parent.mkdir(parents=True,exist_ok=True)
        shutil.copyfile(source/entry['path'],path)
    env['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256']=pin
    (DEST/'source/eas.json').write_bytes(encoded(profile))
    if correction:
        gradle=DEST/'source/android/app/build.gradle';text=gradle.read_text(encoding='utf-8')
        replacements={"applicationId oroOfficialRelease ? 'com.oroconnect.mobile' : 'com.oroconnect.mobile.kycdev'":"applicationId 'com.oroconnect.mobile'",
            "versionCode oroOfficialRelease ? Integer.parseInt(System.getenv('OROCONNECT_RELEASE_VERSION_CODE') ?: '0') : 1":"versionCode 11"}
        for old,new in replacements.items():
            if text.count(old)!=1:raise RuntimeError('EXACT_NATIVE_METADATA_CORRECTION_REQUIRED')
            text=text.replace(old,new)
        gradle.write_text(text,encoding='utf-8',newline='\n')
    final=[]
    for entry in files:
        path=DEST/'source'/entry['path'];raw=path.read_bytes()
        final.append({'path':entry['path'],'bytes':len(raw),'sha256':sha(raw)})
    (DEST/'SOURCE-INVENTORY.json').write_bytes(encoded({'files':len(final),'bytes':sum(x['bytes']for x in final),
        'public_build_binding_sha256':pin,'source_uploaded':False,'build_started':False,'inventory':final}))
    (DEST/'SOURCE-SHA256SUMS.txt').write_text(''.join(x['sha256']+'  '+x['path']+'\n'for x in final),encoding='utf-8',newline='\n')
    print(json.dumps({'status':'OFFICIAL_ANDROID_VERSION11_SOURCE_PREPARED_NOT_UPLOADED','files':len(final),'public_build_binding_sha256':pin,
        'source_inventory_sha256':sha((DEST/'SOURCE-INVENTORY.json').read_bytes()),'backend_changed':False,'build_started':False}))

if __name__=='__main__':main()
