"""Affected scheduled-mail checks, all provider/network ports inert."""
from pathlib import Path
import hashlib,json,os,subprocess
B=Path(__file__).resolve().parents[2]
O=B/'docs/verification/basic-scheduled-mail-regression-20261211-r1'
assert not O.exists(),'PRESERVE_TEST_ATTEMPT'
O.mkdir()
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','EAS_','AWS_'))}
base=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','extension=openssl',
      '-d','memory_limit=128M','-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0',
      '-d','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,exec,shell_exec,system,passthru,popen,proc_open']
names=['ScheduledEmailRuntimePolicyTest.php','ScheduledGmailTransportTest.php','ScheduledEmailOperationsTest.php','ScheduledEmailHttpTest.php']
rows=[]
for name in names:
    command=base+(['-d','extension=pdo_sqlite']if name in ['ScheduledEmailOperationsTest.php','ScheduledEmailHttpTest.php']else[])+[str(B/'backend/tests'/name)]
    run=subprocess.run(command,env=env,capture_output=True,timeout=45)
    (O/(name+'.log')).write_bytes(run.stdout+run.stderr)
    receipts=[]
    for line in run.stdout.decode('utf-8',errors='replace').splitlines():
        try:value=json.loads(line)
        except ValueError:continue
        if isinstance(value,dict):receipts.append(value)
    rows.append({'test':name,'exit_code':run.returncode,'receipts':receipts})
    if run.returncode:break
sources=['backend/services/scheduled/'+n for n in ['ScheduledEmailRuntime.php','ScheduledEmailWorker.php','ScheduledEmailQueue.php','ScheduledGmailTransport.php','ScheduledEmailHttp.php']]
result={'status':'PASS'if len(rows)==len(names)and all(r['exit_code']==0 for r in rows)else'STOP_PRESERVE',
        'tests':rows,'source_sha256':{n:hashlib.sha256((B/n).read_bytes()).hexdigest()for n in sources},
        'scope':'Basic manual registration and independently authorized scheduled email coexist',
        'real_provider_calls':0,'production_database_connections':0,'worker_started':False,'production_changed':False}
(O/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
print(json.dumps(result));raise SystemExit(0 if result['status']=='PASS'else 1)
