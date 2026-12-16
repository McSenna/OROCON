"""Retest confirmed review_metadata/intake_metadata mismatch on same NEW fixture.
Preserve prior failed reservation/journal; no new registration, OTP or decision.
"""
from pathlib import Path
import importlib.util,json,os,subprocess
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent;V=B/'docs/verification'
def load(name,p):
 s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
r1=json.loads((V/'basic-retention-http-20261211-r1.json').read_bytes());r2=json.loads((V/'basic-retention-http-20261211-r2.json').read_bytes())
assert r1['passed_checks'][-1]=='real_manual_rejection_persisted'and r2['status']=='STOP_PRESERVE_AFFECTED_CONTINUATION'
access=load('private_local_access',B/'tools/local-development/local-test-access.py');root,accounts,state=access.context();d=root/r1['private_attempt_directory']
with(d/'CATEGORY-CORRECTION-ATTEMPT.json').open('x')as f:json.dump({'defect':'DB triggers require intake_metadata; existing worker reserved review_metadata','reconciliation':'exact newly rejected fixture only; verify original fields and preserve old reservations','automatic_retry':False},f)
launch=load('service_flags',B/'tools/local-development/launch.py');env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','AWS_','EAS_'))}
env.update(OROCONNECT_UNIFIED_CONFIG=str(root/'configuration.json'),OROCONNECT_ENV='testing',OROCONNECT_BASIC_RETENTION_TEST='1',OROCONNECT_BASIC_RETENTION_TEST_RUN=d.name.removeprefix('basic-retention-'),OROCONNECT_BASIC_RETENTION_CANONICAL_RECONCILIATION='1')
p=subprocess.run([str(launch.PHP),*launch.phpflags(root),'-d','zend.exception_ignore_args=1',str(T/'test-basic-retention-case.php')],env=env,cwd=B,capture_output=True,text=True,timeout=35)
(d/'PHP-CATEGORY-CORRECTION.PRIVATE.log').write_text(p.stdout+p.stderr)
try:result=json.loads(p.stdout)if p.returncode==0 else None
except ValueError:result=None
out={'status':'AFFECTED_BASIC_REGISTRATION_MARIADB_RETENTION_PASS'if result and result.get('status')=='NEW_FICTIONAL_MARIADB_RETENTION_PASS'else'STOP_PRESERVE_CATEGORY_CORRECTION','exit_code':p.returncode,'http_checks_passed_before_new_retention_step':len(r1['passed_checks']),'retention':result,'earlier_failures_preserved':True,'new_registrations_in_reconciliation':0,'genuine_emails_sent':0,'sms_sent':0,'native_android_tested':False,'existing_accepted_cases_modified':False,'production_changed':False,'automatic_retry':False}
(V/'basic-retention-http-20261211-r3.json').write_text(json.dumps(out,indent=2)+'\n');print(json.dumps(out));raise SystemExit(0 if result else 1)
