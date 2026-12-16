"""Reconcile zero browser writes, reject this one local case, verify its retention."""
from pathlib import Path
import hashlib,importlib.util,json,os,secrets,subprocess,sys,time
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent
def load(n,p):
 s=importlib.util.spec_from_file_location(n,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
a=load('private_local',B/'tools/local-development/local-test-access.py');h=load('local_http',B/'tools/registration_http_scenario.py');flags=load('local_flags',B/'tools/local-development/launch.py')
root,accounts,_=a.context();d=root/'manual-photo-local';out=d/'REJECTION-AND-RETENTION-RESULT.json'
if sys.argv[1:]==['--corrected-login-fields']:
 prior=json.loads(out.read_bytes());assert prior['status']=='STOP_PRESERVE_NO_RETRY'and len(prior['http_checks'])==0;out=d/'REJECTION-AND-RETENTION-RESULT-r2.json'
else:assert sys.argv[1:]==[]
assert not out.exists(),'PRESERVE_REJECTION_RETENTION_ACCEPTANCE'
for r in['r1','r2','r3']:
 j=json.loads((B/('docs/verification/manual-photo-admin-browser-20261211-'+r+'/RESULT.json')).read_bytes());assert j['one_fictional_rejection_posts']==0,'RECONCILE_BROWSER_DECISION_FIRST'
case=json.loads((d/'REJECT-ACCOUNT.PRIVATE.json').read_bytes());h.LAB=root;h.DEADLINE=time.monotonic()+80;checks=[]
def request(c,p,b=None,status=200):
 code,v,_=c.call(p,b);assert code==status and v['success']is(status<300),'PHOTO_ACCEPTANCE_HTTP_FAILED';checks.append(p.split('?')[0]+'_'+str(code));return v.get('data',{})
try:
 admin=h.Client();admin.bootstrap();request(admin,'login',{k:accounts['admin'][k]for k in ['email','password']});admin.bootstrap();request(admin,'admin/auth/verify-otp',dict(otp=h.inbox(accounts['admin']['email'])));admin.bootstrap()
 context=request(admin,'admin/registration-intake/basic-context?intake_id='+case['intake_id']);assert context['registration_status']=='pending'and context['manual_photo']['photo_id']==case['photo_id']
 code,body,_=admin.call('admin/registration-intake/basic-manual-photo?intake_id='+case['intake_id']+'&photo_id='+case['photo_id']);assert code==200 and hashlib.sha256(body).digest()==hashlib.sha256((root/'fixtures/manual-face-local.png').read_bytes()).digest();checks.append('actual_protected_photo_before_rejection')
 result=request(admin,'admin/registration-intake/basic-decision',dict(intake_id=case['intake_id'],revision=1,request_id=secrets.token_hex(16),decision='reject',reason='FICTIONAL ACCEPTANCE: manual document and face-photo review rejected this synthetic test application.',resident_id=None,identity_document_reviewed=False,residency_verified=False,masterlist_match_confirmed=False,manual_photo_reviewed=False));assert result['registration_status']=='rejected'and result['biometric_verification_performed']is False
 resident=h.Client();resident.bootstrap();request(resident,'login',dict(email=case['email'],password=case['password']),403);request(resident,'me',status=401)
 env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','AWS_','EAS_'))};env.update(OROCONNECT_UNIFIED_CONFIG=str(root/'configuration.json'),OROCONNECT_PHOTO_RETENTION_LOCAL_TEST='1')
 p=subprocess.run([str(flags.PHP),*flags.phpflags(root),str(T/'test-photo-retention-local.php')],env=env,capture_output=True,timeout=35)
 (d/'RETENTION.PRIVATE.log').write_bytes(p.stdout+p.stderr);assert p.returncode==0,'PHOTO_RETENTION_STOP_PRESERVE';retention=json.loads(p.stdout)
 receipt=dict(status='ACTUAL_PHOTO_REJECTION_AND_RETENTION_PASS',http_checks=checks,retention=retention,actual_admin_browser='NOT_ACCEPTED_PROTOCOL_TIMEOUT_BEFORE_MUTATION',genuine_gmail_repeated=False,native_android_tested=False,production_changed=False,sms_sent=0)
 out.write_text(json.dumps(receipt,indent=2));(B/'docs/verification/manual-photo-rejection-retention-20261211-r1.json').write_text(json.dumps(receipt,indent=2)+'\n');print(json.dumps(dict(status=receipt['status'],http_checks=len(checks),retention_checks=len(retention['checks']),production_changed=False,native_android_tested=False,sms_sent=0)))
except Exception as e:
 code=str(e)if str(e).isupper()and' 'not in str(e)else type(e).__name__
 out.write_text(json.dumps(dict(status='STOP_PRESERVE_NO_RETRY',http_checks=checks,safe_stop=code,production_changed=False),indent=2));print(json.dumps(dict(status='STOP_PRESERVE_NO_RETRY',safe_stop=code,http_checks=len(checks),production_changed=False)));raise SystemExit(1)
