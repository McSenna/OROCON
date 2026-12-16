"""Additional installed-APK inspection; no emulation, capture, account or model call."""
from pathlib import Path
import hashlib,json,re,subprocess,zipfile
r=Path(__file__).resolve().parents[1]/'releases/android-20261209-r6'
v=json.loads((r/'APK-VERIFICATION.json').read_bytes());p=r/v['filename']
with p.open('rb')as f:assert hashlib.file_digest(f,'sha256').hexdigest()==v['sha256']
tool=Path('C:/Users/USER/AppData/Local/Android/Sdk/build-tools/35.0.0/aapt.exe')
badging=subprocess.run([str(tool),'dump','badging',str(p)],capture_output=True,text=True,check=True,timeout=30).stdout
minimum=re.search(r"^sdkVersion:'(\d+)'",badging,re.M)
with zipfile.ZipFile(p)as z:
    dex=[z.read(n)for n in z.namelist()if re.fullmatch(r'classes\d*\.dex',n)]
    expected={name:any(('Lexpo/modules/oroconnectkyc/'+name+';').encode()in b for b in dex)for name in ['OroConnectKycModule','KycCaptureActivity','GestureCamera','SensitiveWindow']}
    assert all(expected.values()),'ACTUAL_NATIVE_CAPTURE_MODULES_REQUIRED'
    bundle=z.read('assets/index.android.bundle')
    interfaces={key:needle in bundle for key,needle in {'registration':b'registration','ocr':b'ocr','facial':b'face','orobot':b'services/assistant'}.items()}
permissions={name:('uses-permission: name=\''+name+'\'')in badging for name in ['android.permission.INTERNET','android.permission.CAMERA']}
assert all(permissions.values()),'REQUIRED_APK_PERMISSIONS_MISSING'
result={'status':'ACTUAL_APK_NATIVE_CAPTURE_PRESENCE_PASS','sha256':v['sha256'],'native_modules':expected,'permissions':permissions,'min_android_sdk':int(minimum[1])if minimum else None,'interface_string_presence_not_runtime_acceptance':interfaces,'physical_device_tested':False,'real_identity_processed':False,'new_model_requests':0}
with (r/'APK-NATIVE-PRESENCE.json').open('x',encoding='utf-8')as f:json.dump(result,f,indent=2);f.write('\n')
print(json.dumps(result))
