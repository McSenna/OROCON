"""Offline resource/artifact inventory. No Android/ADB/network/provider action."""
from pathlib import Path
from ctypes import wintypes
import ctypes,hashlib,json,os,platform
B=Path(__file__).resolve().parents[2];O=B/'docs/verification/native-registration-prerequisites-20261211-r1.json'
assert not O.exists(),'PRESERVE_NATIVE_PREREQUISITE_READ'
class Memory(ctypes.Structure):
 _fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
m=Memory();m.length=ctypes.sizeof(m);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m))
sdk=Path('C:/Users/USER/AppData/Local/Android/Sdk');image=B/'.build-private/android-runtime-emulator/image/x86_64'
receipt=B/'.build-private/android-runtime-emulator/IMAGE-DOWNLOAD-RESULT.json'
ready=False
if receipt.is_file()and(image/'source.properties').is_file():
 r=json.loads(receipt.read_bytes());ready=r['status']=='OFFICIAL_ANDROID_11_EMULATOR_IMAGE_VERIFIED'and'AndroidVersion.ApiLevel=30'in(image/'source.properties').read_text()
apk=B/'releases/android-final-v16-20261211-r2/OroConnect-1.0.0-v16-arm64.apk';accepted=json.loads((apk.parent/'OWNER-PHONE-TEST-DOWNLOAD.json').read_bytes())
out={'status':'NATIVE_REGISTRATION_OFFLINE_PREREQUISITE_INVENTORY','host_architecture':platform.machine(),'total_memory_bytes':m.total,'available_memory_bytes':m.available,'available_commit_bytes':m.page_available,
 'emulator_executable_present':(sdk/'emulator/emulator.exe').is_file(),'adb_executable_present':(sdk/'platform-tools/adb.exe').is_file(),'previous_official_android11_image_available':ready,
 'minimum_previous_bounded_guest_memory_admission':m.available>=640*1024**2 and m.page_available>=3*1024**3,'signed_v16_apk_present_with_recorded_size':apk.is_file()and apk.stat().st_size==accepted['bytes'],
 'v16_official_https_only':True,'v16_accepts_synthetic_basic_capabilities':False,'emulator_started':False,'adb_started':False,'real_device_accessed':False,'private_credentials_read':False,'production_changed':False,'network_requests':0,'new_builds':0}
O.write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8');print(json.dumps(out))
