"""Affected PHP checks with database/network/provider functions unavailable."""
from pathlib import Path
import hashlib,json,os,subprocess
B=Path(__file__).resolve().parents[2];out=B/'docs/verification/manual-photo-backend-regression-20261211-r1';assert not out.exists(),'PRESERVE_REGRESSION_RECEIPT';out.mkdir()
base=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext',*sum((['-d','extension='+v]for v in ['openssl','mbstring','fileinfo','gd']),[]),'-d','memory_limit=128M','-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0','-d','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,exec,shell_exec,system,passthru,popen,proc_open']
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','EAS_','AWS_'))}
tests=['RegistrationManualPhotoPolicyTest.php','BasicRegistrationProductionPolicyTest.php','BasicRegistrationRetentionWorkerTest.php','RegistrationRetentionWorkerTest.php','RegistrationRecoveryBoundaryTest.php','RegistrationRecoveryWorkflowTest.php']
rows=[]
for name in tests:
 p=subprocess.run(base+[str(B/'backend/tests'/name)],capture_output=True,env=env,cwd=B,timeout=35);(out/(name+'.log')).write_bytes(p.stdout+p.stderr)
 receipt=[]
 for line in p.stdout.splitlines():
  try:receipt.append(json.loads(line))
  except ValueError:pass
 rows.append(dict(test=name,exit_code=p.returncode,receipts=receipt))
 if p.returncode:break
changed=['backend/services/RegistrationManualPhotoPolicy.php','backend/services/RegistrationManualPhoto.php','backend/services/RegistrationIntakeReviewService.php','backend/services/RegistrationIntakeSubmissionService.php','backend/services/RegistrationIntakeJson.php','backend/services/BasicRegistrationManualReview.php','backend/services/BasicRegistrationProductionPolicy.php','backend/services/RegistrationRetention.php','backend/services/BasicRegistrationRetentionWorker.php','backend/integration/router.php']
syntax=[]
for name in changed:
 p=subprocess.run(base+['-l',str(B/name)],capture_output=True,env=env,timeout=10);syntax.append(dict(path=name,exit_code=p.returncode))
result=dict(status='PASS'if len(rows)==len(tests)and all(v['exit_code']==0 for v in rows+syntax)else'STOP_PRESERVE',tests=rows,syntax=syntax,source_sha256={p:hashlib.sha256((B/p).read_bytes()).hexdigest()for p in changed},production_changed=False,native_android_tested=False,genuine_gmail_repeated=False,sms_sent=0)
(out/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(dict(status=result['status'],suite_exit_codes=[v['exit_code']for v in rows],syntax_checks=len(syntax),production_changed=False)));raise SystemExit(0 if result['status']=='PASS'else 1)
