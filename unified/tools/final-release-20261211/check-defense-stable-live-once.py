"""Bounded public availability/unauthenticated boundary checks; no transactions."""
from pathlib import Path
from datetime import datetime,timezone
from html.parser import HTMLParser
from urllib.request import Request,build_opener,HTTPRedirectHandler
from urllib.error import HTTPError
from urllib.parse import urljoin,urlparse
import hashlib,json,subprocess,time

B=Path(__file__).resolve().parents[2]
O=B/'docs/verification/defense-stable-live-20261211-r1.json'
assert not O.exists(),'PRESERVE_FIRST_LIVE_CHECK_RESULT'

class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):return None

class Assets(HTMLParser):
    def __init__(self):super().__init__();self.urls=[]
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='script' and a.get('src'):self.urls.append(a['src'])
        if tag=='link' and a.get('rel')=='stylesheet' and a.get('href'):self.urls.append(a['href'])

origin='https://oroconnect.tech'
opener=build_opener(NoRedirect())
calls=0
def get(path,limit):
    global calls
    url=urljoin(origin+'/',path)
    assert urlparse(url).scheme=='https' and urlparse(url).netloc=='oroconnect.tech'
    request=Request(url,headers={'Accept':'application/json,text/html,*/*',
        'User-Agent':'OroConnect-authorized-defense-readiness'},method='GET')
    calls+=1;started=time.monotonic()
    try:r=opener.open(request,timeout=12)
    except HTTPError as e:r=e
    with r:
        raw=r.read(limit+1)
        assert len(raw)<=limit,'BOUNDED_PUBLIC_BODY_REQUIRED'
        return r.status,raw,round(time.monotonic()-started,2)

result=dict(status='DEFENSE_LIVE_BOUNDARY_CHECK_IN_PROGRESS',observed_at=datetime.now(timezone.utc).isoformat(),
    checks=[],authenticated_workflows_tested=False,credentials_used=False,
    raw_response_printed=False,production_configuration_changed=False,
    service_transactions_created=0,emails_requested=0,sms_sent=0,apk_download_replaced=False,
    automatic_retry=False)
try:
    status,raw,seconds=get('/',262144)
    result['checks'].append(dict(screen='Official website',http_status=status,
        html_received=b'<html' in raw.lower(),pass_check=status==200 and b'<html' in raw.lower(),seconds=seconds))
    assets=Assets();assets.feed(raw.decode('utf-8',errors='replace'))
    selected=[]
    for suffix in ('.js','.css'):
        match=next((v for v in assets.urls if urlparse(v).path.endswith(suffix)),None)
        if match is not None:selected.append((suffix,match))
    for suffix,path in selected:
        status,body,seconds=get(path,5*1024**2)
        result['checks'].append(dict(screen='Official '+suffix+' asset',http_status=status,
            nonempty=bool(body),sha256=hashlib.sha256(body).hexdigest(),
            pass_check=status==200 and bool(body),seconds=seconds))
    # No identifiers, credentials, session cookies, fake records, OTP or writes.
    for label,path in (
        ('Resident session boundary','me'),
        ('Administrator appointments boundary','appointments'),
        ('Administrator complaints boundary','complaints'),
        ('Administrator documents boundary','documents'),
        ('Resident notifications boundary','notifications/my'),
        ('Administrator activity logs boundary','admin/activity-logs'),
    ):
        status,body,seconds=get('/api/index.php/'+path,65536)
        try:value=json.loads(body)
        except (ValueError,UnicodeError):value=None
        result['checks'].append(dict(screen=label,http_status=status,json_received=isinstance(value,dict),
            pass_check=status in (401,403) and isinstance(value,dict) and value.get('success') is False,
            seconds=seconds))
    remote=r'''
from pathlib import Path
import hashlib,json,os,subprocess
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834'
pins={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663',
 'oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
routes=all(hashlib.sha256((Path('/etc/apache2/sites-available')/n).read_bytes()).hexdigest()==p for n,p in pins.items())
states={}
for name in ('apache2.service','mariadb.service'):
 p=subprocess.run(['/usr/bin/systemctl','show',name,'--property=ActiveState,InvocationID','--no-pager'],stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=4)
 assert p.returncode==0 and len(p.stdout)<4096
 v=dict(x.split('=',1) for x in p.stdout.splitlines() if '=' in x)
 states[name]={'active':v.get('ActiveState')=='active','same_accepted_generation':v.get('InvocationID')=={'apache2.service':'dcb2131d36594b369ea3dcca321d05c8','mariadb.service':'fc51c290c88f414f83d0c2473b117f3a'}[name]}
print(json.dumps({'r11_route_hashes_match':routes,'services':states,'private_configuration_read':False,'database_connections':0,'files_changed':0}))
'''
    args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519',
        '-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes',
        '-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no',
        '-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes',
        '-o','ForwardAgent=no','oroconnect@76.13.183.204',
        '/usr/bin/timeout --foreground 15s /usr/bin/python3 -I -S -B -']
    p=subprocess.run(args,input=remote.encode(),capture_output=True,timeout=28,
        creationflags=subprocess.CREATE_NO_WINDOW)
    assert p.returncode==0,'READ_ONLY_SERVICE_METADATA_UNCONFIRMED'
    meta=json.loads(p.stdout);result['native_read_only_metadata']=meta
    healthy=meta['r11_route_hashes_match'] and all(v['active'] and v['same_accepted_generation'] for v in meta['services'].values())
    result['status']='DEFENSE_LIVE_AVAILABILITY_AND_BOUNDARIES_PASS' if healthy and all(v['pass_check'] for v in result['checks']) else 'DEFENSE_LIVE_CHECK_REVIEW_REQUIRED'
except Exception as e:
    result['status']='DEFENSE_LIVE_CHECK_STOP_PRESERVE'
    result['safe_error_class']=type(e).__name__
finally:
    result['get_requests']=calls
    O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
    print(json.dumps(result))
raise SystemExit(0 if result['status']=='DEFENSE_LIVE_AVAILABILITY_AND_BOUNDARIES_PASS' else 1)
