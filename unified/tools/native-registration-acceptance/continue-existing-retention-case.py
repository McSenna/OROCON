"""One affected continuation after confirmed pre-erasure test-bootstrap failure.
No new registration, OCR, OTP, admin login, decision or service transaction.
"""
from pathlib import Path
import importlib.util,json,os,subprocess
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent
def load(name,p):
 s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
v=B/'docs/verification';prior=json.loads((v/'basic-retention-http-20261211-r1.json').read_bytes())
assert prior['status']=='STOP_PRESERVE_AFFECTED_HTTP_ATTEMPT'and prior['passed_checks'][-1]=='real_manual_rejection_persisted','CONFIRMED_PRE_RETENTION_STOP_REQUIRED'
access=load('private_local',B/'tools/local-development/local-test-access.py');root,accounts,state=access.context()
d=root/prior['private_attempt_directory'];assert not(d/'journal').exists(),'PRESERVE_PARTIAL_RETENTION_NO_CONTINUATION'
with(d/'CONTINUATION-ATTEMPT.json').open('x')as f:json.dump({'reason':'missing CLI unified-storage bootstrap corrected before any retention erasure','new_registrations':0,'real_email_sms':0},f)
launch=load('local_flags',B/'tools/local-development/launch.py');env={k:x for k,x in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','AWS_','EAS_'))}
env.update(OROCONNECT_UNIFIED_CONFIG=str(root/'configuration.json'),OROCONNECT_ENV='testing',OROCONNECT_BASIC_RETENTION_TEST='1',OROCONNECT_BASIC_RETENTION_TEST_RUN=d.name.removeprefix('basic-retention-'))
p=subprocess.run([str(launch.PHP),*launch.phpflags(root),'-d','zend.exception_ignore_args=1',str(T/'test-basic-retention-case.php')],env=env,cwd=B,capture_output=True,text=True,timeout=35)
(d/'PHP-CONTINUATION.PRIVATE.log').write_text(p.stdout+p.stderr)
try:result=json.loads(p.stdout)if p.returncode==0 else None
except ValueError:result=None
out={'status':'AFFECTED_BASIC_MARIADB_RETENTION_PASS'if result and result.get('status')=='NEW_FICTIONAL_MARIADB_RETENTION_PASS'else'STOP_PRESERVE_AFFECTED_CONTINUATION','exit_code':p.returncode,'existing_http_evidence':'docs/verification/basic-retention-http-20261211-r1.json','retention':result,'prior_stop_preserved':True,'new_registrations_in_continuation':0,'smtp_or_sms_sent':0,'native_android_tested':False,'production_changed':False,'automatic_retry':False}
(v/'basic-retention-http-20261211-r2.json').write_text(json.dumps(out,indent=2)+'\n');print(json.dumps(out));raise SystemExit(0 if result else 1)
