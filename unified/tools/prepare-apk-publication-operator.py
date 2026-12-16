"""Seal a guarded operator around the already verified actual public APK bytes."""
from pathlib import Path
import hashlib,io,json,re,tarfile
BASE=Path(__file__).resolve().parents[1]
OUT=BASE/'releases/android-publication-v11'
PRIOR=BASE/'releases/production-operational-ui-20261209-r1'
def sha(b):return hashlib.sha256(b).hexdigest()
def main():
    assert not (OUT/'operator.py').exists(),'PRESERVE_EXISTING_PUBLICATION_OPERATOR'
    v=json.loads((BASE/'releases/android-20261209-r6/APK-VERIFICATION.json').read_bytes())
    assert v['signature_cryptographically_verified']and v['backend_configuration_static_verified']and v['version_code']==11
    pins={'public/'+p.name:sha(p.read_bytes())for p in (OUT/'public').iterdir()}
    assert set(pins)=={'public/OroConnect.apk','public/OroConnect.apk.sha256','public/android-release.json'}
    assert pins['public/OroConnect.apk']==v['sha256']
    template=(BASE/'tools/official-release-config/public-apk-downloads.apache.in').read_text(encoding='utf-8')
    block='# BEGIN OROCONNECT_VERIFIED_ANDROID_DOWNLOAD_V11\n'+template+'# END OROCONNECT_VERIFIED_ANDROID_DOWNLOAD_V11\n'
    (OUT/'DOWNLOAD-BLOCK.txt').write_text(block,encoding='utf-8',newline='\n')
    constants={'PUBLIC_NAMES':set(pins),'PUBLIC_PINS':pins,'APK_SHA':v['sha256'],'APK_BYTES':v['bytes'],'SIGNER':v['signer_sha256'],'BUILD':v['build_id'],'BLOCK_SHA':sha(block.encode())}
    source='\n'.join(k+'='+repr(value)for k,value in constants.items())+'\n'+(BASE/'tools/official-release-config/verified-apk-publication.py.in').read_text(encoding='utf-8')
    compile(source,'reviewed_apk_publication','exec');(OUT/'operator.py').write_text(source,encoding='utf-8',newline='\n')
    notes='''VERIFIED ORIGINAL-SIGNED ANDROID DOWNLOAD -- OFFICIAL WEBSITE ONLY
Actual Expo build71dc3096-8127-4a3e-bba1-c6ae71967c58 FINISHED successfully.
Actual APK was verified by Android aapt and apksigner: com.oroconnect.mobile,
versionName1.0.0, versionCode11, arm64-v8a, original SHA256 signing certificate.
Embedded Expo runtime configuration and standalone bundle target official HTTPS
/api/index.php, original project, existing privacy/security release gates.
Publish exact reviewed APK, SHA256 file and metadata at stable official
/downloads/OroConnect.apk. Existing website Download APK design automatically
uses verified metadata; version/file size/checksum appear without redesign.
Anonymous download requires no Expo account. No private key, credential, ID,
SQL, original source archive or unfinished APK is published.
Admit only exact currentR7 orR8 vhosts and unchanged Apache/MariaDB generations.
OroBot is independent: publication neither starts/stops it nor changes its guards.
Create root-owned immutable version directory and current link under the public
download parent. Refuse an existing current link/release rather than overwrite.
Add only the reviewed download Alias/directory block to both official vhosts.
Preserve API/frontend routing, TLS, accounts, database and model configuration.
Configtest, graceful reload and local anonymous TLS metadata/size/MIME/range
checks precede success. Guarded routing-only rollback; preserve attempt evidence.
No database restore, new migration, Expo submission, signing key or paid service.
External full-download SHA256 and physical Android tests still follow publication.
'''
    (OUT/'RUN-SHEET.txt').write_text(notes,encoding='utf-8',newline='\n')
    members=sorted(list(pins)+['DOWNLOAD-BLOCK.txt','operator.py','RUN-SHEET.txt'])
    review=''.join(sha((OUT/name).read_bytes())+'  '+name+'\n'for name in members)
    (OUT/'REVIEW-SHA256SUMS.txt').write_text(review,encoding='utf-8',newline='\n')
    with tarfile.open(OUT/'publication.tar','x',format=tarfile.USTAR_FORMAT)as t:
        for name in sorted(members+['REVIEW-SHA256SUMS.txt']):
            raw=(OUT/name).read_bytes();m=tarfile.TarInfo(name);m.size=len(raw);m.uid=m.gid=0;m.mode=0o400;m.mtime=0;t.addfile(m,io.BytesIO(raw))
    archive=OUT/'publication.tar';size=archive.stat().st_size
    transfer=''.join(sha((OUT/n).read_bytes())+'  '+n+'\n'for n in ['publication.tar','REVIEW-SHA256SUMS.txt'])
    (OUT/'TRANSFER-SHA256SUMS.txt').write_text(transfer,encoding='utf-8',newline='\n')
    stage=(PRIOR/'STAGE-AND-APPLY.COMMAND.txt').read_text(encoding='utf-8')
    stage=re.sub(r'^SIZE=\d+$','SIZE='+str(size),stage,flags=re.M)
    stage=re.sub(r"^ARCHIVE='[a-f0-9]+'$","ARCHIVE='"+sha(archive.read_bytes())+"'",stage,flags=re.M)
    stage=re.sub(r"^REVIEW='[a-f0-9]+'$","REVIEW='"+sha(review.encode())+"'",stage,flags=re.M)
    stage=re.sub(r'^ALLOWED=.*$','ALLOWED='+repr(set(members+['REVIEW-SHA256SUMS.txt'])),stage,flags=re.M)
    stage=stage.replace('oroconnect-production-operational-ui-20261209-r1.tar','oroconnect-android-publication-v11.tar').replace('official-operational-ui-20261209-r1','official-android-publication-20261209-r1').replace('ORO_OPERATIONAL_UI_STAGE_AND_APPLY','ORO_VERIFIED_APK_STAGE_AND_PUBLISH').replace('OPERATIONAL_UI_SOURCE_VERIFIED_STAGED_NO_DATABASE','VERIFIED_APK_SOURCE_STAGED_NOT_YET_PUBLISHED').replace('OFFICIAL_OPERATIONAL_UI_EXIT_CODE','OFFICIAL_APK_PUBLICATION_EXIT_CODE').replace('item.size>4194304','item.size>'+str(v['bytes']+1048576)).replace('--foreground 180s','--foreground 300s')
    (OUT/'STAGE-AND-PUBLISH.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    upload=(PRIOR/'owner_upload.py').read_text(encoding='utf-8').replace("archive=ROOT/'patch.tar'","archive=ROOT/'publication.tar'").replace("expected['patch.tar']","expected['publication.tar']").replace('oroconnect-production-operational-ui-20261209-r1.tar','oroconnect-android-publication-v11.tar').replace('EXCLUSIVE_OPERATIONAL_UI_UPLOAD','EXCLUSIVE_VERIFIED_APK_UPLOAD').replace('1280001',str(size+1)).replace('timeout=150','timeout=300').replace('/usr/bin/timeout 120s','/usr/bin/timeout 240s')
    assert str(size+1)in upload
    (OUT/'owner_upload.py').write_text(upload,encoding='utf-8',newline='\n')
    result={'status':'ORIGINAL_SIGNED_APK_PUBLICATION_OPERATOR_READY_NOT_UPLOADED','review_sha256':sha(review.encode()),'command_sha256':sha(stage.encode()),'transfer_sha256':sha(transfer.encode()),'archive_sha256':sha(archive.read_bytes()),'archive_bytes':size,'public_apk_sha256':v['sha256'],'public_apk_bytes':v['bytes'],'package':v['package'],'version_code':11,'signer_sha256':v['signer_sha256'],'database_changes':False,'production_changed':False}
    (OUT/'OPERATOR-PREPARATION.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps(result))
if __name__=='__main__':main()
