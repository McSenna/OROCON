"""Bounded external HTTPS checks after owner-confirmed core release PASS.
No credentials, cookies, POST, service transactions, policy writes or publication.
"""
from pathlib import Path
from datetime import datetime,timezone
from urllib.request import Request,build_opener,HTTPRedirectHandler
from urllib.error import HTTPError
import hashlib,json,sys,time

B=Path(__file__).resolve().parents[2]
OUT=B/'docs/verification/v17-core-postdeployment-public-20261212-r1.json'
if sys.argv[1:]==['--network-access-continuation']:
    previous=json.loads(OUT.read_bytes())
    assert previous['status']=='POSTDEPLOYMENT_PUBLIC_CHECK_UNCONFIRMED'and previous['safe_error_class']=='URLError'and previous['checks']==[], 'PRESERVE_PRIOR_NETWORK_RESULT'
    OUT=B/'docs/verification/v17-core-postdeployment-public-20261212-r2.json'
else:
    assert not sys.argv[1:], 'EXPLICIT_READ_ONLY_MODE_REQUIRED'
OWNER=B/'docs/verification/v17-core-release-owner-deployment-pass-20261212-r1.json'
PAYLOAD=B/'releases/official-coordinated-deployment-20261211-r6'
assert not OUT.exists(),'PRESERVE_FIRST_POSTDEPLOYMENT_RESULT'
owner=json.loads(OWNER.read_bytes())
assert owner['status']=='V17_CORE_RELEASE_API_ACCEPTANCE_PASS_WEBSITE_OPEN','OWNER_SUCCESS_REQUIRED'
inventory=json.loads((PAYLOAD/'PAYLOAD-INVENTORY.json').read_bytes())['inventory']
class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):return None
opener=build_opener(NoRedirect())
calls=0
def get(path,limit):
    global calls
    assert path.startswith('/')and not path.startswith('//')and '\r'not in path and '\n'not in path
    calls+=1;started=time.monotonic()
    request=Request('https://oroconnect.tech'+path,method='GET',headers={
        'Accept':'application/json,text/html,*/*','User-Agent':'OroConnect-authorized-postdeployment-readonly',
        'Cache-Control':'no-cache'})
    try:r=opener.open(request,timeout=15)
    except HTTPError as e:r=e
    with r:
        raw=r.read(limit+1);assert len(raw)<=limit,'BOUNDED_RESPONSE_REQUIRED'
        return r.status,raw,round(time.monotonic()-started,3)

result=dict(status='POSTDEPLOYMENT_PUBLIC_CHECK_IN_PROGRESS',observed_utc=datetime.now(timezone.utc).isoformat(),
    origin='https://oroconnect.tech',checks=[],credentials_used=False,raw_response_saved=False,
    service_transactions_created=0,emails_requested=0,sms_sent=0,production_configuration_changed=False,
    official_download_changed=False,automatic_retry=False,authenticated_checks_provenance='SEPARATE_OWNER_ROOT_PASS')
try:
    expected=(PAYLOAD/'payload/public/index.html').read_bytes()
    status,raw,seconds=get('/',262144)
    result['checks'].append(dict(name='exact_deployed_official_html',http_status=status,
        pass_check=status==200 and raw==expected,seconds=seconds))
    for row in inventory:
        path=row['path']
        if path.startswith('public/assets/')and path.endswith(('.js','.css')):
            status,raw,seconds=get('/'+path[7:],8*1024**2)
            result['checks'].append(dict(name='exact_reviewed_asset',path='/'+path[7:],http_status=status,
                pass_check=status==200 and hashlib.sha256(raw).hexdigest()==row['sha256'],seconds=seconds))
    status,raw,seconds=get('/api/index.php/release/capabilities',65536)
    value=json.loads(raw)
    result['checks'].append(dict(name='core_policy_registration_disabled',http_status=status,
        pass_check=status==200 and value.get('success')is True and value.get('data',{}).get('registration_available')is False,
        seconds=seconds))
    status,raw,seconds=get('/api/index.php/register/basic-capabilities',65536)
    value=json.loads(raw)
    result['checks'].append(dict(name='identity_intake_remains_restricted',http_status=status,
        pass_check=status==503 and value.get('success')is False,seconds=seconds))
    for route in ('me','appointments','complaints','documents','notifications/my','admin/activity-logs?limit=10'):
        status,raw,seconds=get('/api/index.php/'+route,65536)
        value=json.loads(raw)
        result['checks'].append(dict(name='unauthenticated_access_denied',route=route,http_status=status,
            pass_check=status in(401,403)and value.get('success')is False,seconds=seconds))
    result['status']='V17_CORE_POSTDEPLOYMENT_PUBLIC_ACCEPTANCE_PASS'if all(x['pass_check']for x in result['checks'])else'POSTDEPLOYMENT_REVIEW_REQUIRED'
except Exception as e:
    result.update(status='POSTDEPLOYMENT_PUBLIC_CHECK_UNCONFIRMED',safe_error_class=type(e).__name__)
finally:
    result['get_requests']=calls
    with OUT.open('x',encoding='utf-8')as f:json.dump(result,f,indent=2);f.write('\n')
    print(json.dumps(result))
raise SystemExit(0 if result['status']=='V17_CORE_POSTDEPLOYMENT_PUBLIC_ACCEPTANCE_PASS'else 1)
