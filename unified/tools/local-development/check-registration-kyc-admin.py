"""Read only fictional intake KYC review metadata through normal admin auth."""
from pathlib import Path
import ast,hashlib,http.cookiejar,json,os,re,sys,urllib.request,urllib.error
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';assert sys.argv[1:]in [['--before'],['--after'],['--after','--metadata-only-admission']]
label=sys.argv[1][2:];O=D/('REGISTRATION-KYC-ADMIN-HTTP-'+label+('-metadata-only'if len(sys.argv)==3 else'')+'.json');assert not O.exists()
state=json.loads((D/'LOCAL-SERVICES.json').read_bytes());root=Path(state['private_root']);assert root.parent==Path(os.environ['TEMP'])and root.name=='oroconnect-unified-local-7e54f43fd73875f0'
c=json.loads((root/'configuration.json').read_bytes());assert c['environment']=='isolated-development'and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'and c['db_port']==33975
accounts=json.loads((root/'accounts.json').read_bytes());account=json.loads((root/'registration-client-http-r4/FICTIONAL-ACCOUNT.PRIVATE.json').read_bytes());assert account['email'].endswith('@fixture.invalid')
checks=[];tree=ast.parse(Path(__file__).with_name('readiness.py').read_text(encoding='utf-8'));exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.ClassDef,ast.FunctionDef))and n.name in ['LocalOnly','Client','check']],type_ignores=[]),'<local-only-client>','exec'))
try:
 admin=Client();admin.login('admin');code,body=admin.request('admin/registration-intake/queue');assert code==200;intake=None
 for row in body['data'][:50]:
  status,detail=admin.request('admin/registration-intake/detail?intake_id='+row['intake_id'])
  if status==200 and any(v.get('details',{}).get('email')==account['email']for v in detail.get('data',{}).get('revisions',[])):intake=row['intake_id'];break
 assert intake
 code,body=admin.request('admin/registration-intake/kyc-detail?intake_id='+intake);v=body.get('data',{});policy=v.get('code')if re.fullmatch('[A-Z_]{1,100}',str(v.get('code','')))else None
 check('confirmed_isolated_synthetic_review_route_unwired'if label=='before'else'owned_fictional_kyc_review_metadata_available',code==503 and policy=='INTAKE_GENUINE_REVIEW_DISABLED'if label=='before'else code==200 and v.get('state')=='not_started'and v.get('approval_available')is False,http_status=code,policy_code=policy)
 if label=='after':
  check('explicit_fictional_scope_no_biometric_claim',v.get('synthetic_only')is True and v.get('biometric_images_disclosed')is False and v.get('scores_disclosed')is False)
  code,bad=admin.request('admin/registration-intake/kyc-detail?intake_id='+'0'*32)
  check('unknown_intake_not_reported_as_known_not_started',code==404,http_status=code)
  resident=Client();resident.login('resident');code,_=resident.request('admin/registration-intake/kyc-detail?intake_id='+intake)
  check('resident_cannot_read_admin_review',code==403,http_status=code)
except Exception as e:check('execution_boundary',False,error_class=type(e).__name__)
result={'status':('CONFIRMED_SYNTHETIC_ADMIN_KYC_ROUTE_GAP'if label=='before'else'ACTUAL_SYNTHETIC_ADMIN_KYC_METADATA_HTTP_PASS')if checks and all(v['pass']for v in checks)else'KYC_ADMIN_METADATA_CHECK_STOP_PRESERVE','checks':checks,'synthetic_only':True,'new_registrations_or_kyc_attempts':0,'real_or_simulated_biometric_processing':0,'provider_calls':0,'accounts_approved':0,'production_changed':False,'source_pins':{n:hashlib.sha256((B/n).read_bytes()).hexdigest()for n in ['backend/integration/router.php','backend/services/kyc/RegistrationSyntheticRuntime.php','backend/services/kyc/RegistrationKycAdminReview.php']}}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(0 if all(v['pass']for v in checks)else 1)
