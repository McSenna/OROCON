"""Read-only verification after successful erasure hit an incorrect test assertion."""
from pathlib import Path
import importlib.util,json,os,subprocess,sys
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent;V=B/'docs/verification'
def load(name,p):
 s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
corrected=sys.argv[1:]==['--corrected-readonly-r5'];assert sys.argv[1:]in[[],['--corrected-readonly-r5']]
if corrected:assert json.loads((V/'basic-retention-http-20261211-r4.json').read_bytes())['status']=='STOP_PRESERVE_READONLY_RESULT'
out=V/('basic-retention-http-20261211-r5.json'if corrected else'basic-retention-http-20261211-r4.json');assert not out.exists(),'PRESERVE_READONLY_RESULT'
r1=json.loads((V/'basic-retention-http-20261211-r1.json').read_bytes());access=load('private_access',B/'tools/local-development/local-test-access.py');root,accounts,state=access.context();d=root/r1['private_attempt_directory']
with(d/('FINAL-READONLY-CORRECTED-ATTEMPT.json'if corrected else'FINAL-READONLY-ATTEMPT.json')).open('x')as f:f.write('{"database_writes":0,"new_registration_or_decision":false}\n')
launch=load('local_flags',B/'tools/local-development/launch.py');env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','AWS_','EAS_'))}
env.update(OROCONNECT_UNIFIED_CONFIG=str(root/'configuration.json'),OROCONNECT_ENV='testing',OROCONNECT_BASIC_RETENTION_TEST='1',OROCONNECT_BASIC_RETENTION_TEST_RUN=d.name.removeprefix('basic-retention-'))
p=subprocess.run([str(launch.PHP),*launch.phpflags(root),'-d','zend.exception_ignore_args=1',str(T/'verify-retention-result-readonly.php')],env=env,cwd=B,capture_output=True,text=True,timeout=20)
(d/('FINAL-READONLY-CORRECTED.PRIVATE.log'if corrected else'FINAL-READONLY.PRIVATE.log')).write_text(p.stdout+p.stderr)
try:result=json.loads(p.stdout)if p.returncode==0 else None
except ValueError:result=None
v={'status':'ACTUAL_BASIC_REGISTRATION_RETENTION_AFFECTED_ACCEPTANCE_PASS'if result and result.get('status')=='ACTUAL_BASIC_RETENTION_READONLY_ACCEPTANCE_PASS'else'STOP_PRESERVE_READONLY_RESULT','http_checks':r1['passed_checks'],'retention_readonly':result,'earlier_stops_preserved':True,'test_assertion_correction':'asset_absence_verified/metadata_tombstone are the response fields; source_file_absent is persisted in the deletion audit. No erasure replay.', 'new_fictional_registrations_total':1,'new_manual_rejections_total':1,'existing_accepted_cases_modified':False,'genuine_gmail_tested':False,'native_android_tested':False,'production_changed':False}
out.write_text(json.dumps(v,indent=2)+'\n');print(json.dumps(v));raise SystemExit(0 if result else 1)
