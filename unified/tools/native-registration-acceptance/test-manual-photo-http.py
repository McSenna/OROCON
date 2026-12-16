"""One actual fictional PHP/Tesseract/MariaDB/manual-photo registration.
Native camera and genuine email delivery are NOT substituted acceptance claims.
"""
from pathlib import Path
import hashlib,importlib.util,json,os,re,secrets,subprocess,sys,time
from http.cookiejar import Cookie
B=Path(__file__).resolve().parents[2]
def load(name,p):
 s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
access=load('private_access',B/'tools/local-development/local-test-access.py')
http=load('registration_http',B/'tools/registration_http_scenario.py')
def main():
 root,accounts,state=access.context();d=root/'manual-photo-local';out=d/'HTTP-RESULT.json'
 continuation=sys.argv[1:]in[['--continue-confirmed-audit-rollback'],['--continue-corrected-session-helper']]
 fresh=sys.argv[1:]==['--new-after-confirmed-expired-draft']
 pending=sys.argv[1:]==['--new-manual-rejection-for-browser']
 assert sys.argv[1:]==[]or continuation or fresh or pending,'EXPLICIT_LOCAL_TEST_MODE_REQUIRED'
 if pending:out=d/'HTTP-PENDING-REJECTION.json'
 if fresh:
  original=json.loads(out.read_bytes());assert original['status']=='MANUAL_PHOTO_HTTP_STOP_PRESERVE'and len(original['passed_checks'])==9
  out=d/'HTTP-RESULT-r4.json'
 previous=None
 if continuation:
  previous=json.loads(out.read_bytes());assert previous['status']=='MANUAL_PHOTO_HTTP_STOP_PRESERVE'and len(previous['passed_checks'])==9
  flags=load('local_flags',B/'tools/local-development/launch.py');env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EAS_','AWS_','EXPO_'))};env.update(OROCONNECT_UNIFIED_CONFIG=str(root/'configuration.json'),OROCONNECT_MANUAL_PHOTO_LOCAL_INSPECT='1')
  probe=subprocess.run([str(flags.PHP),*flags.phpflags(root),str(Path(__file__).with_name('inspect-manual-photo-local.php'))],env=env,capture_output=True,timeout=15)
  assert probe.returncode==0,'READ_ONLY_ROLLBACK_RECONCILIATION_REQUIRED'
  out=d/('HTTP-RESULT-r3.json'if sys.argv[1:]==['--continue-corrected-session-helper']else'HTTP-RESULT-r2.json')
 assert not out.exists(),'PRESERVE_PREVIOUS_MANUAL_PHOTO_HTTP_RESULT'
 case=json.loads((d/('CASE-REJECT.PRIVATE.json'if pending else'CASE.PRIVATE.json')).read_bytes());checks=[];trace={}
 http.LAB=root;http.DEADLINE=time.monotonic()+180
 def ok(v,n):
  assert v,'MANUAL_PHOTO_HTTP_ASSERTION_FAILED';checks.append(n)
 def request(c,p,b=None,status=200,success=True):
  code,v,_=c.call(p,b)
  if code!=status or v.get('success')is not success:
   trace['failed_request']={'route':p.split('?')[0],'http':code,'safe_code':v.get('data',{}).get('code')}
  ok(code==status and v.get('success')is success,p+'_'+str(status));return v.get('data',{})
 def upload(c,route,fields,file,status=201):
  body,kind=http.multipart(fields,file.read_bytes());code,v,_=c.call(route,raw=body,content_type=kind)
  if code!=status:trace['failed_request']={'route':route,'http':code,'safe_code':v.get('data',{}).get('code')}
  ok(code==status and v.get('success')is(status==201),route+'_'+str(status));return v.get('data',{})
 try:
  c=http.Client()
  if continuation:
   id=previous['trace']['intake_id'];matches=[f for f in(root/'sessions').glob('sess_*')if id.encode()in f.read_bytes()]
   assert len(matches)==1 and re.fullmatch(r'sess_[A-Za-z0-9,-]+',matches[0].name),'EXACT_EXISTING_FICTIONAL_SESSION_REQUIRED'
   config=json.loads((root/'configuration.json').read_bytes());name='oroconnect_unified_development_'+hashlib.sha256(config['db_name'].encode()).hexdigest()[:16]
   c.cookies.set_cookie(Cookie(0,name,matches[0].name[5:],None,False,'127.0.0.1',False,False,'/',True,False,None,True,None,None,{}))
  c.bootstrap();p=request(c,'register/intake-policy');n=p['notices'];ack=lambda k:dict(notice_version=n[k]['version'],notice_sha256=n[k]['sha256'],accepted=True)
  photo=request(c,'register/manual-photo-policy')['manual_photo'];ok(photo['manual_review_only']and photo['automated_processing']is False,'manual_only_policy')
  if not continuation:
   intake=request(c,'register/intake',dict(schema_version='registration-intake.v1',request_id=secrets.token_hex(16),id_type='national_id',profile_id='synthetic-national-front',upload_consent=ack('upload_ocr')),201);id=intake['intake_id']
   e=upload(c,'register/intake/evidence',dict(intake_id=id,revision=1,request_id=secrets.token_hex(16),side='front',capture_source='gallery'),root/'fixtures/national.png')
   a=request(c,'register/intake/extract',dict(intake_id=id,revision=1,request_id=secrets.token_hex(16),evidence_id=e['evidence_id']))['autofill']
  else:a=request(c,'register/intake/review?intake_id='+id)['autofill']
  trace['intake_id']=id;ok(a['suggested_values']['first_name']=='ANA','actual_tesseract_preserved')
  details=a['suggested_values']|dict(first_name=case['first_name'],last_name=case['last_name'],birthdate=case['birthdate'],email=case['email'],phone_number='09000000000')
  changes={'last_name':{'reason':'ocr_reading_error','note':'Dedicated fictional manual photo acceptance'}}
  review=dict(intake_id=id,revision=1,request_id=secrets.token_hex(16),evidence_id=a['evidence_id'],extraction_id=a['extraction_id'],result_sha256=a['result_sha256'],previous_review_id=None,details=details,corrections=changes,information_confirmed=True,submission_consent=ack('registration_submission'))
  if not continuation:request(c,'register/intake/review',review,409,False)
  fields=dict(intake_id=id,revision=1,request_id=secrets.token_hex(16),capture_source='camera',notice_version=photo['notice_version'],notice_sha256=photo['notice_sha256'],accepted='true')
  if not continuation:upload(c,'register/intake/manual-photo',fields|dict(accepted='false'),root/'fixtures/manual-face-local.png',422)
  saved=upload(c,'register/intake/manual-photo',fields,root/'fixtures/manual-face-local.png');trace['photo_id']=saved['photo_id']
  ok(saved['manual_review_only']and saved['automated_processing']is False,'encrypted_ordinary_photo_receipt')
  upload(c,'register/intake/manual-photo',fields|dict(request_id=secrets.token_hex(16)),root/'fixtures/manual-face-local.png',409)
  reviewed=request(c,'register/intake/review',review|dict(request_id=secrets.token_hex(16)))
  otp=request(c,'register/email-otp/request',{'email':case['email']});binding={k:otp[k]for k in ['registration_challenge_id','registration_attempt_id']}
  request(c,'register/email-otp/verify',dict(email=case['email'],otp=http.inbox(case['email']),**binding))
  password=secrets.token_urlsafe(32);result=request(c,'register/intake/submit',dict(schema_version='registration-intake.v1',intake_id=id,revision=1,request_id=secrets.token_hex(16),extraction_result_sha256=reviewed['extraction_result_sha256'],details=details,password=password,**binding,information_confirmed=True,submission_consent=ack('registration_submission'),corrections=changes),201)
  ok(result['registration_status']=='pending'and result['automatic_activation']is False,'pending_only_no_auto_identity')
  guest=http.Client();guest.bootstrap();request(guest,'admin/registration-intake/basic-manual-photo?intake_id='+id+'&photo_id='+saved['photo_id'],status=401,success=False)
  admin=http.Client();admin.bootstrap();request(admin,'login',{'email':accounts['admin']['email'],'password':accounts['admin']['password']});admin.bootstrap();request(admin,'admin/auth/verify-otp',{'otp':http.inbox(accounts['admin']['email'])});admin.bootstrap()
  context=request(admin,'admin/registration-intake/basic-context?intake_id='+id);ok(context['manual_photo']['photo_id']==saved['photo_id']and context['candidate']['id']==case['resident_id'],'admin_photo_and_authoritative_masterlist_match')
  if pending:
   auth=dict(fictional_only=True,email=case['email'],intake=id,photo_id=saved['photo_id'],evidence_id=e['evidence_id'],cookies=[dict(name=x.name,value=x.value,domain='127.0.0.1',path=x.path,secure=x.secure,httpOnly=True,sameSite='Lax')for x in admin.cookies])
   (d/'BROWSER-AUTH.PRIVATE.json').write_text(json.dumps(auth));(d/'REJECT-ACCOUNT.PRIVATE.json').write_text(json.dumps(dict(email=case['email'],password=password,intake_id=id,photo_id=saved['photo_id'])))
   receipt=dict(status='FICTIONAL_PHOTO_CASE_PENDING_BROWSER_MANUAL_REJECTION',checks=checks,checks_passed=len(checks),native_android_tested=False,genuine_gmail_tested=False,production_changed=False,sms_sent=0)
   out.write_text(json.dumps(receipt,indent=2));print(json.dumps({k:v for k,v in receipt.items()if k!='checks'}));return
  code,raw,_=admin.call('admin/registration-intake/basic-manual-photo?intake_id='+id+'&photo_id='+saved['photo_id'])
  ok(code==200 and hashlib.sha256(raw).hexdigest()==hashlib.sha256((root/'fixtures/manual-face-local.png').read_bytes()).hexdigest(),'actual_authorized_photo_bytes')
  decision=dict(intake_id=id,revision=1,request_id=secrets.token_hex(16),decision='approve',reason='Authorized fictional manual ID, photo and Masterlist review.',resident_id=case['resident_id'],identity_document_reviewed=True,residency_verified=True,masterlist_match_confirmed=True)
  request(admin,'admin/registration-intake/basic-decision',decision,422,False)
  approved=request(admin,'admin/registration-intake/basic-decision',decision|dict(request_id=secrets.token_hex(16),manual_photo_reviewed=True))
  ok(approved['registration_status']=='verified'and approved['biometric_verification_performed']is False,'manual_activation_without_biometric_result')
  resident=http.Client();resident.bootstrap();request(resident,'login',dict(email=case['email'],password=password));resident.bootstrap();me=request(resident,'me');ok(me['user']['role']=='resident'and me['user']['verification_status']=='verified','fresh_login_after_manual_activation')
  request(resident,'me');request(resident,'logout',{});request(resident,'me',status=401,success=False)
  (d/'ACCOUNT.PRIVATE.json').write_text(json.dumps(dict(email=case['email'],password=password,intake_id=id,photo_id=saved['photo_id'])))
  receipt=dict(status='ACTUAL_MANUAL_PHOTO_REGISTRATION_HTTP_PASS',checks=checks,checks_passed=len(checks),native_android_tested=False,genuine_gmail_tested=False,otp='CAPTURED_LOCAL_EVIDENCE_BOUND',actual_tesseract=True,actual_mariadb=True,manual_approval=True,biometric_processing=False,production_changed=False,sms_sent=0)
  out.write_text(json.dumps(receipt,indent=2));(B/'docs/verification/manual-photo-registration-http-20261211-r1.json').write_text(json.dumps(receipt,indent=2)+'\n');print(json.dumps({k:v for k,v in receipt.items()if k!='checks'}))
 except Exception as e:
  safe=str(e)if re.fullmatch('[A-Z0-9_]+',str(e))else type(e).__name__
  out.write_text(json.dumps(dict(status='MANUAL_PHOTO_HTTP_STOP_PRESERVE',passed_checks=checks,trace=trace,safe_stop=safe,production_changed=False),indent=2))
  print(json.dumps(dict(status='MANUAL_PHOTO_HTTP_STOP_PRESERVE',checks_passed=len(checks),last_check=checks[-1]if checks else None,production_changed=False)));raise SystemExit(1)
if __name__=='__main__':main()
