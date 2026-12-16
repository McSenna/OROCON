"""Affected retention/recovery regressions only. No production/provider access."""
from pathlib import Path
import hashlib,json,os,subprocess
B=Path(__file__).resolve().parents[2];O=B/'docs/verification/basic-retention-correction-20261211-r1'
assert not O.exists(),'PRESERVE_AFFECTED_REGRESSION_RESULT';O.mkdir()
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','AWS_','EAS_'))}
base=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext',*sum((['-d','extension='+v]for v in ['mbstring','openssl','fileinfo','gd']),[]),'-d','memory_limit=128M','-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0','-d','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,exec,shell_exec,system,passthru,popen,proc_open']
names=['BasicRegistrationRetentionWorkerTest.php','BasicRegistrationRecoveryPreflightTest.php','RegistrationRetentionWorkerTest.php','RegistrationRecoveryBoundaryTest.php','RegistrationRecoveryWorkflowTest.php','BasicRegistrationProductionPolicyTest.php','NativeRegistrationContextTest.php']
rows=[]
for name in names:
 p=subprocess.run(base+[str(B/'backend/tests'/name)],env=env,cwd=B,capture_output=True,text=True,timeout=30)
 (O/(name+'.log')).write_text(p.stdout+p.stderr)
 receipt=[]
 for line in p.stdout.splitlines():
  try:v=json.loads(line)
  except ValueError:continue
  if isinstance(v,dict):receipt.append(v)
 rows.append(dict(test=name,exit_code=p.returncode,receipts=receipt))
 if p.returncode:break
changed=['backend/services/BasicRegistrationProductionRuntime.php','backend/services/RegistrationRetention.php','backend/services/RegistrationIntakeMetadataAsset.php','backend/services/RegistrationRetentionWorker.php','backend/services/BasicRegistrationRetentionWorker.php','backend/jobs/basic-registration-retention.php']
syntax=[]
for name in changed:
 p=subprocess.run(base+['-l',str(B/name)],env=env,capture_output=True,text=True,timeout=10);syntax.append(dict(path=name,exit_code=p.returncode));(O/(Path(name).name+'.syntax.log')).write_text(p.stdout+p.stderr)
actual=json.loads((B/'docs/verification/basic-retention-http-20261211-r5.json').read_bytes())
result={'status':'PASS'if len(rows)==len(names)and all(r['exit_code']==0 for r in rows+syntax)and actual['status']=='ACTUAL_BASIC_REGISTRATION_RETENTION_AFFECTED_ACCEPTANCE_PASS'else'STOP_PRESERVE','tests':rows,'syntax':syntax,'source_sha256':{p:hashlib.sha256((B/p).read_bytes()).hexdigest()for p in changed},'actual_mariadb_acceptance':'docs/verification/basic-retention-http-20261211-r5.json','actual_http_checks':len(actual['http_checks']),'actual_persistence_checks':len(actual['retention_readonly']['checks']),'native_android_tested':False,'genuine_gmail_retested':False,'old_accepted_cases_changed':False,'production_changed':False,'sms_sent':0}
(O/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps({k:v for k,v in result.items()if k not in['tests','source_sha256','syntax']}|{'suites_completed':len(rows),'suite_exit_codes':[r['exit_code']for r in rows]}));raise SystemExit(0 if result['status']=='PASS'else 1)
