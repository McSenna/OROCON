"""Affected inert PHP scope/SQLite checks only; no external runtime or data."""
from pathlib import Path
import hashlib,json,os,subprocess
B=Path(__file__).resolve().parents[2];O=B/'docs/verification/basic-staff-scope-correction-20261211-r1'
assert not O.exists(),'PRESERVE_SCOPE_CORRECTION_CHECK'
O.mkdir();env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','AWS_','EAS_'))}
base=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','extension=pdo_sqlite','-d','memory_limit=128M','-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0','-d','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,exec,shell_exec,system,passthru,popen,proc_open']
tests=['BasicStaffCompatibilityScopeTest.php','BasicRegistrationProductionPolicyTest.php','OfficialStaffCompatibilityTest.php','AppointmentPreservedStaffTest.php','BasicRegistrationRoutingTest.php']
rows=[]
for name in tests:
 p=subprocess.run(base+[str(B/'backend/tests'/name)],env=env,capture_output=True,text=True,timeout=25)
 (O/(name+'.log')).write_text(p.stdout+p.stderr,encoding='utf-8')
 receipts=[]
 for line in p.stdout.splitlines():
  try:v=json.loads(line)
  except ValueError:continue
  if isinstance(v,dict):receipts.append(v)
 rows.append({'test':name,'exit_code':p.returncode,'receipts':receipts})
 if p.returncode:break
names=['backend/services/OfficialStaffCompatibility.php','backend/services/BasicRegistrationProductionPolicy.php','backend/tests/BasicStaffCompatibilityScopeTest.php','backend/tests/BasicRegistrationProductionPolicyTest.php']
r={'status':'PASS'if len(rows)==len(tests)and all(v['exit_code']==0 for v in rows)else'STOP_PRESERVE','tests':rows,'source_sha256':{n:hashlib.sha256((B/n).read_bytes()).hexdigest()for n in names},
 'reproduction':'docs/verification/basic-preserved-staff-reproduction-20261211.log','defect':'Switching an admitted core release to basic scope discarded the existing exact preserved-staff compatibility mapping.',
 'correction':'Support basic scope only with the same complete private release verification and the existing exact staff mapping; reject expanded mappings.',
 'reviewer_permissions_granted':False,'resident_verification_bypassed':False,'production_connections':0,'provider_calls':0,'account_status_rewrites':0,'native_private_admission_tested':False,'production_changed':False}
(O/'RESULT.json').write_text(json.dumps(r,indent=2)+'\n',encoding='utf-8');print(json.dumps(r));raise SystemExit(0 if r['status']=='PASS'else 1)
