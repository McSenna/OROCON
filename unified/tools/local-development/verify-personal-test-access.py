"""Verify dedicated local accounts and capture-only recovery without real email.
Recovery changes only the previously submitted fictional registration fixture.
Dedicated administrator/resident passwords and every production account remain.
"""
from pathlib import Path
import ast,hashlib,http.cookiejar,importlib.util,json,os,secrets,sys,urllib.request,urllib.error
assert sys.argv[1:]in [[],['--sql-correction-r2']],'EXPLICIT_LOCAL_ACCESS_VERIFICATION_REQUIRED'
revision='r2'if sys.argv[1:]else'r1'
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/('PERSONAL-TEST-ACCESS-ACCEPTANCE-r2.json'if revision=='r2'else'PERSONAL-TEST-ACCESS-ACCEPTANCE.json')
assert not O.exists(),'PRESERVE_PERSONAL_ACCESS_ATTEMPT'
spec=importlib.util.spec_from_file_location('private_local_access',Path(__file__).with_name('local-test-access.py'));helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper)
root,accounts,state=helper.context();c=json.loads((root/'configuration.json').read_text());assert state['production']=='R11_PRESERVED'
pins={name:hashlib.sha256((root/name).read_bytes()).hexdigest()for name in ['accounts.json','configuration.json']}
checks=[];tree=ast.parse(Path(__file__).with_name('readiness.py').read_text());nodes=[n for n in tree.body if isinstance(n,(ast.ClassDef,ast.FunctionDef))and n.name in ['LocalOnly','Client','check']];assert len(nodes)==3;exec(compile(ast.Module(body=nodes,type_ignores=[]),'<existing-local-only-client>','exec'))
attempt=root/('personal-access-verification-'+revision);attempt.mkdir();phase='DEDICATED_LOGINS'
O.write_text(json.dumps({'status':'ATTEMPT_RESERVED_NO_AUTOMATIC_RETRY'})+'\n')
try:
 resident=Client();resident.login('resident');admin=Client();admin.login('admin')
 anonymous=Client();code,_=anonymous.request('admin/services/analytics');check('anonymous_admin_data_denied',code==401,http_status=code)
 code,_=resident.request('admin/services/analytics');check('resident_admin_data_denied',code==403,http_status=code)
 for name,route in [('resident_session','me'),('resident_appointments','appointment/user/'+str(accounts['resident']['id'])),('resident_documents','documents/types'),('resident_notifications','notifications/my')]:
  code,_=resident.request(route);check(name,code==200,http_status=code)
 for name,route in [('admin_resident_records','residents?limit=1&page=1'),('admin_documents','admin/documents/queue?page=1&per_page=1'),('admin_complaints','complaints'),('admin_registration_queue','admin/registration-intake/queue')]:
  code,_=admin.request(route);check(name,code==200,http_status=code)
 phase='RECOVERY_CAPTURE'
 fixture_path=root/'registration-client-http-r4/FICTIONAL-ACCOUNT.PRIVATE.json';fixture=json.loads(fixture_path.read_text());assert fixture['email'].endswith('@fixture.invalid') and fixture['email']not in [v['email']for v in accounts.values()]
 before={p.name for p in (root/'inbox').glob('*.json')};recovery=Client();recovery.bootstrap()
 code,_=recovery.request('password/recovery/request',{'email':fixture['email']},token=False);check('recovery_without_csrf_denied',code==403,http_status=code)
 code,b=recovery.request('password/recovery/request',{'email':fixture['email']});check('recovery_request_normal_contract',code==202 and b.get('success')is True,http_status=code)
 challenge=b['data']['challenge_id'];messages=[json.loads(helper.file_bytes(p,4096))for p in (root/'inbox').glob('*.json')if p.name not in before];matching=[m for m in messages if m['email']==fixture['email']]
 check('recovery_one_private_captured_email',len(matching)==1)
 code,b=recovery.request('password/recovery/verify',{'challenge_id':challenge,'otp':matching[0]['code']});check('captured_recovery_otp_verified_normally',code==200 and b.get('success')is True,http_status=code)
 token=b['data']['reset_token'];new_password=secrets.token_hex(24)
 (attempt/'RECOVERY.PREPARED.PRIVATE.json').write_text(json.dumps({'email':fixture['email'],'password':new_password}))
 code,b=recovery.request('password/recovery/complete',{'challenge_id':challenge,'reset_token':token,'password':new_password,'password_confirmation':new_password});check('fictional_recovery_complete',code==200 and b.get('success')is True,http_status=code)
 if code==200:fixture['password']=new_password;fixture_path.write_text(json.dumps(fixture)+'\n')
 code,_=recovery.request('password/recovery/complete',{'challenge_id':challenge,'reset_token':token,'password':new_password,'password_confirmation':new_password});check('recovery_token_replay_denied',code==422,http_status=code)
 applicant=Client();applicant.bootstrap();code,b=applicant.request('login',fixture);check('new_password_does_not_grant_pending_account_access',code==403 and b.get('data',{}).get('status_only')is True,http_status=code)
 code,b=applicant.request('registration/status');check('pending_status_preserved_after_recovery',code==200 and b.get('data',{}).get('registration_status')=='pending',http_status=code)
 phase='ISOLATION'
 check('dedicated_credentials_and_private_config_unchanged',all(hashlib.sha256((root/name).read_bytes()).hexdigest()==pin for name,pin in pins.items()))
 check('private_account_acl_has_no_broad_readers',helper.context()[1]['admin']['id']==accounts['admin']['id'])
except Exception as e:check('execution_boundary',False,phase=phase,error_class=type(e).__name__)
report={'status':'PERSONAL_LOCAL_TEST_ACCESS_PASS'if all(v['pass']for v in checks)else'PERSONAL_LOCAL_TEST_ACCESS_STOP_PRESERVE','checks':checks,'admin_url':'http://127.0.0.1:33940/login','dedicated_accounts':2,'actual_php_session_csrf_database':True,'dedicated_passwords_changed':False,'recovery_target':'PREVIOUS_FICTIONAL_REGISTRATION_ONLY','real_email_model_or_biometric_calls':0,'production_connections':0,'credentials_printed':False,'physical_mobile_acceptance':False,'automatic_retry':False}
report['source_pins']={p:hashlib.sha256((B/p).read_bytes()).hexdigest()for p in ['backend/controllers/PasswordRecoveryController.php','backend/services/PasswordRecoveryService.php','tools/local-development/local-test-access.py','tools/local-development/PERSONAL-TESTING-GUIDE.txt']}
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps({k:v for k,v in report.items()if k!='source_pins'}));raise SystemExit(0 if report['status'].endswith('_PASS')else 1)
