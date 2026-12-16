"""Download the FINISHED authorized APK anonymously;no Expo session sent to CDN.
Exact build metadata required;bounded HTTPS redirects;preserve failed partials.
"""
from pathlib import Path
from urllib.parse import urlsplit,urljoin
from urllib.error import HTTPError
from datetime import datetime,timezone
import hashlib,json,re,time,urllib.request
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v16-20261211-r2';BUILD=json.loads((R/'BUILD-SUBMISSION.json').read_bytes())['builds'][0]['id']
def require(v,c):
 if not v:raise RuntimeError(c)
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*a,**k):return None
def main():
 target=R/'OroConnect-1.0.0-v16-arm64.apk';partial=target.with_suffix('.apk.partial')
 require(not target.exists()and not partial.exists()and not(R/'APK-DOWNLOAD.json').exists(),'PRESERVE_EXISTING_APK_DOWNLOAD')
 statuses=[json.loads(p.read_bytes())for p in R.glob('BUILD-STATUS-*.json')]
 require(any(v['build_id']==BUILD and v['build_status']=='FINISHED'and v['version_code']=='16'for v in statuses),'FINISHED_AUTHORIZED_VERSION16_BUILD_REQUIRED')
 metas=sorted(R.glob('BUILD-ARTIFACT-METADATA-*.json'),key=lambda p:p.stat().st_mtime,reverse=True);require(bool(metas),'FINISHED_BUILD_ARTIFACT_METADATA_REQUIRED')
 meta=json.loads(metas[0].read_bytes());require(meta['build_id']==BUILD,'AUTHORIZED_ARTIFACT_BUILD_REQUIRED')
 initial=meta['artifacts'].get('applicationArchiveUrl')or meta['artifacts'].get('buildUrl');location=initial
 allowed={'artifacts.eascdn.net','wf-artifacts.eascdn.net','expo.dev','api.expo.dev','exp.host','storage.googleapis.com'}
 opener=urllib.request.build_opener(NoRedirect());response=None;chain=[];began=time.monotonic()
 for _ in range(5):
  u=urlsplit(location);require(u.scheme=='https'and u.hostname in allowed and not u.username and not u.password and not u.fragment and u.port in [None,443],'TRUSTED_EXPO_HTTPS_ARTIFACT_REQUIRED')
  req=urllib.request.Request(location,headers={'User-Agent':'undici','Accept':'application/octet-stream'},method='GET')
  try:response=opener.open(req,timeout=30)
  except HTTPError as e:
   if e.code in [301,302,303,307,308]:response=e
   else:raise
  chain.append({'host':u.hostname,'status':response.status})
  if response.status in [301,302,303,307,308]:
   next_location=response.headers.get('location');response.close();require(bool(next_location),'ARTIFACT_REDIRECT_TARGET_REQUIRED');location=urljoin(location,next_location);response=None;continue
  require(response.status==200,'ANONYMOUS_APK_DOWNLOAD_REQUIRED');break
 require(response is not None and response.status==200,'ARTIFACT_REDIRECT_BOUND_REQUIRED')
 maximum=512*1024**2;declared=int(response.headers.get('content-length','0'));require(0<=declared<=maximum,'APK_SIZE_BOUND_REQUIRED')
 digest=hashlib.sha256();count=0;prefix=b''
 with partial.open('xb')as f:
  while True:
   chunk=response.read(1024**2)
   if not chunk:break
   count+=len(chunk);require(count<=maximum and time.monotonic()-began<=180,'APK_STREAM_BOUND_REQUIRED')
   if not prefix:prefix=chunk[:4]
   f.write(chunk);digest.update(chunk)
 response.close();require(count>1024**2 and prefix==b'PK\x03\x04'and(declared==0 or declared==count),'APK_DOWNLOAD_COMPLETENESS_REQUIRED')
 require(not target.exists(),'EXCLUSIVE_APK_FINAL_NAME_REQUIRED');partial.rename(target)
 receipt={'status':'APK_DOWNLOADED_NOT_YET_VERIFIED','build_id':BUILD,'filename':target.name,'bytes':count,'sha256':digest.hexdigest(),'anonymous_https_download':True,'expo_account_required_for_artifact_get':False,'redirect_hosts_and_status':chain,'downloaded_at':datetime.now(timezone.utc).isoformat(),'physical_device_tested':False,'production_changed':False}
 with(R/'APK-DOWNLOAD.json').open('x',encoding='utf-8')as f:json.dump(receipt,f,indent=2)
 # The original Expo artifact URL is retained privately until APK verification.
 with(R/'APK-TEST-LINK.PRIVATE.json').open('x',encoding='utf-8')as f:json.dump({'build_id':BUILD,'url':initial,'anonymous_download_verified':True,'not_official_website_publication':True},f,indent=2)
 print(json.dumps(receipt))
if __name__=='__main__':
 try:main()
 except Exception as e:
  code=str(e)if isinstance(e,RuntimeError)and re.fullmatch('[A-Z_]+',str(e))else'APK_DOWNLOAD_UNCONFIRMED_PRESERVE'
  print(json.dumps({'status':'APK_DOWNLOAD_STOP_NO_BUILD_RETRY','code':code,'error_class':type(e).__name__,'http_status':e.code if isinstance(getattr(e,'code',None),int)else None,'production_changed':False}));raise SystemExit(1)
