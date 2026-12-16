"""Inspect actual v12 native registration and permission presence,not runtime."""
from pathlib import Path
import hashlib,json,re,subprocess,zipfile
R=Path(__file__).resolve().parents[2]/'releases/android-final-v17-20261211-r3';O=R/'APK-NATIVE-PRESENCE.json'
assert not O.exists(),'PRESERVE_NATIVE_INSPECTION'
v=json.loads((R/'APK-VERIFICATION.json').read_bytes());apk=R/v['filename']
assert v['version_code']==17 and v['preserved_signer_matches']is True
with apk.open('rb')as f:assert hashlib.file_digest(f,'sha256').hexdigest()==v['sha256']
tool=Path('C:/Users/USER/AppData/Local/Android/Sdk/build-tools/35.0.0/aapt.exe')
badging=subprocess.run([str(tool),'dump','badging',str(apk)],capture_output=True,text=True,check=True,timeout=30).stdout
minimum=re.search(r"^sdkVersion:'(\d+)'",badging,re.M)
with zipfile.ZipFile(apk)as z:
 dex=[z.read(n)for n in z.namelist()if re.fullmatch(r'classes\d*\.dex',n)]
 names=['OroConnectKycModule','KycCaptureActivity','GestureCamera','SensitiveWindow','GestureSequence','PaymentPdfPrint']
 native={name:any(('Lexpo/modules/oroconnectkyc/'+name+';').encode()in b for b in dex)for name in names}
 assert all(native.values()),'NATIVE_REGISTRATION_CAMERA_SECURITY_REQUIRED'
 assert any(b'Lexpo/modules/camera/CameraViewModule;'in b for b in dex)and any(b'Lexpo/modules/camera/ExpoCameraView;'in b for b in dex),'ORDINARY_EXPO_CAMERA_CLASSES_REQUIRED'
 ordinary_photo_markers=[b'Capture face photo',b'register/intake/manual-photo',b'MANUAL_PHOTO_RECEIPT_UNCONFIRMED']
 assert all(marker in z.read('assets/index.android.bundle')for marker in ordinary_photo_markers),'ORDINARY_PHOTO_CONTROLLER_REQUIRED'
 bundle=z.read('assets/index.android.bundle')
 interfaces={k:needle in bundle for k,needle in {'registration':b'registration','ocr':b'ocr','facial':b'face','orobot':b'services/assistant','appointments':b'appointment','complaints':b'complaint','documents':b'expected_policy_sha256','notifications':b'notification'}.items()}
 assert all(interfaces.values()),'EXPECTED_INTERFACE_CONTRACTS_REQUIRED'
permissions={name:('uses-permission: name=\''+name+'\'')in badging for name in ['android.permission.INTERNET','android.permission.CAMERA']}
assert all(permissions.values())and int(minimum[1])==24,'APK_PERMISSION_AND_MINIMUM_SDK_REQUIRED'
result={'status':'V17_APK_NATIVE_CAPTURE_SECURITY_AND_INTERFACE_PRESENCE_PASS','sha256':v['sha256'],'native_modules':native,'permissions':permissions,'min_android_sdk':24,'interface_strings_present':interfaces,'native_initialization_executed':False,'physical_device_tested':False,'real_identity_processed':False,'new_model_requests':0,'production_changed':False}
with O.open('x',encoding='utf-8')as f:json.dump(result,f,indent=2)
print(json.dumps(result))
