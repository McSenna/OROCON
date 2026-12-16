"""Verify detected LAN,Expo manifest and real local session without transactions."""
from pathlib import Path
import hashlib,http.cookiejar,http.client,importlib.util,json,os,sys,urllib.request,urllib.error,urllib.parse
assert sys.argv[1:]in[[],['--regular-owner']]
revision='r2'if sys.argv[1:]else'r1'
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/('NETWORK-REBIND-ACCEPTANCE-'+revision+'.json');assert not O.exists()
state=json.loads((D/'LOCAL-SERVICES.json').read_text());root=Path(state['private_root']);attempt=Path(state['network_attempt'])
assert root.parent==Path(os.environ['TEMP'])and root.name.startswith('oroconnect-unified-local-')and attempt.parent==root
c=json.loads((root/'configuration.json').read_text());old=json.loads((attempt/'before-configuration.json').read_text())
spec=importlib.util.spec_from_file_location('network',Path(__file__).with_name('network.py'));network=importlib.util.module_from_spec(spec);spec.loader.exec_module(network)
current=network.current_network();endpoint=state['api_url'];host=urllib.parse.urlsplit(endpoint).hostname
assert host==current['host']==c['lan_development']['host']and current['prefix']==c['lan_development']['prefix']
checks=[]
def check(name,ok,**meta):checks.append(dict(check=name,passed=bool(ok),**meta))
for obj in [c,old]:obj.pop('lan_development')
check('all_other_private_configuration_preserved',c==old)
assert c['environment']=='isolated-development'and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'and c['db_port']==33975
report=dict(status='NETWORK_REBIND_VERIFICATION_RESERVED',network=current,checks=checks,execution_context='REGULAR_WINDOWS_OWNER'if revision=='r2'else'INITIAL_OFFLINE_CONTEXT',production_changed=False,new_eas_builds=0,real_provider_calls=0,phone_connectivity_verified=False,standalone_crash_resolved=False,credentials_printed=False,resident_rows_printed=False)
O.write_text(json.dumps(report,indent=2)+'\n')
phase='EXPO_MANIFEST'
try:
 conn=http.client.HTTPConnection(host,8081,timeout=20);conn.request('GET','/?platform=android',headers={'Accept':'application/expo+json','Expo-Platform':'android'});r=conn.getresponse();raw=r.read(2097153);conn.close();assert len(raw)<=2097152
 manifest=json.loads(raw);extra=manifest.get('extra',{});client=extra.get('expoClient',{});url=manifest.get('launchAsset',{}).get('url','')
 check('expo_manifest_uses_current_lan',r.status==200 and urllib.parse.urlsplit(url).hostname==host,http_status=r.status)
 check('sdk54_manifest_and_explicit_fictional_profile',str(client.get('sdkVersion','')).startswith('54.')and client.get('extra',{}).get('fictionalOnly')is True)
 conn=http.client.HTTPConnection(host,8081,timeout=10);conn.request('GET','/status');r=conn.getresponse();raw=r.read(1024);conn.close();check('metro_status',r.status==200 and raw==b'packager-status:running',http_status=r.status)
 phase='LAN_RESIDENT_LOGIN'
 class NoRedirect(urllib.request.HTTPRedirectHandler):
  def redirect_request(self,*args,**kwargs):raise RuntimeError('LOCAL_REDIRECT_REFUSED')
 opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect(),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
 def request(route,body=None,token=None):
  headers={'Accept':'application/json'}
  if body is not None:headers.update({'Content-Type':'application/json','X-CSRF-Token':token or''})
  req=urllib.request.Request(endpoint+'/'+route,data=json.dumps(body).encode()if body is not None else None,headers=headers)
  try:response=opener.open(req,timeout=15)
  except urllib.error.HTTPError as e:response=e
  with response:raw=response.read(1048577);assert len(raw)<=1048576;return response.status,json.loads(raw)
 code,body=request('csrf-token');assert code==200;token=body['data']['csrf_token']
 account=json.loads((root/'accounts.json').read_text())['resident']
 code,body=request('login',dict(email=account['email'],password=account['password']),token)
 check('resident_login_through_current_lan_api',code==200 and body.get('data',{}).get('user',{}).get('role')=='resident',http_status=code)
 code,body=request('me');check('lan_cookie_session_persists',code==200 and int(body.get('data',{}).get('user',{}).get('id',0))==int(account['id']),http_status=code)
 code,body=request('complaint/user/'+str(account['id']));check('existing_fictional_complaints_preserved',code==200 and len(body.get('data',{}).get('complaints',[]))>=2,http_status=code)
 code,body=request('appointment/user/'+str(account['id']));check('existing_cancelled_fixture_preserved',code==200 and any(v['reason']=='FICTIONAL LOCAL HTTP ACCEPTANCE'and v['status']=='cancelled'for v in body.get('data',{}).get('appointments',[])),http_status=code)
 conn=http.client.HTTPConnection('127.0.0.1',33940,timeout=15);conn.request('GET','/local-expo-qr.svg');r=conn.getresponse();raw=r.read(65536);conn.close()
 check('new_qr_served_for_current_expo_address',r.status==200 and state['expo_url'].encode()in raw,http_status=r.status)
 token=None
 report['status']='CURRENT_NETWORK_METRO_MANIFEST_LAN_API_AND_QR_PASS'if all(v['passed']for v in checks)else'NETWORK_REBIND_CONFIRMED_FAILURE'
except Exception as e:report.update(status='NETWORK_REBIND_STOP_PRESERVE',phase=phase,error_class=type(e).__name__)
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
