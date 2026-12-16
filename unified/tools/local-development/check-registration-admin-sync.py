"""Continue the completed fictional registration with status-only login/admin read.
No additional registration,approval,real identity input or provider request.
"""
from pathlib import Path
import ast,http.cookiejar,json,os,urllib.request,urllib.error
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'REGISTRATION-ADMIN-SYNC-r1.json'
assert not O.exists(),'PRESERVE_PREVIOUS_REGISTRATION_SYNC'
assert json.loads((D/'REGISTRATION-CLIENT-HTTP-r4.json').read_text())['status']=='LOCAL_REGISTRATION_CLIENT_HTTP_PASS'
s=json.loads((D/'LOCAL-SERVICES.json').read_text());root=Path(s['private_root']);assert root.parent==Path(os.environ['TEMP']) and root.name.startswith('oroconnect-unified-local-')
c=json.loads((root/'configuration.json').read_text());assert c['environment']=='isolated-development' and c['db_port']==33975 and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'
account=json.loads((root/'registration-client-http-r4/FICTIONAL-ACCOUNT.PRIVATE.json').read_text());assert account['email'].endswith('@fixture.invalid')
accounts=json.loads((root/'accounts.json').read_text());checks=[]
tree=ast.parse(Path(__file__).with_name('readiness.py').read_text());nodes=[n for n in tree.body if isinstance(n,(ast.ClassDef,ast.FunctionDef))and n.name in ['LocalOnly','Client','check']];assert len(nodes)==3;exec(compile(ast.Module(body=nodes,type_ignores=[]),'<existing-local-only-client>','exec'))
phase='APPLICANT_LOGIN'
try:
 applicant=Client();applicant.bootstrap();code,b=applicant.request('login',account)
 check('pending_login_receives_status_only',code==403 and b.get('data',{}).get('status_only')is True,http_status=code)
 code,b=applicant.request('registration/status');check('submitted_applicant_status_pending_kyc',code==200 and b.get('data',{}).get('registration_status')=='pending' and b.get('data',{}).get('next_action')=='continue_kyc',http_status=code)
 code,_=applicant.request('me');check('pending_applicant_has_no_full_resident_session',code==401,http_status=code)
 phase='ADMINISTRATOR_QUEUE';admin=Client();admin.login('admin');code,b=admin.request('admin/registration-intake/queue');rows=b.get('data',[])
 check('administrator_queue_reads',code==200 and isinstance(rows,list),http_status=code)
 match=None
 for row in rows[:5]:
  code,detail=admin.request('admin/registration-intake/detail?intake_id='+row['intake_id']);data=detail.get('data',{})
  if code==200 and any(r.get('details',{}).get('email')==account['email']for r in data.get('revisions',[])):match=data;break
 check('submitted_mobile_client_record_visible_to_admin',match is not None)
 check('uncompleted_biometrics_cannot_approve_or_activate',match is not None and match.get('approval_available')is False and match.get('automatic_activation')is False and match.get('biometric_status')=='pending')
except Exception as e:check('execution_boundary',False,phase=phase,error_class=type(e).__name__)
report={'status':'LOCAL_REGISTRATION_ADMIN_SYNC_PASS'if checks and all(v['pass']for v in checks)else'LOCAL_REGISTRATION_ADMIN_SYNC_STOP_PRESERVE','checks':checks,'additional_registrations_created':0,'accounts_approved':0,'fictional_only':True,'real_email_or_biometric_calls':0,'production_changed':False,'credentials_or_resident_values_printed':False,'physical_mobile_execution':False}
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report));raise SystemExit(0 if report['status'].endswith('_PASS')else 1)
