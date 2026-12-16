"""Build a public-download packet ONLY from this completed, cryptographically verified APK.

No network, source upload, server/configuration changes or Expo build submission.
"""
from pathlib import Path
from datetime import datetime,timezone
import hashlib,json,re,shutil

BASE=Path(__file__).resolve().parents[1]
CANDIDATE=BASE/'releases/android-20261209-r3'
BUILD='1a8ea5e0-35be-43d2-ad7a-bec72a06a575'
SIGNER='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b'

def require(value,code):
    if not value:raise RuntimeError(code)

def sha(p):
    with p.open('rb')as f:return hashlib.file_digest(f,'sha256').hexdigest()

def main():
    packet=BASE/'releases/android-publication-v11'
    require(not packet.exists(),'PRESERVE_EXISTING_PUBLICATION_PACKET')
    statuses=sorted(CANDIDATE.glob('BUILD-STATUS-*.json'))
    require(bool(statuses),'COMPLETED_BUILD_RECEIPT_REQUIRED')
    status=json.loads(statuses[-1].read_text())
    require(status.get('build_id')==BUILD and status.get('build_status')=='FINISHED','COMPLETED_BUILD_REQUIRED_NO_PUBLICATION')
    v=json.loads((CANDIDATE/'APK-VERIFICATION.json').read_text())
    require(v.get('status')=='APK_STATIC_VERIFICATION_PASS_DEVICE_AND_LIVE_ACCEPTANCE_PENDING'
        and v.get('build_id')==BUILD and v.get('package')=='com.oroconnect.mobile'
        and v.get('version_code')==11 and v.get('version_name')=='1.0.0'
        and v.get('signer_sha256')==SIGNER and v.get('signature_cryptographically_verified')is True
        and v.get('preserved_signer_matches')is True and v.get('backend_configuration_static_verified')is True
        and v.get('official_api_url_in_bundle')is True and v.get('api_base_url')=='https://oroconnect.tech/api/index.php'
        and v.get('native_abis')==['arm64-v8a'],'ACTUAL_APK_AND_BACKEND_CONFIGURATION_VERIFICATION_REQUIRED')
    apk=CANDIDATE/'OroConnect-1.0.0-v11-arm64.apk'
    require(apk.is_file()and not apk.is_symlink()and sha(apk)==v['sha256']
        and apk.stat().st_size==v['bytes'],'VERIFIED_APK_BYTES_CHANGED')
    require(re.fullmatch('[a-f0-9]{64}',v['sha256'])is not None,'APK_SHA256_REQUIRED')
    packet.mkdir()
    public=packet/'public';public.mkdir()
    with apk.open('rb')as src,(public/'OroConnect.apk').open('xb')as dst:shutil.copyfileobj(src,dst)
    require(sha(public/'OroConnect.apk')==v['sha256'],'PUBLICATION_COPY_HASH_MISMATCH')
    metadata={'schema':'oroconnect.android-release.v1','status':'VERIFIED','package':v['package'],
        'version_code':11,'version_name':v['version_name'],'bytes':v['bytes'],'sha256':v['sha256'],
        'signer_sha256':SIGNER,'download_url':'/downloads/OroConnect.apk',
        'api_base_url':v['api_base_url'],'native_abis':v['native_abis'],'verified_at':v['verified_at']}
    (public/'android-release.json').write_text(json.dumps(metadata,indent=2)+'\n',encoding='utf-8',newline='\n')
    (public/'OroConnect.apk.sha256').write_text(v['sha256']+'  OroConnect.apk\n',encoding='ascii',newline='\n')
    (packet/'PUBLIC-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.name+'\n'for p in sorted(public.iterdir())),encoding='ascii',newline='\n')
    result={'status':'VERIFIED_APK_PUBLICATION_PACKET_READY_NOT_UPLOADED_OR_PUBLISHED',
        'prepared_at':datetime.now(timezone.utc).isoformat(),'build_id':BUILD,
        'public_files':3,'stable_url':'https://oroconnect.tech/downloads/OroConnect.apk',
        'manifest_sha256':sha(packet/'PUBLIC-SHA256SUMS.txt'),'anonymous_download_requires_no_expo_account':True,
        'live_anonymous_download_verified':False,'physical_android_verified':False,
        'production_changed':False,'existing_download_link_changed':False}
    (packet/'PREPARATION.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n')
    print(json.dumps(result))

if __name__=='__main__':
    try:main()
    except Exception as e:
        code=str(e)if type(e)is RuntimeError else 'PUBLICATION_PREPARATION_UNCONFIRMED'
        print(json.dumps({'status':'NO_PUBLICATION_PRESERVE','code':code,'production_changed':False}))
        raise SystemExit(1)
