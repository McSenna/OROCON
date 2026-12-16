"""One owner-only localhost check; no provider calls, build or production change."""
from pathlib import Path
import csv,ctypes,hashlib,importlib.util,io,json,os,subprocess,sys
B=Path(__file__).resolve().parents[2];V=B/'docs/verification'
PINS={
 'tools/final-release-20261211/check-existing-restored-registration.cjs':'d837ee71c652c7f5f763415856f638a9d898f0bb59da629085edd401893544a3',
 'tools/final-release-20261211/check-existing-restored-registration.php':'e433784ccf072eebf77730eca329310d7c944bf6a8d06a47c7dcda4ad5ffea1d',
 'tools/local-development/local-test-access.py':'fd8143bf3519dd1beafab5ecfd414aea5cdf8e34bfda87a653a614970535d63c'}
phase='TOOL_CUSTODY';attempt=V/'existing-restored-registration-owner-attempt-20261211-r1.json'
result=V/'existing-restored-registration-owner-result-20261211-r1.json'
def require(ok,code):
 if not ok:raise RuntimeError(code)
try:
 require(sys.argv[1:] in [[],['--check-only']],'NO_OTHER_ACTION_ALLOWED')
 for name,pin in PINS.items():
  p=B/name;require(p.is_file()and not p.is_symlink()and hashlib.sha256(p.read_bytes()).hexdigest()==pin,'REVIEWED_TEST_TOOL_CHANGED')
 if sys.argv[1:]:
  print(json.dumps({'status':'OWNER_LOCAL_TEST_DEPENDENCY_PINS_PASS','tools':len(PINS),'network_requests':0,'private_files_read':False,'production_changed':False}));raise SystemExit(0)
 phase='OWNER_CONTEXT';require(os.name=='nt'and not ctypes.windll.shell32.IsUserAnAdmin(),'NORMAL_OWNER_SESSION_REQUIRED')
 who=subprocess.run([str(Path(os.environ['SystemRoot'])/'System32/whoami.exe'),'/user','/fo','csv','/nh'],capture_output=True,text=True,timeout=5,creationflags=subprocess.CREATE_NO_WINDOW)
 rows=list(csv.reader(io.StringIO(who.stdout)));require(who.returncode==0 and len(rows)==1 and rows[0][-1]=='S-1-5-21-525161491-3375695521-667585846-1001','EXPECTED_OWNER_REQUIRED')
 require(not attempt.exists()and not result.exists()and not(V/'existing-restored-registration-current-20261211-r1.json').exists(),'PRESERVE_PREVIOUS_LOCAL_CHECK_NO_RETRY')
 phase='PRIVATE_LOCAL_ISOLATION'
 spec=importlib.util.spec_from_file_location('fixture_access',B/'tools/local-development/local-test-access.py');helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper)
 root,accounts,state=helper.context()
 for name in ['ACCOUNT.PRIVATE.json','MASTERLIST.PRIVATE.json']:
  p=root/'restored-registration-ui-20261211-r1'/name;helper.file_bytes(p,8192);helper.private_acl(p)
 with attempt.open('x',encoding='utf-8')as stream:json.dump({'status':'ONE_EXISTING_FICTIONAL_REGISTRATION_LOCAL_CHECK','production_changed':False,'real_mail_or_sms_allowed':False,'new_registrations_allowed':False,'automatic_retry':False},stream)
 phase='CURRENT_LOCAL_BACKEND'
 env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EAS_','EXPO_','VITE_'))and k!='NODE_OPTIONS'}
 run=subprocess.run(['C:/Program Files/nodejs/node.exe','--max-old-space-size=128',str(B/'tools/final-release-20261211/check-existing-restored-registration.cjs')],cwd=B,env=env,capture_output=True,text=True,timeout=120,creationflags=subprocess.CREATE_NO_WINDOW)
 evidence=V/'existing-restored-registration-current-20261211-r1.json'
 require(run.returncode==0 and evidence.is_file(),'PRESERVE_LOCAL_CHECK_FAILURE')
 value=json.loads(evidence.read_bytes());require(value['status']=='CURRENT_EXISTING_FICTIONAL_REGISTRATION_BACKEND_ACCEPTANCE_PASS','LOCAL_CHECK_NOT_ACCEPTED')
 out={'status':value['status'],'checks_passed':len(value['checks']),'new_registrations':0,'new_masterlist_records':0,'new_manual_decisions':0,'captured_local_admin_otp':True,'local_authentication_and_access_audit_writes':True,'genuine_emails_sent':0,'sms_sent':0,'production_changed':False,'credentials_printed':False,'automatic_retry':False}
 with result.open('x',encoding='utf-8')as stream:json.dump(out,stream,indent=2)
 print(json.dumps(out))
except Exception as error:
 code=str(error)if isinstance(error,RuntimeError)and str(error).replace('_','').isalnum()else'UNCONFIRMED_NO_PRIVATE_OUTPUT'
 out={'status':'OWNER_LOCAL_REGISTRATION_CHECK_STOP_PRESERVE','phase':phase,'code':code,'raw_child_output_printed':False,'credentials_printed':False,'production_changed':False,'automatic_retry':False}
 if attempt.exists()and not result.exists():
  with result.open('x',encoding='utf-8')as stream:json.dump(out,stream,indent=2)
 print(json.dumps(out));raise SystemExit(1)
