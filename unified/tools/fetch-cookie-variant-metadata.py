from pathlib import Path
import hashlib,json,urllib.request
B=Path(__file__).resolve().parents[1];D=B/'.build-private/cookie-network-20261210';O=B/'docs/verification/android-cookie-crash-20261210/SQUARE-VARIANT-METADATA.json';assert not O.exists()
rows=[]
for artifact,suffix in [('okhttp-bom','module'),('okhttp-urlconnection','module'),('okhttp-java-net-cookiejar','module'),('okhttp-coroutines','module'),('okhttp-jvm','jar')]:
 name=f'{artifact}-5.4.0.{suffix}';p=D/name;assert not p.exists()
 url=f'https://repo.maven.apache.org/maven2/com/squareup/okhttp3/{artifact}/5.4.0/{name}'
 with urllib.request.urlopen(url,timeout=20)as r:
  assert r.url==url;data=r.read(2097153);assert len(data)<=2097152
 p.write_bytes(data);rows.append({'file':name,'sha256':hashlib.sha256(data).hexdigest(),'bytes':len(data)})
 print('SAVED '+name,flush=True)
O.write_text(json.dumps({'artifacts':rows,'production_changed':False},indent=2)+'\n')
