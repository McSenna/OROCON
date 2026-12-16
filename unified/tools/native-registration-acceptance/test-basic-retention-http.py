"""Affected actual localhost OCR/OTP/rejection/retention, one NEW fictional case.
No native widget/production/real mail/SMS claim. Preserve any failed attempt.
"""
from pathlib import Path
import importlib.util,json,os,re,secrets,subprocess,sys,time
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent
def load(name,p):
 s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
access=load('local_private_access',B/'tools/local-development/local-test-access.py')
scenario=load('existing_registration_http',B/'tools/registration_http_scenario.py')
def main():
 assert sys.argv[1:]==['--run-one-new-fictional-case'],'EXPLICIT_NEW_FICTIONAL_TEST_REQUIRED'
 root,accounts,state=access.context();out=B/'docs/verification/basic-retention-http-20261211-r1.json'
 assert not out.exists(),'PRESERVE_EXISTING_TEST_RESULT'
 run=secrets.token_hex(8);d=root/('basic-retention-'+run);d.mkdir();(d/'ATTEMPT.json').write_text('{"attempted":true,"production_changed":false}\n')
 scenario.LAB=root;scenario.DEADLINE=time.monotonic()+100;checks=[]
 def ok(v,name):
  assert v,'AFFECTED_HTTP_ACCEPTANCE_FAILED';checks.append(name)
 def post(c,p,b,status=200):
  code,value,_=c.call(p,b);ok(code==status and value.get('success')is True,'actual_http_'+p.replace('/','_'));return value['data']
 try:
  c=scenario.Client();c.bootstrap();code,p,_=c.call('register/intake-policy');ok(code==200 and p['data']['synthetic_only']is True,'existing_fictional_policy_admitted')
  n=p['data']['notices'];ack=lambda k:dict(notice_version=n[k]['version'],notice_sha256=n[k]['sha256'],accepted=True)
  draft=post(c,'register/intake',dict(schema_version='registration-intake.v1',request_id=secrets.token_hex(16),id_type='national_id',profile_id='synthetic-national-front',upload_consent=ack('upload_ocr')),201)
  body,kind=scenario.multipart(dict(intake_id=draft['intake_id'],revision=1,request_id=secrets.token_hex(16),side='front',capture_source='gallery'),(root/'fixtures/national.png').read_bytes())
  code,v,_=c.call('register/intake/evidence',raw=body,content_type=kind);ok(code==201 and v['success'],'actual_fixture_multipart');evidence=v['data']['evidence_id']
  a=post(c,'register/intake/extract',dict(intake_id=draft['intake_id'],revision=1,request_id=secrets.token_hex(16),evidence_id=evidence))['autofill']
  ok(a['suggested_values']['first_name']=='ANA','genuine_tesseract_fictional_extraction')
  email='retention-'+run+'@fixture.invalid';details=a['suggested_values']|dict(first_name='RETENTION '+''.join(chr(65+int(v,16))for v in run),email=email,phone_number='09000000000')
  changes={'first_name':{'reason':'ocr_reading_error','note':'Dedicated fictional retention regression'}}
  request=dict(intake_id=draft['intake_id'],revision=1,request_id=secrets.token_hex(16),evidence_id=a['evidence_id'],extraction_id=a['extraction_id'],result_sha256=a['result_sha256'],previous_review_id=None,details=details,corrections=changes,information_confirmed=True,submission_consent=ack('registration_submission'))
  reviewed=post(c,'register/intake/review',request)
  otp=post(c,'register/email-otp/request',{'email':email});binding={k:otp[k]for k in ['registration_challenge_id','registration_attempt_id']}
  post(c,'register/email-otp/verify',dict(email=email,otp=scenario.inbox(email),**binding))
  password=secrets.token_urlsafe(32);result=post(c,'register/intake/submit',dict(schema_version='registration-intake.v1',intake_id=draft['intake_id'],revision=1,request_id=secrets.token_hex(16),extraction_result_sha256=reviewed['extraction_result_sha256'],details=details,password=password,**binding,information_confirmed=True,submission_consent=ack('registration_submission'),corrections=changes),201)
  ok(result['registration_status']=='pending'and result['automatic_activation']is False,'new_account_pending_without_automatic_activation')
  admin=scenario.Client();admin.bootstrap();post(admin,'login',{'email':accounts['admin']['email'],'password':accounts['admin']['password']});admin.bootstrap();post(admin,'admin/auth/verify-otp',{'otp':scenario.inbox(accounts['admin']['email'])});admin.bootstrap()
  code,context,_=admin.call('admin/registration-intake/basic-context?intake_id='+draft['intake_id']);ok(code==200 and context['success'],'actual_assigned_admin_intake_context')
  decision=post(admin,'admin/registration-intake/basic-decision',dict(intake_id=draft['intake_id'],revision=1,request_id=secrets.token_hex(16),decision='reject',reason='Dedicated fictional retention regression; no real applicant.',resident_id=None,identity_document_reviewed=True,residency_verified=False,masterlist_match_confirmed=False))
  ok(decision['registration_status']=='rejected','real_manual_rejection_persisted')
  (d/'CASE.PRIVATE.json').write_text(json.dumps(dict(test_run=run,email=email,intake_id=draft['intake_id'],evidence_id=evidence,admin_id=accounts['admin']['id']))+'\n')
  launch=load('local_service_flags',B/'tools/local-development/launch.py');env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','AWS_','EAS_'))}
  env.update(OROCONNECT_UNIFIED_CONFIG=str(root/'configuration.json'),OROCONNECT_ENV='testing',OROCONNECT_BASIC_RETENTION_TEST='1',OROCONNECT_BASIC_RETENTION_TEST_RUN=run)
  p=subprocess.run([str(launch.PHP),*launch.phpflags(root),'-d','zend.exception_ignore_args=1',str(T/'test-basic-retention-case.php')],env=env,cwd=B,capture_output=True,text=True,timeout=35)
  (d/'PHP-TEST.PRIVATE.log').write_text(p.stdout+p.stderr)
  ok(p.returncode==0,'actual_mariadb_retention_engine_completed');native=json.loads(p.stdout)
  code,q,_=admin.call('admin/registration-intake/queue');ok(code==200 and q['success'],'admin_queue_remains_available_after_minimization')
  out.write_text(json.dumps(dict(status='AFFECTED_BASIC_REGISTRATION_HTTP_MARIADB_PASS',checks=checks,retention=native,native_android_tested=False,otp='CAPTURED_LOCAL_NOT_GMAIL',new_fictional_registrations=1,new_fictional_rejections=1,existing_accepted_cases_modified=False,production_changed=False,sms_sent=0,genuine_emails_sent=0),indent=2)+'\n')
  print(json.dumps(dict(status='AFFECTED_BASIC_REGISTRATION_HTTP_MARIADB_PASS',http_checks=len(checks),retention_checks=len(native['checks']),native_android_tested=False,existing_accepted_cases_modified=False,production_changed=False,sms_sent=0,genuine_emails_sent=0)))
 except Exception:
  out.write_text(json.dumps(dict(status='STOP_PRESERVE_AFFECTED_HTTP_ATTEMPT',passed_checks=checks,private_attempt_directory=d.name,automatic_retry=False,production_changed=False),indent=2)+'\n');print('AFFECTED_BASIC_RETENTION_STOP_PRESERVE');raise SystemExit(1)
if __name__=='__main__':main()
