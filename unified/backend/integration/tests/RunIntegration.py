"""Exclusive loopback synthetic integration. No production/legacy-functional lane.
Own datadir, process PIDs, private fixture inbox and source-preserving evidence.
"""
import csv
import hashlib
import http.cookiejar
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess
import sys
import time
import urllib.request
import urllib.error

HERE=Path(__file__).resolve().parent
CANDIDATE=HERE.parents[2]
ROOT=CANDIDATE.parents[1]
arg=sys.argv[1:]
if arg!=['--owner-demo']:raise RuntimeError('FIXED_OWNER_DEMO_SCOPE_ONLY')
name='session'
LAB=ROOT/'.codex-tmp/module01a-evidence-retest-20261130-r2'/name
PHP='C:/xampp/php/php.exe'
BIN=Path('C:/xampp/mysql/bin')
FLAGS=['-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring','-d','extension=fileinfo','-d','extension=gd','-d','allow_url_fopen=0','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client','-d','display_errors=0','-d','log_errors=1','-d','memory_limit=256M','-d','upload_max_filesize=8M','-d','post_max_size=8M']
ENV=os.environ.copy()
ENV.update(OROCONNECT_ENV='development',OROCONNECT_MODULE01A_PROFILE='synthetic-integration-v1',OROCONNECT_MODULE01A_LAB=name,OROCONNECT_TEST_UPLOAD_ROOT=str(LAB/'private-images'))
CHECKS=[]
def check(ok,label):
 CHECKS.append({'check':label,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise RuntimeError('INTEGRATION_ASSERTION_FAILED: '+label)
def php(file,*args):
 r=subprocess.run([PHP,*FLAGS,str(HERE/file),*args],capture_output=True,timeout=90,cwd=CANDIDATE,env=ENV)
 with (LAB/'php-results.log').open('ab') as f:f.write(r.stdout+r.stderr+b'\n')
 if r.returncode:raise RuntimeError('INTEGRATION_PHP_FAILED: '+file+'; private log retained')
 return r.stdout.decode('utf-8').strip()
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args):return None
class Client:
 def __init__(self):
  self.cookies=http.cookiejar.CookieJar();self.open=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect(),urllib.request.HTTPCookieProcessor(self.cookies));self.token=None
 def call(self,path,body=None,raw=None,content_type='application/json',csrf=True,origin='http://127.0.0.1:33939'):
  url='http://127.0.0.1:33939/api/index.php/'+path
  data=json.dumps(body,ensure_ascii=False).encode() if body is not None else raw
  headers={'Origin':origin}
  if data is not None:headers['Content-Type']=content_type
  if self.token and csrf:headers['X-CSRF-Token']=self.token
  req=urllib.request.Request(url,data,headers)
  try:r=self.open.open(req,timeout=35)
  except urllib.error.HTTPError as e:r=e
  with r:
   value=r.read(131073);assert len(value)<=131072
   if 'application/json' not in r.headers.get('Content-Type',''):return r.status,value,r.headers
   return r.status,json.loads(value),r.headers
 def bootstrap(self):
  status,v,h=self.call('csrf-token');check(status==200 and v['success'],'session CSRF bootstrap');self.token=v['data']['csrf_token']
 def post(self,path,body,expected=200):
  status,v,h=self.call(path,body);check(status==expected,path+' status '+str(expected));return v
def inbox(email):
 matches=[json.loads(f.read_text()) for f in sorted((LAB/'inbox').glob('*.json'),key=lambda f:f.stat().st_mtime_ns)]
 return [v['code'] for v in matches if v['email']==email][-1]
def multipart(fields,image):
 boundary='oro'+secrets.token_hex(12);chunks=[]
 for k,v in fields.items():chunks.append(('--'+boundary+'\r\nContent-Disposition: form-data; name="'+k+'"\r\n\r\n'+str(v)+'\r\n').encode())
 chunks.extend([('--'+boundary+'\r\nContent-Disposition: form-data; name="image"; filename="synthetic.png"\r\nContent-Type: image/png\r\n\r\n').encode(),image,b'\r\n',('--'+boundary+'--\r\n').encode()]);return b''.join(chunks),'multipart/form-data; boundary='+boundary
