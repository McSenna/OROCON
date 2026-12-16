"""Read public release assets over verified HTTPS; never use administrator credentials."""
from pathlib import Path
import hashlib,json,urllib.request

BASE=Path(__file__).resolve().parents[1]
PACKET=BASE/'releases/production-admin-integration-20261209-r2'
OUT=BASE/'docs/verification/official-local-integration-20261208-r1/ADMIN-INTEGRATION-EXTERNAL-RESULT.json'
assert not OUT.exists(),'PRESERVE_EXISTING_EXTERNAL_RESULT'
results=[]
for item in json.loads((PACKET/'PATCH-INVENTORY.json').read_bytes()):
    if not item['path'].startswith('public/'):continue
    route=item['path'][len('public/'):]
    if route=='index.html':route=''
    req=urllib.request.Request('https://oroconnect.tech/'+route,headers={'Cache-Control':'no-cache','Accept-Encoding':'identity'})
    with urllib.request.urlopen(req,timeout=25)as response:
        raw=response.read(item['bytes']+1)
        results.append({'path':'/'+route,'http_status':response.status,'bytes':len(raw),'sha256':hashlib.sha256(raw).hexdigest(),
            'matches_reviewed':len(raw)==item['bytes'] and hashlib.sha256(raw).hexdigest()==item['sha256'],
            'cache_control':response.headers.get('Cache-Control'),'content_type':response.headers.get('Content-Type')})
result={'status':'PUBLIC_REVIEWED_ASSETS_PASS'if len(results)==3 and all(x['matches_reviewed']for x in results)else'PUBLIC_REVIEWED_ASSETS_MISMATCH',
    'results':results,'tls_verification_disabled':False,'administrator_session_used':False,'database_connections':0,'production_writes':0,
    'protected_ui_acceptance':'PENDING_OWNER_AUTHENTICATED_RECHECK'}
OUT.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
print(json.dumps(result));raise SystemExit(0 if result['status']=='PUBLIC_REVIEWED_ASSETS_PASS'else 1)
