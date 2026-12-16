"""Fetch public matching Square artifacts for incident reproduction; no build."""
from pathlib import Path
import hashlib,json,urllib.request,zipfile
B=Path(__file__).resolve().parents[1];D=B/'.build-private/cookie-network-20261210';D.mkdir(exist_ok=True)
R=B/'docs/verification/android-cookie-crash-20261210/MATCHING-ARTIFACT-DOWNLOAD.json'
assert not R.exists(),'PRESERVE_DOWNLOAD_RECEIPT'
rows=[]
for artifact,suffix in [('okhttp-bom','pom'),('okhttp-urlconnection','pom'),('okhttp-urlconnection','jar'),('okhttp-java-net-cookiejar','pom'),('okhttp-java-net-cookiejar','jar'),('okhttp-coroutines','pom'),('okhttp-coroutines','jar')]:
 name=f'{artifact}-5.4.0.{suffix}';p=D/name;assert not p.exists(),'PRESERVE_ARTIFACT'
 url=f'https://repo.maven.apache.org/maven2/com/squareup/okhttp3/{artifact}/5.4.0/{name}'
 req=urllib.request.Request(url,headers={'User-Agent':'OroConnect-Dependency-Verification/1.0'})
 with urllib.request.urlopen(req,timeout=20)as response:
  assert response.url==url,'UNEXPECTED_REDIRECT';data=response.read(2097153);assert len(data)<=2097152
 if suffix=='jar':assert data[:2]==b'PK'
 with p.open('xb')as f:f.write(data)
 rows.append({'artifact':name,'url':url,'sha256':hashlib.sha256(data).hexdigest(),'bytes':len(data)})
 print('MATCHING_PUBLIC_ARTIFACT_SAVED '+name,flush=True)
R.write_text(json.dumps({'status':'MATCHING_PUBLIC_SQUARE_ARTIFACTS_DOWNLOADED','artifacts':rows,'new_builds':0,'production_changed':False},indent=2)+'\n')
