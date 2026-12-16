"""Owner-run one-shot finished-APK download/verification;no cloud build or deploy.
All child scripts are pinned. Stops on failure;preserves partials and receipts.
The artifact test URL is printed ONLY after cryptographic/static verification.
"""
from pathlib import Path
from datetime import datetime,timezone
import hashlib,json,re,subprocess,sys
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v12-20261210-r1'
PINS={'download-android-v12-apk.py':'9813f8d676b6f4f6b5a55f1d5e20af733ac8aaecd4ec6893682771b92057ea2d',
 'verify-android-v12-apk.py':'a5692708cc144b21e287c9b15e615ee7b5fcc12249ece4e0751a1c5e02af70af',
 'verify-android-v12-native-presence.py':'08f96d211db98081f76a6a283089ad464f80dd381838f8e58f8032c5db358015'}
def sha(raw):return hashlib.sha256(raw).hexdigest()
def require(v,c):
 if not v:raise RuntimeError(c)
def main():
 require(sys.argv[1:]==['--owner-run-finished-apk-check'],'EXPLICIT_OWNER_RUN_REQUIRED')
 require(sha((R/'REVIEW-SHA256SUMS.txt').read_bytes())=='fa37e5193740007cefd57638879dd6ecc69bd624f61f00acbe2e281bd22701c4','AUTHORIZED_REVIEW_REQUIRED')
 for name,pin in PINS.items():require(sha((B/'tools'/name).read_bytes())==pin,'PINNED_VERIFICATION_SCRIPT_REQUIRED')
 attempt=R/'OWNER-APK-VERIFICATION-ATTEMPT.json'
 require(not attempt.exists(),'PRESERVE_VERIFICATION_ATTEMPT_NO_RETRY')
 require(not(R/'APK-DOWNLOAD.json').exists()and not(R/'OroConnect-1.0.0-v12-arm64.apk').exists()and not(R/'OroConnect-1.0.0-v12-arm64.apk.partial').exists(),'PRESERVE_EXISTING_ARTIFACT_STATE')
 with attempt.open('x',encoding='utf-8')as f:json.dump({'status':'OWNER_RUN_FINISHED_ARTIFACT_VERIFICATION_ATTEMPT','build_id':'1d425e4d-2500-44ae-9b5d-7a38e3f43d48','created_at':datetime.now(timezone.utc).isoformat(),'new_eas_builds':0,'production_changed':False,'automatic_retry':False},f,indent=2)
 for name in PINS:
  result=subprocess.run([sys.executable,'-I','-S','-B',str(B/'tools'/name)],cwd=B,capture_output=True,text=True,timeout=240)
  if result.returncode!=0:
   code='FINISHED_ARTIFACT_CHECK_UNCONFIRMED'
   for line in result.stdout.splitlines():
    try:value=json.loads(line)
    except ValueError:continue
    if isinstance(value,dict)and re.fullmatch('[A-Z_]+',str(value.get('code',''))):code=value['code']
   print(json.dumps({'status':'V12_DOWNLOAD_VERIFICATION_STOP_PRESERVE_NO_RETRY','stage':name,'code':code,'exit_code':result.returncode,'new_eas_builds':0,'production_changed':False}));return 1
 verified=json.loads((R/'APK-VERIFICATION.json').read_bytes());native=json.loads((R/'APK-NATIVE-PRESENCE.json').read_bytes());link=json.loads((R/'APK-TEST-LINK.PRIVATE.json').read_bytes())
 require(verified['status']=='APK_STATIC_VERIFICATION_PASS_DEVICE_AND_LIVE_ACCEPTANCE_PENDING'and verified['version_code']==12 and verified['preserved_signer_matches']is True and native['status']=='V12_APK_NATIVE_CAPTURE_SECURITY_AND_INTERFACE_PRESENCE_PASS','ALL_APK_CHECKS_REQUIRED_BEFORE_TEST_LINK')
 report={'status':'V12_APK_VERIFIED_OWNER_PHYSICAL_ACCEPTANCE_PENDING','build_id':verified['build_id'],'package':verified['package'],'version_code':12,'signer_sha256':verified['signer_sha256'],'sha256':verified['sha256'],'bytes':verified['bytes'],'api':verified['api_base_url'],'test_download_url':link['url'],'anonymous_download_verified':True,'physical_device_tested':False,'official_website_changed':False,'new_eas_builds':0,'automatic_retry':False}
 with(R/'OWNER-PHONE-TEST-DOWNLOAD.json').open('x',encoding='utf-8')as f:json.dump(report,f,indent=2)
 print(json.dumps(report));return 0
if __name__=='__main__':
 try:raise SystemExit(main())
 except Exception as e:
  code=str(e)if isinstance(e,RuntimeError)and re.fullmatch('[A-Z_]+',str(e))else'FINISHED_ARTIFACT_CHECK_STOP_PRESERVE'
  print(json.dumps({'status':'V12_DOWNLOAD_VERIFICATION_STOP_PRESERVE_NO_RETRY','code':code,'new_eas_builds':0,'production_changed':False}));raise SystemExit(1)
