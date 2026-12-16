"""Anonymous exact public source readback; no protected API, writes or inference."""
from pathlib import Path
import hashlib,json,urllib.request
B=Path(__file__).resolve().parents[1];P=B/'releases/production-release-repairs-20261209-r1'
out=B/'docs/verification/android-availability-20261209-r1/PUBLIC-R11-EXACT-READBACK.json'
assert not out.exists(),'PRESERVE_EXISTING_PUBLIC_REPAIR_READBACK'
opener=urllib.request.build_opener(urllib.request.ProxyHandler({}))
def get(route,head=False):
 req=urllib.request.Request('https://oroconnect.tech'+route,method='HEAD'if head else'GET',headers={'Accept':'application/json'if route.endswith('.json')else'*/*','Cache-Control':'no-cache'})
 with opener.open(req,timeout=20)as response:
  raw=b''if head else response.read(4194305);assert len(raw)<=4194304
  assert response.status==200 and response.url=='https://oroconnect.tech'+route
  return raw,dict(response.headers)
results=[]
for v in json.loads((P/'PATCH-INVENTORY.json').read_bytes()):
 if not v['path'].startswith('public/'):continue
 route='/'if v['path']=='public/index.html'else'/'+v['path'][7:]
 raw,_=get(route);matches=len(raw)==v['bytes']and hashlib.sha256(raw).hexdigest()==v['sha256'];assert matches,'PUBLIC_REPAIR_PIN_MISMATCH'
 results.append({'path':v['path'],'bytes':len(raw),'sha256':hashlib.sha256(raw).hexdigest(),'matches':matches})
raw,_=get('/downloads/android-release.json');metadata=json.loads(raw)
assert metadata['sha256']=='a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925'and metadata['version_code']==11
_,headers=get('/downloads/OroConnect.apk',True)
assert int(headers.get('Content-Length','0'))==76220255
report={'status':'PUBLIC_R11_REPAIR_FILES_EXACT_MATCH','public_files':results,'original_apk_artifact_preserved':True,'apk_version_code':11,
 'ordinary_installation_links':'KNOWN_FAILED_ARTIFACT_BLOCKED_BY_VERIFIED_PUBLIC_BUNDLE','anonymous_browser_live_notice_acceptance':'PENDING',
 'scheduled_time_controller_acceptance':'LOCAL_TESTS_PASS_OWNER_DEPLOYED_NO_LIVE_WRITE_TEST',
 'database_connections':0,'write_requests':0,'model_requests':0,'apk_rebuilt':False,'native_crash_resolved':False}
with out.open('x')as f:json.dump(report,f,indent=2)
print(json.dumps(report))