def workflow(kind,number,race=False):
 c=Client();c.bootstrap();status,policy,_=c.call('register/intake-policy');check(status==200 and policy['data']['synthetic_only'],'explicit synthetic policy')
 notices=policy['data']['notices']
 ack=lambda p:dict(notice_version=notices[p]['version'],notice_sha256=notices[p]['sha256'],accepted=True)
 dto=dict(schema_version='registration-intake.v1',request_id=secrets.token_hex(16),id_type='national_id' if kind=='national' else 'drivers_license',profile_id='synthetic-national-front' if kind=='national' else 'synthetic-driver-front',upload_consent=ack('upload_ocr'))
 draft=c.post('register/intake',dto,201)['data'];id=draft['intake_id']
 body,ctype=multipart(dict(intake_id=id,revision='1',request_id=secrets.token_hex(16),side='front',capture_source='gallery'),(LAB/'fixtures'/f'{kind}.png').read_bytes())
 status,v,_=c.call('register/intake/evidence',raw=body,content_type=ctype);check(status==201 and v['success'],'actual owned multipart '+kind);evidence=v['data']
 status,v,_=c.call('register/intake/evidence',raw=body,content_type=ctype);check(status==409 and v['data']['code']=='INTAKE_UPLOAD_REPLAY','B2 upload replay rejected')
 stranger=Client();stranger.bootstrap();status,v,_=stranger.call('register/intake/review?intake_id='+id);check(status==404,'cross-session draft denied')
 request=dict(intake_id=id,revision=1,request_id=secrets.token_hex(16),evidence_id=evidence['evidence_id'])
 result=c.post('register/intake/extract',request)['data'];a=result['autofill'];check(a['suggested_values']['first_name']=='ANA' and not a['authenticity_verified'],'real Tesseract exact fictional names '+kind)
 before=len(list((LAB/'raw').glob('*.json')));replay=c.post('register/intake/extract',request)['data'];check(replay==result and len(list((LAB/'raw').glob('*.json')))==before,'C cached OCR no new engine/archive')
 details=a['suggested_values']|dict(first_name='ANNA',email=f'workflow-{number}@fixture.invalid',phone_number='09000000000')
 corrections=dict(first_name=dict(reason='ocr_reading_error',note='Synthetic correction'))
 review=dict(intake_id=id,revision=1,request_id=secrets.token_hex(16),evidence_id=a['evidence_id'],extraction_id=a['extraction_id'],result_sha256=a['result_sha256'],previous_review_id=None,details=details,corrections=corrections,information_confirmed=True,submission_consent=ack('registration_submission'))
 status,v,_=c.call('register/intake/review',review,csrf=False);check(status==403,'mutation missing CSRF denied')
 confirmed=c.post('register/intake/review',review)['data'];check(confirmed['extraction_result_sha256']!=a['result_sha256'],'D/E display vs consolidated digest')
 status,v,_=c.call('register/email-otp/request',dict(email='other@fixture.invalid'));check(status==422,'OTP destination server bound')
 otp=c.post('register/email-otp/request',dict(email=details['email']))['data'];binding={k:otp[k] for k in ['registration_challenge_id','registration_attempt_id']}
 c.post('register/email-otp/verify',dict(email=details['email'],otp=inbox(details['email']),**binding))
 final=dict(schema_version='registration-intake.v1',intake_id=id,revision=1,request_id=secrets.token_hex(16),extraction_result_sha256=confirmed['extraction_result_sha256'],details=details,password='synthetic-password-only',**binding,information_confirmed=True,submission_consent=ack('registration_submission'),corrections=corrections)
 if race:
  session=[v.value for v in c.cookies if v.name=='oroconnect_module01a_integration'][0];(LAB/'race-request.json').write_text(json.dumps(dict(session=session,request=final)))
  php('SubmissionRace.php','prepare');cmd=[PHP,*FLAGS,str(HERE/'SubmissionRace.php')]
  procs=[subprocess.Popen(cmd,stdout=subprocess.PIPE,stderr=subprocess.PIPE,env=ENV,cwd=CANDIDATE,creationflags=subprocess.CREATE_NO_WINDOW) for _ in range(2)]
  results=[p.communicate(timeout=35) for p in procs];check(all(p.returncode==0 for p in procs) and sum(v[0]==b'SUBMITTED' for v in results)==1,'actual concurrent native submit one success')
 else:
  value=c.post('register/intake/submit',final,201)['data'];check(value['registration_status']=='pending' and not value['automatic_activation'],'atomic pending account '+kind)
 status,v,_=c.call('register/intake/review?intake_id='+id);check(status==404,'anonymous owner retired')
 # Existing login must establish ONLY applicant status capability.
 c.bootstrap();c.post('login',dict(email=details['email'],password=final['password']),403);c.bootstrap()
 status,v,_=c.call('registration/status');check(status==200 and v['data']['registration_status']=='pending','real restricted applicant login/status')
 status,v,_=c.call('me');check(status in [401,403],'pending cannot use full resident /me')
 status,v,_=c.call('admin/registration-intake/queue');check(status in [401,403],'applicant cannot read admin queue')
 return id
