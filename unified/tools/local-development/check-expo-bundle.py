"""Request the owned local Expo Go bundle; no production request or native claim."""
from pathlib import Path
import hashlib,http.client,json,sys,time,urllib.parse
assert sys.argv[1:]in[[],['--preserved-cache-resource-correction'],['--network-rebind']]
revision='r3'if sys.argv[1:]==['--network-rebind']else'r2'if sys.argv[1:]else'r1'
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/('EXPO-GO-BUNDLE-'+revision+'.json')
assert not O.exists(),'PRESERVE_PREVIOUS_EXPO_BUNDLE_CHECK'
out=B/('.build-private/local-expo-go-20261210-'+revision);assert not out.exists();out.mkdir(parents=True)
began=time.monotonic();report={'status':'LOCAL_EXPO_BUNDLE_UNCONFIRMED','phone_connectivity_verified':False,'native_camera_tested':False,'production_changed':False,'new_eas_builds':0}
try:
 state=json.loads((D/'LOCAL-SERVICES.json').read_text());endpoint=state['api_url'];host=urllib.parse.urlsplit(endpoint).hostname
 c=http.client.HTTPConnection(host,8081,timeout=300)
 c.request('GET','/index.bundle?platform=android&dev=true&minify=false',headers={'Accept':'application/javascript'});r=c.getresponse();h=hashlib.sha256();count=0
 with(out/'index.android.bundle').open('xb')as f:
  while True:
   b=r.read(65536)
   if not b:break
   count+=len(b);assert count<=32*1024**2,'LOCAL_BUNDLE_BOUND_EXCEEDED';h.update(b);f.write(b)
 c.close();report.update(http_status=r.status,bytes=count,sha256=h.hexdigest(),seconds=round(time.monotonic()-began,2))
 if r.status==200:
  raw=(out/'index.android.bundle').read_bytes()
  report.update(status='LOCAL_ANDROID_EXPO_GO_BUNDLE_PASS_NOT_DEVICE_ACCEPTANCE',fictional_lan_endpoint_present=endpoint.encode()in raw,local_development_notice_present=b'LOCAL DEVELOPMENT'in raw,api_url=endpoint)
 else:report['error_saved_privately']=True
except Exception as e:report.update(error_class=type(e).__name__,seconds=round(time.monotonic()-began,2))
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report))
