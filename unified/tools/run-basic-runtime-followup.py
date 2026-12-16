"""No-driver/no-network basic adapter boundary and affected legacy checks."""
from pathlib import Path
import hashlib,json,os,subprocess,sys
B=Path(__file__).resolve().parents[1];O=B/'docs/verification/basic-production-adapter-20261211-r1';O.mkdir(exist_ok=False)
base=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','display_errors=1','-d','allow_url_fopen=0','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec,exec,shell_exec,system,passthru,popen,proc_open']
env={k:v for k,v in os.environ.items() if not k.startswith(('OROCONNECT_','AWS_','EXPO_','EAS_'))}
cases=[('BasicRegistrationProductionRuntimeTest',[]),('BasicRegistrationMailQuotaTest',[]),('RegistrationIntakeETest',[]),('RegistrationIntakeEmailVerificationTest',['pdo_sqlite']),('BasicRegistrationPolicyTest',[])];rows=[]
for name,ext in cases:
 command=base+sum((['-d','extension='+value] for value in ext),[])+[str(B/'backend/tests'/(name+'.php'))]
 run=subprocess.run(command,cwd=B,env=env,capture_output=True,text=True,timeout=60,creationflags=subprocess.CREATE_NO_WINDOW)
 (O/(name+'.log')).write_text(run.stdout+run.stderr,encoding='utf-8');receipt=None
 for line in run.stdout.splitlines():
  try:v=json.loads(line)
  except ValueError:continue
  if isinstance(v,dict):receipt=v
 row={'test':name,'exit_code':run.returncode,'receipt':receipt};rows.append(row);print(json.dumps(row),flush=True)
 if run.returncode!=0:break
names=['backend/services/BasicRegistrationProductionRuntime.php','backend/services/BasicRegistrationMailQuota.php','backend/services/RegistrationIntakeSubmissionAuthorization.php','backend/services/RegistrationIntakeSubmissionService.php','backend/tests/BasicRegistrationProductionRuntimeTest.php','backend/tests/BasicRegistrationMailQuotaTest.php']
result={'status':'PASS' if len(rows)==len(cases) and all(r['exit_code']==0 for r in rows) else 'FAIL_PRESERVE','tests':rows,'source_sha256':{name:hashlib.sha256((B/name).read_bytes()).hexdigest() for name in names},'production_adapter_dispatcher_wired':False,'production_adapter_end_to_end_tested':False,'real_email_sent':0,'production_changed':False}
(O/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n');raise SystemExit(0 if result['status']=='PASS' else 1)
