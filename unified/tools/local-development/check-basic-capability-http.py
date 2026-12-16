"""Read fixed public capability metadata on the existing isolated API;no writes or secrets."""
from pathlib import Path
import http.client,json
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'BASIC-PUBLIC-CAPABILITY-HTTP-r1.json';assert not O.exists()
state=json.loads((D/'LOCAL-SERVICES.json').read_bytes());assert state['fictional_only']is True and state['real_provider_dispatch']is False
checks=[]
for path,status in [('register/basic-capabilities',200),('register/basic-capabilities?user_id=1',422)]:
 c=http.client.HTTPConnection('127.0.0.1',33939,timeout=10);c.request('GET','/api/index.php/'+path,headers={'Accept':'application/json'});r=c.getresponse();raw=r.read(16385);assert len(raw)<=16384;body=json.loads(raw);assert r.status==status
 if status==200:
  v=body['data'];assert v['mode']=='ocr-assisted-manual'and v['synthetic_only']is True and v['automatic_identity_approval']is False and v['facial_comparison_required']is False and v['selfie_required']is False
  assert 'reviewer_ids'not in v and 'approval_sha256'not in v and 'no-store'in r.getheader('Cache-Control');checks.append('anonymous_metadata_only_explicit_basic_capabilities_no_private_policy')
 else:checks.append('client_selected_account_scope_rejected')
 c.close()
result={'status':'PASS','checks':checks,'write_requests':0,'production_changed':False,'provider_or_email_calls':0};O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
