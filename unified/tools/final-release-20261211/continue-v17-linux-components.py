"""Continue only four uncompleted native suites after verified missing base PDO."""
from pathlib import Path
import hashlib,json,subprocess
B=Path(__file__).resolve().parents[2];P=B/'.build-private/v17-native-linux-components-r1';O=B/'docs/verification/v17-native-linux-components-20261211-r2.json'
assert not O.exists(),'PRESERVE_NATIVE_CONTINUATION'
prior=json.loads((B/'docs/verification/v17-native-linux-components-20261211-r1.json').read_bytes());assert prior['status']=='NATIVE_LINUX_COMPONENTS_STOP_PRESERVE'and[case['exit_code']for case in prior['tests']]==[0,0,255]
root=json.loads((P/'REMOTE-TEST-DIRECTORY.PRIVATE.json').read_bytes())['directory'];assert root=='/home/oroconnect/oroconnect-native-photo-pnde7l3d'
remote=r'''
from pathlib import Path
import hashlib,json,os,subprocess
root=Path(ROOT);assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834'and root.resolve()==root and root.stat().st_uid==1000
assert not(root/'RESULT-r2.json').exists(),'PRESERVE_NATIVE_CONTINUATION'
old=json.loads((root/'RESULT.json').read_bytes());assert old['status']=='NATIVE_LINUX_COMPONENTS_STOP_PRESERVE'and[case['exit_code']for case in old['tests']]==[0,0,255]
assert 'Class "PDO" not found'in(root/'BasicRegistrationRetentionWorkerTest.php.log').read_text()
for name,pin in json.loads(INVENTORY).items():assert hashlib.sha256((root/name).read_bytes()).hexdigest()==pin,'EXACT_SOURCE_CHANGED'
php=['/usr/bin/php','-n','-d','extension=pdo','-d','extension=mbstring','-d','extension=fileinfo','-d','extension=gd','-d','memory_limit=128M','-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0','-d','sys_temp_dir='+str(root/'scratch'),'-d','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,exec,shell_exec,system,passthru,popen,proc_open']
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_','EAS_','VITE_'))}
probe=subprocess.run(php+['-r',"if(!class_exists('PDO')||extension_loaded('pdo_mysql'))exit(78);echo 'BASE_PDO_ONLY_NO_DATABASE_DRIVER';"],env=env,capture_output=True,timeout=5,check=True)
assert probe.stdout==b'BASE_PDO_ONLY_NO_DATABASE_DRIVER'
rows=old['tests'][:2]
for name in['BasicRegistrationRetentionWorkerTest.php','RegistrationRetentionWorkerTest.php','RegistrationRecoveryBoundaryTest.php','RegistrationRecoveryWorkflowTest.php']:
 p=subprocess.run(php+[str(root/'backend/tests'/name)],cwd=root,env=env,capture_output=True,timeout=20)
 (root/(name+'-r2.log')).write_bytes(p.stdout+p.stderr);receipts=[]
 for line in p.stdout.splitlines():
  try:receipts.append(json.loads(line))
  except ValueError:pass
 rows.append(dict(test=name,exit_code=p.returncode,receipts=receipts))
 if p.returncode:break
result=dict(status='NATIVE_LINUX_COMPONENTS_PASS'if len(rows)==6 and all(case['exit_code']==0 for case in rows)else'NATIVE_LINUX_COMPONENTS_STOP_PRESERVE',tests=rows,php_version=old['php_version'],source_files=len(json.loads(INVENTORY)),previous_stop_preserved=True,previous_passed_suites_repeated=0,completed_remaining_suites=len(rows)-2,base_pdo_loaded=True,database_driver_loaded=False,database_connections=0,production_configuration_read=False,production_services_changed=False,apache_http_tested=False,native_android_tested=False,genuine_emails_sent=0,sms_sent=0,production_changed=False)
(root/'RESULT-r2.json').write_text(json.dumps(result,indent=2)+chr(10));print(json.dumps(result));raise SystemExit(0 if result['status']=='NATIVE_LINUX_COMPONENTS_PASS'else 1)
'''
program='ROOT='+repr(root)+'\nINVENTORY='+repr((P/'SOURCE-INVENTORY.json').read_text())+'\n'+remote;compile(program,'<native-pdo-continuation>','exec')
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout --foreground 100s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=115,creationflags=subprocess.CREATE_NO_WINDOW);(P/'SSH-r2.PRIVATE.log').write_bytes(p.stdout+p.stderr)
try:result=json.loads(p.stdout)
except ValueError:result=dict(status='NATIVE_LINUX_CONTINUATION_TRANSPORT_STOP',exit_code=p.returncode,production_changed=False)
result['reviewed_backend_manifest_sha256']=prior['reviewed_backend_manifest_sha256'];O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n');print(json.dumps({k:v for k,v in result.items()if k!='tests'}));raise SystemExit(0 if p.returncode==0 and result['status']=='NATIVE_LINUX_COMPONENTS_PASS'else 1)
