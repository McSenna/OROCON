"""Inspected inert identity/security suites; no PDO driver or provider access."""
from pathlib import Path
import hashlib,json,subprocess
B=Path(__file__).resolve().parents[1]
O=B/'docs/verification/local-baseline-20261209/identity-boundaries'
assert not O.exists(),'PRESERVE_PREVIOUS_RESULTS'
O.mkdir()
cases=['RegistrationKycFoundationTest.php','RegistrationOtpAcknowledgementTest.php',
 'RegistrationApprovalSyntheticTest.php','RegistrationIntakePersistenceDataTest.php',
 'PasswordRecoveryPolicyTest.php','OcrRuntimeContractTest.php','SessionRevocationFailureTest.php']
results=[]
for name in cases:
 file=B/'backend/tests'/name
 run=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext',
  '-d','extension=mbstring','-d','extension=openssl','-d','zend.exception_ignore_args=1',str(file)],
  capture_output=True,text=True,timeout=40)
 (O/(name+'.log')).write_text(run.stdout+run.stderr,encoding='utf-8')
 result={'test':name,'exit_code':run.returncode,'status':'PASS'if run.returncode==0 else'FAIL',
  'source_sha256':hashlib.sha256(file.read_bytes()).hexdigest()}
 results.append(result);print(json.dumps(result),flush=True)
report={'status':'PASS'if all(r['exit_code']==0 for r in results)else'FAIL','suites':results,
 'scope':'INERT_IDENTITY_METADATA_AUTHORIZATION_AND_CONTROLLER_BOUNDARIES',
 'database_drivers_enabled':[],'biometric_engines_executed':False,'real_images_processed':False,
 'email_sent':0,'production_connections':0,'http_or_device_acceptance':False}
(O/'RESULT.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
raise SystemExit(0 if report['status']=='PASS'else 1)
