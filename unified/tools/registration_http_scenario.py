"""Approved existing HTTP scenario extracted without old launcher/import side effects.
Actual native execution is controlled by registration-native-lab.py only.
"""
import http.cookiejar,json,secrets,subprocess,time,urllib.request,urllib.error
from pathlib import Path
CHECKS=[]
LAB=None
FLOWS={}
DEADLINE=None
def php(*args):raise RuntimeError('Old native/launcher scope is not available.')
def check(ok,label):
 CHECKS.append({'check':label,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise RuntimeError('INTEGRATION_ASSERTION_FAILED: '+label)

class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args):return None

class Client:
 def __init__(self):
  self.cookies=http.cookiejar.CookieJar();self.open=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect(),urllib.request.HTTPCookieProcessor(self.cookies));self.token=None
 def call(self,path,body=None,raw=None,content_type='application/json',csrf=True,origin='http://127.0.0.1:33939'):
  remaining=35 if DEADLINE is None else min(35,DEADLINE-time.monotonic())
  if remaining<=0:raise RuntimeError('NATIVE_TESTING_DEADLINE_REACHED')
  url='http://127.0.0.1:33939/api/index.php/'+path
  data=json.dumps(body,ensure_ascii=False).encode() if body is not None else raw
  headers={'Origin':origin}
  if data is not None:headers['Content-Type']=content_type
  if self.token and csrf:headers['X-CSRF-Token']=self.token
  req=urllib.request.Request(url,data,headers)
  try:r=self.open.open(req,timeout=remaining)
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
 details=a['suggested_values']|dict(first_name='ANNA '+chr(65+number%26),email=f'workflow-{number}@fixture.invalid',phone_number='09000000000')
 corrections=dict(first_name=dict(reason='ocr_reading_error',note='Synthetic correction'))
 review=dict(intake_id=id,revision=1,request_id=secrets.token_hex(16),evidence_id=a['evidence_id'],extraction_id=a['extraction_id'],result_sha256=a['result_sha256'],previous_review_id=None,details=details,corrections=corrections,information_confirmed=True,submission_consent=ack('registration_submission'))
 status,v,_=c.call('register/intake/review',review,csrf=False);check(status==403,'mutation missing CSRF denied')
 confirmed=c.post('register/intake/review',review)['data'];check(confirmed['extraction_result_sha256']!=a['result_sha256'],'D/E display vs consolidated digest')
 status,v,_=c.call('register/email-otp/request',dict(email='other@fixture.invalid'));check(status==422,'OTP destination server bound')
 issued=time.monotonic();otp=c.post('register/email-otp/request',dict(email=details['email']))['data'];binding={k:otp[k] for k in ['registration_challenge_id','registration_attempt_id']}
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
 FLOWS[id]={'client':c,'details':details,'ack':ack,'otp_issued':issued,'original_binding':binding,'kind':kind,'evidence':evidence['evidence_id']}
 return id

