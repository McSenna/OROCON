"""Preserve the timed-out transfer; prepare small, pinned direct-Expo staging."""
from pathlib import Path
from urllib.parse import urlsplit
import hashlib,io,json,re,shutil,tarfile
B=Path(__file__).resolve().parents[1];PRIOR=B/'releases/android-publication-v11';OUT=B/'releases/android-publication-v11-direct'
def sha(b):return hashlib.sha256(b).hexdigest()
def main():
    assert not OUT.exists(),'PRESERVE_EXISTING_DIRECT_PACKET'
    candidate=B/'releases/android-20261209-r6';v=json.loads((candidate/'APK-VERIFICATION.json').read_bytes())
    meta=json.loads(sorted(candidate.glob('BUILD-ARTIFACT-METADATA-*.json'))[-1].read_bytes())
    url=meta['artifacts']['applicationArchiveUrl'];u=urlsplit(url)
    assert u.scheme=='https'and u.hostname=='expo.dev'and not(u.username or u.password or u.query or u.fragment)and re.fullmatch(r'/artifacts/eas/[A-Za-z0-9_-]+\.apk',u.path)
    OUT.mkdir();members=[]
    for name in ['operator.py','DOWNLOAD-BLOCK.txt','public/android-release.json','public/OroConnect.apk.sha256']:
        p=OUT/name;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(PRIOR/name,p);members.append(name)
    notes=(PRIOR/'RUN-SHEET.txt').read_text(encoding='utf-8')+'''\nTRANSFER CORRECTION ONLY
The76MB SSH transfer timed out and is preserved without a retry/overwrite.
Upload this small operator/metadata packet only. Root staging fetches the public
finished Expo artifact through an exact HTTPS hostname allowlist; no private Expo
session/token is sent. Bound byte count and full SHA256 must match the actual
original-signed APK verified locally before the publication operator can run.
Preserve partial downloads and stop on any failure; no automatic download retry.
The APK, signer, version, API binding and publication operator remain unchanged.
'''
    (OUT/'RUN-SHEET.txt').write_text(notes,encoding='utf-8',newline='\n');members.append('RUN-SHEET.txt')
    pins={n:sha((OUT/n).read_bytes())for n in members};pins['public/OroConnect.apk']=v['sha256']
    review=''.join(pins[n]+'  '+n+'\n'for n in sorted(pins));(OUT/'REVIEW-SHA256SUMS.txt').write_text(review,encoding='utf-8',newline='\n')
    with tarfile.open(OUT/'publication-stage.tar','x',format=tarfile.USTAR_FORMAT)as t:
        for n in sorted(members+['REVIEW-SHA256SUMS.txt']):
            raw=(OUT/n).read_bytes();m=tarfile.TarInfo(n);m.size=len(raw);m.uid=m.gid=0;m.mode=0o400;m.mtime=0;t.addfile(m,io.BytesIO(raw))
    archive=OUT/'publication-stage.tar';size=archive.stat().st_size
    stage=(PRIOR/'STAGE-AND-PUBLISH.COMMAND.txt').read_text(encoding='utf-8')
    stage=re.sub(r'^SIZE=\d+$','SIZE='+str(size),stage,flags=re.M)
    stage=re.sub(r"^ARCHIVE='[a-f0-9]+'$","ARCHIVE='"+sha(archive.read_bytes())+"'",stage,flags=re.M)
    stage=re.sub(r"^REVIEW='[a-f0-9]+'$","REVIEW='"+sha(review.encode())+"'",stage,flags=re.M)
    stage=re.sub(r'^ALLOWED=.*$','ALLOWED='+repr(set(members+['REVIEW-SHA256SUMS.txt'])),stage,flags=re.M)
    stage=stage.replace('oroconnect-android-publication-v11.tar','oroconnect-android-publication-v11-direct-stage.tar')
    stage=stage.replace(" if name not in members or hashlib.sha256(members[name]).hexdigest()!=pin:raise RuntimeError('PATCH_MEMBER_PIN_STOP')"," if name=='public/OroConnect.apk':\n  if pin!='"+v['sha256']+"':raise RuntimeError('VERIFIED_APK_PIN_STOP')\n elif name not in members or hashlib.sha256(members[name]).hexdigest()!=pin:raise RuntimeError('PATCH_MEMBER_PIN_STOP')")
    download='''# Root operator remains unstarted until the exact verified APK is present.
import urllib.request,urllib.parse
class ExactExpoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,request,fp,code,msg,headers,newurl):
  u=urllib.parse.urlsplit(newurl)
  if u.scheme!='https' or u.username or u.password or u.hostname not in ('expo.dev','api.expo.dev','wf-artifacts.eascdn.net','artifacts.eascdn.net','storage.googleapis.com'):raise RuntimeError('TRUSTED_EXPO_REDIRECT_REQUIRED')
  return super().redirect_request(request,fp,code,msg,headers,newurl)
opener=urllib.request.build_opener(ExactExpoRedirect())
target=root/'public/OroConnect.apk';partial=target.with_name(target.name+'.partial')
if os.path.lexists(target)or os.path.lexists(partial):raise RuntimeError('PRESERVE_EXISTING_APK_DOWNLOAD_NO_RETRY')
fd=os.open(partial,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o400)
h=hashlib.sha256();total=0
with os.fdopen(fd,'wb')as sink,opener.open(ARTIFACT_URL,timeout=60)as response:
 if response.status!=200:raise RuntimeError('EXPO_ARTIFACT_200_REQUIRED')
 while True:
  chunk=response.read(1048576)
  if not chunk:break
  total+=len(chunk)
  if total>APK_BYTES:raise RuntimeError('APK_SIZE_BOUND_REQUIRED')
  h.update(chunk);sink.write(chunk)
 sink.flush();os.fsync(sink.fileno())
if total!=APK_BYTES or h.hexdigest()!=APK_SHA:raise RuntimeError('ACTUAL_VERIFIED_APK_CHECKSUM_REQUIRED')
os.link(partial,target,follow_symlinks=False);partial.unlink()
print('ACTUAL_ORIGINAL_SIGNED_APK_BYTES_FETCHED_SHA256_VERIFIED_NOT_YET_PUBLISHED',flush=True)
'''
    download=download.replace('ARTIFACT_URL',repr(url)).replace('APK_BYTES',str(v['bytes'])).replace('APK_SHA',repr(v['sha256']))
    marker="print('VERIFIED_APK_SOURCE_STAGED_NOT_YET_PUBLISHED',flush=True)"
    assert marker in stage and "if name=='public/OroConnect.apk':"in stage
    stage=stage.replace(marker,download+'\n'+marker)
    compile(stage.split("<<'ORO_VERIFIED_APK_STAGE_AND_PUBLISH'\n",1)[1].split('\nORO_VERIFIED_APK_STAGE_AND_PUBLISH',1)[0],'direct_verified_apk_stage','exec')
    (OUT/'STAGE-AND-PUBLISH.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    transfer=''.join(sha((OUT/n).read_bytes())+'  '+n+'\n'for n in ['publication-stage.tar','REVIEW-SHA256SUMS.txt'])
    (OUT/'TRANSFER-SHA256SUMS.txt').write_text(transfer,encoding='utf-8',newline='\n')
    upload=(PRIOR/'owner_upload.py').read_text(encoding='utf-8').replace('publication.tar','publication-stage.tar').replace('oroconnect-android-publication-v11.tar','oroconnect-android-publication-v11-direct-stage.tar').replace('EXCLUSIVE_VERIFIED_APK_UPLOAD','EXCLUSIVE_DIRECT_APK_STAGE_UPLOAD').replace('76247041',str(size+1))
    assert str(size+1)in upload
    (OUT/'owner_upload.py').write_text(upload,encoding='utf-8',newline='\n')
    result={'status':'SMALL_VERIFIED_APK_DIRECT_STAGE_READY_NOT_UPLOADED','review_sha256':sha(review.encode()),'command_sha256':sha(stage.encode()),'transfer_sha256':sha(transfer.encode()),'archive_sha256':sha(archive.read_bytes()),'archive_bytes':size,'actual_apk_sha256':v['sha256'],'actual_apk_bytes':v['bytes'],'prior_failed_transfer_preserved':True,'cloud_builds_submitted':0,'production_changed':False}
    (OUT/'PREPARATION.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps(result))
if __name__=='__main__':main()