def tests():
 guest=Client();guest.bootstrap();status,v,h=guest.call('register/intake-policy',origin='https://evil.invalid');check(status==403,'foreign Origin rejected')
 for raw in [b'{',b'[]',b'{"id_type":"national_id","id_type":"drivers_license"}',b'{"upload_consent":{"accepted":true,"accepted":false}}']:
  status,v,_=guest.call('register/intake',raw=raw);check(status==400,'strict malformed/duplicate JSON HTTP boundary')
 status,v,_=guest.call('register/intake',raw=b'x'*131073);check(status==413,'oversized HTTP body denied')
 status,v,_=guest.call('register/intake',dict(verification_status='verified'));check(status==422,'server privilege injection denied')
 status,policy,_=guest.call('register/intake-policy');notice=policy['data']['notices']['upload_ocr']
 dto=dict(schema_version='registration-intake.v1',request_id=secrets.token_hex(16),id_type='national_id',profile_id='synthetic-national-front',upload_consent=dict(notice_version=notice['version'],notice_sha256=notice['sha256'],accepted=False))
 status,v,_=guest.call('register/intake',dto);check(status==422,'denied consent cannot create draft')
 dto['upload_consent']['accepted']=True;dto['upload_consent']['notice_sha256']='0'*64
 status,v,_=guest.call('register/intake',dto);check(status==403,'forged notice hash denied')
 dto['upload_consent']['notice_sha256']=notice['sha256'];dto.update(id_type='postal_id',profile_id='unapproved-postal')
 status,v,_=guest.call('register/intake',dto);check(status==503,'unapproved Postal layout fail closed')
 check(all(c.path=='/api' and c.has_nonstandard_attr('HttpOnly') for c in guest.cookies),'loopback cookie path and HttpOnly')
 status,v,_=guest.call('register',{});check(status==422 and v['data']['code']=='INTAKE_PROTOCOL_REQUIRED','legacy new registration fenced')
 ids=[workflow('national',1),workflow('driver',2),workflow('national',3,True)]
 accounts=json.loads((LAB/'accounts.json').read_text());admin=Client();admin.bootstrap();admin.post('login',{k:accounts['admin'][k] for k in ['email','password']});admin.bootstrap();admin.post('admin/auth/verify-otp',dict(otp=inbox(accounts['admin']['email'])));admin.bootstrap()
 status,v,_=admin.call('admin/registration-intake/queue');check(status==200 and len(v['data'])==3,'actual admin OTP session sees pending queue')
 for id in ids:
  status,v,_=admin.call('admin/registration-intake/detail?intake_id='+id);detail=v['data'];check(status==200 and not detail['approval_available'] and detail['revisions'][0]['details']['first_name']=='ANNA' and detail['revisions'][0]['observations'][0]['fields']['first_name']['value']=='ANA','admin original vs corrected data')
  status,html,_=admin.call('admin/registration-intake/preview?intake_id='+id);check(status==200 and b'Approval unavailable' in html,'safe admin HTML preview')
 # Private SQL test-only ID lookup uses native file, never an actor header.
 report=json.loads(php('Lookup.php'));log=report['log'];user=report['user']
 for path in ['face/review/approve','face/review/reject','face/review/begin','face/review/resolve-registration','admin/auto-approval/reinstate']:
  status,v,_=admin.call(path,dict(user_id=user) if path.startswith('admin/') else dict(verification_id=log));check(status==403 and v['data']['code']=='INTAKE_LEGACY_MUTATION_BLOCKED',path+' intake mutation fence')
 status,v,_=admin.call('face/review/begin',dict(verification_id=1));check(status==200,'legitimate legacy begin review retained')
 resident=Client();resident.bootstrap();resident.post('login',{k:accounts['resident'][k] for k in ['email','password']});resident.bootstrap();status,v,_=resident.call('me');check(status==200 and v['data']['user']['role']=='resident','legitimate verified resident login/me preserved')
 status,v,_=resident.call('admin/registration-intake/queue');check(status==403,'verified resident not admin')
 native=json.loads(php('Native.php'));check(not native['failures'],'native state/activation/concurrency checks');(LAB/'native-results.json').write_text(json.dumps(native,indent=2))
 r=subprocess.run(['C:/Program Files/nodejs/node.exe',str(CANDIDATE/'mobile/tests/integration-http.cjs'),str(LAB)],capture_output=True,timeout=100,cwd=CANDIDATE/'mobile')
 (LAB/'mobile-http-result.txt').write_bytes(r.stdout+r.stderr);check(r.returncode==0,'actual SDK54 client HTTP real OCR pending submission')
 native=json.loads(php('Native.php'));check(not native['failures'],'final all-workflow state guards including SDK54 submission');(LAB/'native-results.json').write_text(json.dumps(native,indent=2))
 for path,signature in [('http://127.0.0.1:33939/demo',b'Module 01A synthetic'),('http://127.0.0.1:33939/demo.js',b'IntegrationClient')]:
  with urllib.request.build_opener(urllib.request.ProxyHandler({})).open(path,timeout=5) as response:check(response.status==200 and signature in response.read(100000),'local demo asset served')
