"""Check only the owned fictional applicant's administrative OTP status field."""
from pathlib import Path
import ast,hashlib,http.cookiejar,json,os,sys,urllib.request,urllib.error
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210'
assert sys.argv[1:]in [['--before'],['--after'],['--before','--host-loopback'],['--after','--host-loopback']],'NAMED_CHECK_REQUIRED'
label=sys.argv[1][2:];out=D/('REGISTRATION-ADMIN-OTP-VISIBILITY-'+label+('-host'if len(sys.argv)==3 else'')+'.json');assert not out.exists()
s=json.loads((D/'LOCAL-SERVICES.json').read_bytes());root=Path(s['private_root']);assert root.parent==Path(os.environ['TEMP'])and root.name.startswith('oroconnect-unified-local-')
c=json.loads((root/'configuration.json').read_bytes());assert c['environment']=='isolated-development'and c['db_port']==33975 and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'
account=json.loads((root/'registration-client-http-r4/FICTIONAL-ACCOUNT.PRIVATE.json').read_bytes());assert account['email'].endswith('@fixture.invalid')
accounts=json.loads((root/'accounts.json').read_bytes());assert account['email']not in [v['email']for v in accounts.values()]
checks=[];tree=ast.parse(Path(__file__).with_name('readiness.py').read_text(encoding='utf-8'));nodes=[n for n in tree.body if isinstance(n,(ast.ClassDef,ast.FunctionDef))and n.name in ['LocalOnly','Client','check']];assert len(nodes)==3;exec(compile(ast.Module(body=nodes,type_ignores=[]),'<local-only-client>','exec'))
phase='ADMIN_NORMAL_CAPTURED_OTP_LOGIN'
try:
 admin=Client();admin.login('admin');code,b=admin.request('admin/registration-intake/queue');rows=b.get('data',[])
 check('authenticated_admin_queue',code==200 and isinstance(rows,list),http_status=code)
 match=None
 for row in rows[:50]:
  code,body=admin.request('admin/registration-intake/detail?intake_id='+row['intake_id']);v=body.get('data',{})
  if code==200 and any(r.get('details',{}).get('email')==account['email']for r in v.get('revisions',[])):match=v;break
 check('owned_fictional_registered_applicant_found',match is not None)
 if match:
  check('pending_status_preserved',match.get('registration_status')=='pending'and match.get('automatic_activation')is False and match.get('approval_available')is False)
  check('no_otp_secret_in_dto',not any(k in match for k in ['otp','otp_code','otp_hash','registration_attempt_id','registration_challenge_id']))
  check('verified_otp_field_absent_confirmed'if label=='before'else'actual_bound_consumed_otp_visible_as_boolean',('email_verified'not in match)if label=='before'else match.get('email_verified')is True)
except Exception as e:check('execution_boundary',False,phase=phase,error_class=type(e).__name__,connection_error_class=type(e.reason).__name__ if isinstance(e,urllib.error.URLError)else None)
status=('CONFIRMED_ADMIN_OTP_STATUS_CONTRACT_GAP'if label=='before'else'ACTUAL_LOCAL_ADMIN_OTP_STATUS_HTTP_PASS')if checks and all(v['pass']for v in checks)else'ADMIN_OTP_STATUS_CHECK_STOP_PRESERVE'
result={'status':status,'checks':checks,'registration_or_service_records_created':0,'accounts_activated':0,'otp_delivery':'Local capture only;normal administrator auth','fictional_only':True,'raw_response_or_otp_printed':False,'identity_images_requested':False,'production_changed':False,'source_pins':{p:hashlib.sha256((B/p).read_bytes()).hexdigest()for p in ['backend/services/RegistrationIntakeAdminQueue.php','frontend/src/pages/RegistrationIntakeReview.jsx']}}
out.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(0 if'PASS'in status or status.startswith('CONFIRMED_')else 1)
