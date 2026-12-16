"""Local-only fictional account HTTP acceptance; never prints cookies/passwords/OTPs."""
from pathlib import Path
import datetime,http.cookiejar,json,os,secrets,subprocess,sys,time,urllib.request,urllib.error
assert sys.argv[1:] in [[],['--fixture-weekly-correction'],['--captured-otp-selection-correction']]
revision='r3' if '--captured-otp-selection-correction' in sys.argv else'r2' if sys.argv[1:]else'r1'
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/('HTTP-ACCEPTANCE-'+revision+'.json')
assert not O.exists(),'PRESERVE_PREVIOUS_LOCAL_HTTP_ACCEPTANCE'
state=json.loads((D/'LOCAL-SERVICES.json').read_text());root=Path(state['private_root'])
assert root.parent==Path(os.environ['TEMP']) and root.name.startswith('oroconnect-unified-local-') and state['production']=='R11_PRESERVED'
configuration=json.loads((root/'configuration.json').read_text());assert configuration['environment']=='isolated-development' and configuration['db_port']==33975 and configuration['provider_dispatch_enabled'] is False
accounts=json.loads((root/'accounts.json').read_text());checks=[]
class LocalOnly(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):raise RuntimeError('LOCAL_REDIRECT_REFUSED')
class Client:
 def __init__(self):self.cookie=http.cookiejar.CookieJar();self.opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),LocalOnly(),urllib.request.HTTPCookieProcessor(self.cookie));self.csrf=None
 def request(self,route,body=None,token=True):
  assert not route.startswith(('http','/')) and '..' not in route
  headers={'Accept':'application/json'}
  if body is not None:
   headers['Content-Type']='application/json'
   if token:headers['X-CSRF-Token']=self.csrf or ''
  r=urllib.request.Request('http://127.0.0.1:33939/api/index.php/'+route,data=json.dumps(body).encode() if body is not None else None,headers=headers)
  try:response=self.opener.open(r,timeout=15)
  except urllib.error.HTTPError as e:response=e
  with response:raw=response.read(1048577);assert len(raw)<=1048576;return response.status,json.loads(raw)
 def bootstrap(self):
  code,b=self.request('csrf-token');assert code==200;self.csrf=b['data']['csrf_token']
 def login(self,role):
  before={p.name for p in (root/'inbox').glob('*.json')}
  self.bootstrap();a=accounts[role];code,b=self.request('login',{'email':a['email'],'password':a['password']})
  if role=='admin' and b.get('data',{}).get('pending_2fa'):
   self.bootstrap();messages=[json.loads(p.read_text())for p in (root/'inbox').glob('*.json') if p.name not in before];matching=[v for v in messages if v['email']==a['email']];assert len(matching)==1,'ONE_NEW_CAPTURED_LOCAL_ADMIN_OTP_REQUIRED'
   code,b=self.request('admin/auth/verify-otp',{'otp':matching[0]['code']})
  assert code==200 and b.get('success') is True and b.get('data',{}).get('user',{}).get('role')==role,'LOCAL_'+role.upper()+'_LOGIN_REQUIRED'
  self.bootstrap();checks.append({'check':role+'_login'+('_captured_otp'if role=='admin'else''),'pass':True})
def check(name,ok,**meta):checks.append({'check':name,'pass':bool(ok),**meta})
status='LOCAL_HTTP_ACCEPTANCE_PARTIAL';phase='FICTIONAL_SCHEDULE'
try:
 env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_'))};env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json')
 if revision!='r3':
  p=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring',str(B/'tools/local-development/fixture-schedule.php')],env=env,capture_output=True,timeout=20)
  (root/'fixture-schedule.log').write_bytes(p.stdout+p.stderr);assert p.returncode==0,'FICTIONAL_SCHEDULE_SETUP_STOP'
 phase='PRIVATE_FICTIONAL_LOGIN';resident=Client();resident.login('resident');admin=Client();admin.login('admin')
 phase='APPOINTMENT';day=(datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=8))).date()+datetime.timedelta(days=2))
 while day.weekday()==6:day+=datetime.timedelta(days=1)
 date=day.isoformat();code,b=resident.request('appointment/availability?date='+date+'&timezone=Asia%2FManila');check('resident_shared_availability',code==200 and isinstance(b.get('data',{}).get('slots'),list),http_status=code)
 payload={'user_id':accounts['resident']['id'],'official_id':1,'reason':'FICTIONAL LOCAL HTTP ACCEPTANCE','date':date,'request_key':'local-http-'+secrets.token_hex(16)}
 denied,_=resident.request('appointment/create',payload,token=False);check('mutation_without_csrf_denied',denied==403,http_status=denied)
 code,b=resident.request('appointment/create',payload);data=b.get('data');appointment=data.get('appointment') if isinstance(data,dict)else None;check('appointment_automatically_approved',code==200 and appointment is not None and appointment.get('status')=='approved',http_status=code)
 if appointment:
  code,replay=resident.request('appointment/create',payload);check('appointment_stable_key_replay',code==200 and replay.get('data',{}).get('replayed') is True,http_status=code)
  code,listed=admin.request('appointments');check('resident_booking_visible_to_admin',code==200 and any(v['id']==appointment['id'] for v in listed.get('data',{}).get('appointments',[])),http_status=code)
 phase='COMPLAINT';payload={'user_id':accounts['resident']['id'],'category':'Noise','complaint_text':'FICTIONAL LOCAL HTTP CONCERN - NOT A REAL COMPLAINT','request_key':'local-http-'+secrets.token_hex(16)}
 code,b=resident.request('complaint/create',payload);data=b.get('data');complaint=data.get('complaint') if isinstance(data,dict)else None;check('complaint_acknowledged_received',code==200 and complaint is not None and complaint.get('status')=='received',http_status=code)
 if complaint:
  code,listed=admin.request('complaints');check('resident_complaint_visible_to_admin',code==200 and any(v['id']==complaint['id'] for v in listed.get('data',{}).get('complaints',[])),http_status=code)
 phase='PROTECTED_READS'
 for name,route in [('document_types','documents/types'),('resident_notifications','notifications/my'),('admin_document_queue','admin/documents/queue?page=1&per_page=1')]:
  client=admin if name.startswith('admin') else resident;code,b=client.request(route);check(name,code==200,http_status=code)
 status='LOCAL_HTTP_ACCEPTANCE_PASS' if all(v['pass']for v in checks)else'LOCAL_HTTP_ACCEPTANCE_CONFIRMED_FAILURES'
except Exception as e:
 safe=type(e).__name__;check('execution_boundary',False,error_class=safe,phase=phase)
report={'status':status,'checks':checks,'scope':'REAL_LOCAL_PHP_HTTP_COOKIE_CSRF_CONTROLLERS_AND_ISOLATED_MARIADB','fictional_only':True,'credentials_printed':False,'resident_values_printed':False,
 'real_email_or_model_calls':0,'production_connections':0,'native_phone_acceptance':False,'source_trace':'Current mobile form payload shapes;HTTP client is Python,not a claim of physical Expo Go execution.'}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report))