def main():
 if ROOT not in LAB.resolve().parents or LAB.exists():raise RuntimeError('EXCLUSIVE_NEW_INTEGRATION_LAB_REQUIRED')
 for port in [33938,33939]:
  with socket.socket() as s:s.bind(('127.0.0.1',port))
 LAB.mkdir(parents=True);sid=list(csv.reader(subprocess.check_output(['whoami','/user','/fo','csv','/nh'],text=True).splitlines()))[0][1]
 if not sid.startswith('S-1-'):raise RuntimeError('OWNER_ACL_REQUIRED')
 subprocess.run(['icacls',str(LAB),'/inheritance:r','/grant:r','*'+sid+':(OI)(CI)F'],check=True,stdout=subprocess.DEVNULL)
 for folder in ['http','private-images','scratch','raw','inbox','sessions','fixtures','http-temporary','request-traces']:(LAB/folder).mkdir()
 (LAB/'private-images/.htaccess').write_text('Require all denied\nOptions -Indexes -ExecCGI\n');(LAB/'ATTEMPT.json').write_text(json.dumps({'scope':'LOCAL_SYNTHETIC_MODULE01A_INTEGRATION','ports':[33938,33939]}))
 password,control=secrets.token_hex(32),secrets.token_hex(32);data=(LAB/'data').as_posix()
 with (LAB/'initialize.log').open('xb') as f:subprocess.run([str(BIN/'mysql_install_db.exe'),'--datadir='+data,'--skip-networking','--silent'],stdout=f,stderr=f,check=True,timeout=60,creationflags=subprocess.CREATE_NO_WINDOW)
 (LAB/'init.sql').write_text("ALTER USER 'root'@'localhost' IDENTIFIED BY '"+control+"';\nCREATE DATABASE oroconnect_module01a_integration_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nCREATE USER 'oro_integration_test'@'127.0.0.1' IDENTIFIED BY '"+password+"';\nCREATE USER 'oro_integration_control'@'127.0.0.1' IDENTIFIED BY '"+control+"';\nGRANT SELECT,INSERT,UPDATE,DELETE ON oroconnect_module01a_integration_test.* TO 'oro_integration_test'@'127.0.0.1';\nGRANT ALL ON oroconnect_module01a_integration_test.* TO 'oro_integration_control'@'127.0.0.1';\nGRANT SHUTDOWN ON *.* TO 'oro_integration_control'@'127.0.0.1';\n")
 (LAB/'connection.json').write_text(json.dumps(dict(host='127.0.0.1',port=33938,user='oro_integration_test',password=password,control_password=control,datadir=data+'/',review_key=secrets.token_hex(32))))
 (LAB/'shutdown.ini').write_text('[client]\nuser=oro_integration_control\npassword='+control+'\nhost=127.0.0.1\nport=33938\nprotocol=tcp\n')
 (LAB/'my.ini').write_text('[mysqld]\nbasedir=C:/xampp/mysql\ndatadir='+data+'\nport=33938\nbind-address=127.0.0.1\nskip-networking=0\nskip-name-resolve\nskip-named-pipe\nskip-log-bin\nevent-scheduler=OFF\nsql-mode=STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION\ninnodb-buffer-pool-size=32M\ninnodb-log-file-size=8M\nmax-connections=12\nlog-error='+(LAB/'server.log').as_posix()+'\npid-file='+(LAB/'server.pid').as_posix()+'\ninit-file='+(LAB/'init.sql').as_posix()+'\n')
 db=web=None;completed=False
 try:
  with (LAB/'db-process.log').open('xb') as f:db=subprocess.Popen([str(BIN/'mysqld.exe'),'--defaults-file='+(LAB/'my.ini').as_posix()],stdout=f,stderr=f,cwd=LAB,creationflags=subprocess.CREATE_NO_WINDOW)
  until=time.monotonic()+30
  while time.monotonic()<until:
   if db.poll() is not None:raise RuntimeError('INTEGRATION_DB_START_FAILED')
   if (LAB/'server.pid').exists() and (LAB/'server.pid').read_text().strip()==str(db.pid):
    try:
     with socket.create_connection(('127.0.0.1',33938),timeout=1):break
    except OSError:pass
   time.sleep(.1)
  else:raise RuntimeError('INTEGRATION_DB_START_TIMEOUT')
  print(php('Setup.php'),flush=True)
  with (LAB/'http-process.log').open('xb') as f:web=subprocess.Popen([PHP,*FLAGS,'-d','session.save_path='+str(LAB/'sessions'),'-d','upload_tmp_dir='+str(LAB/'http-temporary'),'-S','127.0.0.1:33939','-t',str(LAB/'http'),str(CANDIDATE/'TRACE-ROUTER.php')],stdout=f,stderr=f,env=ENV,cwd=LAB,creationflags=subprocess.CREATE_NO_WINDOW)
  for _ in range(100):
   if web.poll() is not None:raise RuntimeError('INTEGRATION_WEB_START_FAILED')
   try:
    with socket.create_connection(('127.0.0.1',33939),timeout=1):break
   except OSError:time.sleep(.1)
  if arg==['--owner-demo']:
   ready={'lab_id':json.loads((LAB.parent/'ATTEMPT.json').read_text())['lab_id'],'ready_monotonic':time.monotonic(),'ready_utc':time.time(),'testing_seconds':1500,'total_seconds':1800,'web_pid':web.pid,'db_pid':db.pid}
   with (LAB/'READY.json').open('x') as f:json.dump(ready,f)
   print('EVIDENCE_RETEST_READY '+ready['lab_id']+' http://127.0.0.1:33939/demo ; bounded1800s; testing1500s',flush=True)
   time.sleep(1800)
  else:raise RuntimeError('FIXED_OWNER_DEMO_SCOPE_ONLY')
  completed=True
 finally:
  (LAB/'RESULTS.json').write_text(json.dumps({'completed':completed,'checks':CHECKS,'passed':sum(v['status']=='PASS' for v in CHECKS),'failed':sum(v['status']=='FAIL' for v in CHECKS)},indent=2))
  if web and web.poll() is None:web.terminate();web.wait(timeout=10)
  if db and db.poll() is None:
   r=subprocess.run([str(BIN/'mysqladmin.exe'),'--defaults-file='+(LAB/'shutdown.ini').as_posix(),'shutdown'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=20)
   if r.returncode:raise RuntimeError('OWNED_INTEGRATION_DB_SHUTDOWN_UNVERIFIED')
   db.wait(timeout=20)
  print('INTEGRATION_OWNED_PROCESSES_STOPPED_EVIDENCE_PRESERVED',flush=True)
 print(json.dumps({'checks':len(CHECKS),'failed':sum(v['status']=='FAIL' for v in CHECKS)}))
if __name__=='__main__':main()
