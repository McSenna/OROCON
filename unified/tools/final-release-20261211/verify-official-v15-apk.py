"""Inspect the actual owner-authorized APK with installed Android tools. No device changes."""
from pathlib import Path
import hashlib,json,re,subprocess,zipfile
from datetime import datetime,timezone

ROOT=Path(__file__).resolve().parents[2]/'releases/android-final-v15-20261211-r3'
BUILD=json.loads((ROOT/'BUILD-SUBMISSION.json').read_bytes())['builds'][0]['id']
PUBLIC_SCOPE_PIN='8b168e7a5b39dc76d3ba3513d571f30b206257dd5540ec0e6bf58ddee94973ad'
SDK=Path('C:/Users/USER/AppData/Local/Android/Sdk/build-tools/35.0.0')
JAVA=Path('C:/Program Files/Android/Android Studio/jbr/bin/java.exe')
SIGNER='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b'

def require(value,code):
    if not value:raise RuntimeError(code)

def main():
    apk=ROOT/'OroConnect-1.0.0-v15-arm64.apk'
    require(not (ROOT/'APK-VERIFICATION.json').exists(),'PRESERVE_EXISTING_APK_VERIFICATION')
    download=json.loads((ROOT/'APK-DOWNLOAD.json').read_text())
    require(download.get('build_id')==BUILD,'APPROVED_EXISTING_BUILD_REQUIRED')
    require(hashlib.sha256((ROOT/'BUILD-SCOPE.json').read_bytes()).hexdigest()==PUBLIC_SCOPE_PIN,'REVIEWED_BUILD_SCOPE_REQUIRED')
    with apk.open('rb')as f:digest=hashlib.file_digest(f,'sha256').hexdigest()
    require(digest==download['sha256'] and apk.stat().st_size==download['bytes'],'APK_DOWNLOAD_HASH_MISMATCH')
    def run(args):
        r=subprocess.run([str(v)for v in args],capture_output=True,text=True,timeout=60)
        require(r.returncode==0,'ANDROID_TOOL_REJECTED_APK')
        return r.stdout
    badging=run([SDK/'aapt.exe','dump','badging',apk])
    package=re.search(r"^package: name='([^']+)' versionCode='([^']+)' versionName='([^']+)'",badging,re.M)
    require(package and package[1]=='com.oroconnect.mobile' and package[2]=='15' and package[3]=='1.0.0','APK_IDENTITY_MISMATCH')
    certificates=run([JAVA,'-Xmx128m','-XX:ActiveProcessorCount=1','-jar',SDK/'lib/apksigner.jar','verify','--verbose','--print-certs',apk])
    signers=re.findall(r'^Signer #\d+ certificate SHA-256 digest: ([0-9a-fA-F]+)$',certificates,re.M)
    require([v.lower()for v in signers]==[SIGNER],'APK_ORIGINAL_SIGNER_REQUIRED')
    with zipfile.ZipFile(apk)as z:
        require(z.testzip()is None,'APK_ZIP_INTEGRITY_STOP')
        names=z.namelist()
        abis=sorted({n.split('/')[1]for n in names if n.startswith('lib/') and n.endswith('.so')})
        require(abis==['arm64-v8a'],'APK_ABI_MISMATCH')
        require('assets/index.android.bundle'in names,'STANDALONE_BUNDLE_REQUIRED')
        bundle=z.read('assets/index.android.bundle')
        official_host=b'oroconnect.tech'in bundle
        full_api=b'https://oroconnect.tech/api/index.php'in bundle
        require(official_host and full_api and PUBLIC_SCOPE_PIN.encode()in bundle,'APK_OFFICIAL_API_NOT_CONFIRMED')
        require(bundle[:8]==bytes.fromhex('c61fbc03c103191f'),'APK_HERMES_BUNDLE_REQUIRED')
        # A hostname string alone cannot prove the active runtime configuration.
        # Expo's embedded configuration, when present, must independently match.
        embedded=[]
        for name in names:
            # Installed expo-constants emits assets/app.config and loads that
            # exact asset at runtime (get-app-config-android.gradle/ConstantsService).
            if not name.startswith('assets/')or not (name.endswith(('.json','.manifest'))or name=='assets/app.config')or z.getinfo(name).file_size>262144:continue
            try:value=json.loads(z.read(name))
            except (ValueError,UnicodeError):continue
            if not isinstance(value,dict):continue
            extra=value.get('extra',{})
            if isinstance(extra,dict)and extra.get('eas',{}).get('projectId')=='611892ec-c705-455a-99dd-8983f07c95ae':
                require(extra.get('apiBase')=='https://oroconnect.tech/api/index.php'
                    and extra.get('registrationMode')=='official-release'
                    and extra.get('releaseScope')=='basic-ocr-manual-review'
                    and extra.get('releaseApprovalSha256')==PUBLIC_SCOPE_PIN,
                    'APK_EMBEDDED_RUNTIME_CONFIGURATION_MISMATCH')
                embedded.append(name)
        require(bool(embedded),'APK_EMBEDDED_RUNTIME_CONFIGURATION_REQUIRED')
        require(not any(n.lower().endswith(('.jks','.keystore','.sql','.env'))for n in names),'PRIVATE_FILE_IN_APK_STOP')
    result={'status':'APK_STATIC_VERIFICATION_PASS_DEVICE_AND_LIVE_ACCEPTANCE_PENDING',
        'build_id':download['build_id'],'filename':apk.name,'sha256':digest,'bytes':apk.stat().st_size,
        'verified_at':datetime.now(timezone.utc).isoformat(),
        'package':package[1],'version_code':15,'version_name':package[3],
        'signature_cryptographically_verified':True,'signer_sha256':SIGNER,'preserved_signer_matches':True,
        'native_abis':abis,'standalone_javascript_present':True,'official_hostname_in_bundle':official_host,
        'official_api_url_in_bundle':full_api,'embedded_runtime_configuration_files':embedded,
        'backend_configuration_static_verified':bool(embedded),'api_base_url':'https://oroconnect.tech/api/index.php',
        'endpoint_runtime_connectivity_verified':False,'physical_device_tested':False,'production_deployed':False,'upgrade_from_accepted_v14_static_compatible':True,'upgrade_data_preservation_physically_tested':False}
    with (ROOT/'APK-VERIFICATION.json').open('x',encoding='utf-8',newline='\n')as f:
        json.dump(result,f,indent=2);f.write('\n')
    print(json.dumps(result))

if __name__=='__main__':
    try:main()
    except Exception as e:
        code=str(e)if type(e)is RuntimeError else 'APK_INSPECTION_UNCONFIRMED'
        print(json.dumps({'status':'APK_VERIFICATION_STOP_PRESERVE','code':code,'device_changed':False}))
        raise SystemExit(1)