def correction_workflow(id):
 """Same normal applicant session, fresh owned evidence/review/OTP, same account.
 No SQL edits to clocks/counters. Respect the real OTP cooldown before dispatch.
 """
 f=FLOWS[id];c=f['client'];ack=f['ack'];kind=f['kind']
 requested=json.loads(php('request-correction',id));old=json.loads(php('case-proof',id))
 c.bootstrap();status,policy,_=c.call('register/intake-policy');owned=policy['data']['owned_case']
 check(status==200 and owned['intake_id']==id and owned['workflow_state']=='correction_requested','same authenticated correction ownership')
 req=dict(intake_id=id,revision=old['revision'],request_id=secrets.token_hex(16),upload_consent=ack('upload_ocr'))
 draft=c.post('register/intake/correction-begin',req)['data'];revision=draft['revision']
 check(revision==old['revision']+1,'fresh immutable correction revision')
 body,ctype=multipart(dict(intake_id=id,revision=revision,request_id=secrets.token_hex(16),side='front',capture_source='gallery'),(LAB/'fixtures'/f'{kind}.png').read_bytes())
 status,v,_=c.call('register/intake/evidence',raw=body,content_type=ctype);check(status==201,'fresh replacement evidence accepted')
 evidence=v['data']['evidence_id'];a=c.post('register/intake/extract',dict(intake_id=id,revision=revision,request_id=secrets.token_hex(16),evidence_id=evidence))['data']['autofill']
 details=f['details']|{'first_name':'ANNE'};corrections={'first_name':{'reason':'ocr_reading_error','note':'Synthetic scoped correction'}}
 review=dict(intake_id=id,revision=revision,request_id=secrets.token_hex(16),evidence_id=a['evidence_id'],extraction_id=a['extraction_id'],result_sha256=a['result_sha256'],previous_review_id=None,details=details,corrections=corrections,information_confirmed=True,submission_consent=ack('registration_submission'))
 confirmed=c.post('register/intake/review',review)['data']
 status,_,_=c.call('register/email-otp/verify',dict(email=details['email'],otp='000000',**f['original_binding']));check(status==422,'superseded revision OTP proof rejected')
 # Existing 60-second server cooldown is preserved, never reset in SQL.
 wait=max(0,62-(time.monotonic()-f['otp_issued']))
 if wait:time.sleep(wait)
 proof=c.post('register/email-otp/request',dict(email=details['email']))['data'];binding={k:proof[k]for k in ['registration_challenge_id','registration_attempt_id']}
 c.post('register/email-otp/verify',dict(email=details['email'],otp=inbox(details['email']),**binding))
 final=dict(schema_version='registration-intake.v1',intake_id=id,revision=revision,expected_parent_revision=old['revision'],correction_request_id=requested['correction']['correction_request_id'],request_id=secrets.token_hex(16),extraction_result_sha256=confirmed['extraction_result_sha256'],details=details,corrections=corrections,information_confirmed=True,submission_consent=ack('registration_submission'),**binding)
 result=c.post('register/intake/resubmit',final)['data'];check(result['same_account']and result['requires_fresh_kyc']and not result['automatic_activation'],'same account resubmitted pending fresh KYC')
 replay=c.post('register/intake/resubmit',final)['data'];check(replay['replayed']and replay['intake_id']==id,'same-key lost-response resubmission reconciliation')
 after=json.loads(php('case-proof',id));check(after['user_id']==old['user_id']and after['resident_id']==old['resident_id']and after['password_sha256']==old['password_sha256']and after['legacy_snapshots']==old['legacy_snapshots']and after['submit_receipts']==old['submit_receipts']+1,'original account/resident/password/snapshot preserved with one additional revision receipt')
 f['details']=details;f['evidence']=evidence
 return after

def unified_service_workflows(c,services):
 """Future same-lab HTTP checks; no execution on import or independent launch."""
 status,v,_=c.call('appointment/availability?date='+services['appointment_date'])
 check(status==200,'current native HTTP appointment availability')
 booking={'user_id':services['resident_user_id'],'date':services['appointment_date'],'official_id':services['official_id'],'reason':'FICTIONAL HTTP TEST','request_key':'native-http-appointment-001'}
 result=c.post('appointment/create',booking)['data'];a=result['appointment']
 check(a['status']=='approved' and a['start_time']=='09:00:00','HTTP date-only earliest automatic confirmation')
 check(c.post('appointment/create',booking)['data']['replayed'],'HTTP booking replay no duplicate')
 status,_,_=c.call('appointment/cancel',{'id':a['id']},csrf=False);check(status==403,'HTTP appointment CSRF boundary')
 c.post('appointment/cancel',{'id':a['id']})
 complaint={'category':'Noise','complaint_text':'FICTIONAL HTTP CONCERN','request_key':'native-http-complaint-001'}
 result=c.post('complaint/create',complaint)['data'];row=result['complaint']
 check(row['status']=='received' and row['reference'].startswith('C-'),'HTTP automatic complaint receipt')
 check(c.post('complaint/create',complaint)['data']['replayed'],'HTTP complaint replay no duplicate')
 status,_,_=c.call('complaint/update-status',{'id':row['id'],'expected_revision':row['revision'],'status':'resolved','reason':'FORGED','resolution':'FORGED'})
 check(status==403,'resident cannot handle or resolve complaint')
 status,v,_=c.call('complaint/user/'+str(services['resident_user_id']))
 check(status==200 and any(int(r['id'])==services['complaint_id'] and r['status']=='closed' and len(r['history'])==5 for r in v['data']['complaints']),'HTTP actual owned closed complaint and complete history')
 status,v,_=c.call('notifications/my');check(status==200 and bool(v['data']['notifications']),'HTTP owned server notification feed')
