"""Exact reviewed PHP in an unprivileged temporary VPS test directory.
No production configuration/database/services, HTTP listener, mail or SMS.
"""
from pathlib import Path
import base64,hashlib,io,json,subprocess,tarfile,zlib
B=Path(__file__).resolve().parents[2];W=B/'releases/official-coordinated-deployment-20261211-r6'
O=B/'docs/verification/v17-native-linux-components-20261211-r1.json';P=B/'.build-private/v17-native-linux-components-r1'
assert not O.exists()and not P.exists(),'PRESERVE_NATIVE_LINUX_ATTEMPT';P.mkdir(parents=True)
sha=lambda raw:hashlib.sha256(raw).hexdigest()
assert sha((W/'REVIEW-SHA256SUMS.txt').read_bytes())=='53016819bf931e9121064967537f1b045f9a3a73b198e50642ec7ebe1e316e6c'
inputs={}
for row in json.loads((W/'PAYLOAD-INVENTORY.json').read_bytes())['inventory']:
 name=row['path']
 if name.startswith('backend/')and'/vendor/'not in name and name.endswith('.php'):
  raw=(W/'payload'/name).read_bytes();assert sha(raw)==row['sha256'];inputs[name]=raw
tests=['RegistrationManualPhotoPolicyTest.php','BasicRegistrationProductionPolicyTest.php','BasicRegistrationRetentionWorkerTest.php','RegistrationRetentionWorkerTest.php','RegistrationRecoveryBoundaryTest.php','RegistrationRecoveryWorkflowTest.php']
for name in tests:inputs['backend/tests/'+name]=(B/'backend/tests'/name).read_bytes()
stream=io.BytesIO()
with tarfile.open(fileobj=stream,mode='w',format=tarfile.USTAR_FORMAT)as archive:
 for name,raw in sorted(inputs.items()):
  info=tarfile.TarInfo(name);info.size=len(raw);info.mode=0o600;info.uid=info.gid=info.mtime=0;archive.addfile(info,io.BytesIO(raw))
raw=stream.getvalue();assert len(raw)<=4*1024**2
inventory={name:sha(value)for name,value in inputs.items()}
remote=r'''
from pathlib import Path,PurePosixPath
import base64,hashlib,io,json,os,subprocess,tarfile,tempfile,zlib
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_UNPRIVILEGED_HOST_REQUIRED'
expected=json.loads(INVENTORY);raw=zlib.decompress(base64.b64decode(PAYLOAD));assert len(raw)<=4194304 and hashlib.sha256(raw).hexdigest()==ARCHIVE_SHA
root=Path(tempfile.mkdtemp(prefix='oroconnect-native-photo-',dir='/home/oroconnect'));os.chmod(root,0o700);(root/'scratch').mkdir(mode=0o700)
with tarfile.open(fileobj=io.BytesIO(raw))as archive:
 members=archive.getmembers();assert len(members)==len(expected)
 for member in members:
  rel=PurePosixPath(member.name);assert member.isfile()and not rel.is_absolute()and'..'not in rel.parts and member.name in expected and not member.issym()and not member.islnk()
  body=archive.extractfile(member).read();assert hashlib.sha256(body).hexdigest()==expected[member.name]
  target=root/member.name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(body);os.chmod(target,0o600)
php=['/usr/bin/php','-n','-d','extension=mbstring','-d','extension=fileinfo','-d','extension=gd','-d','memory_limit=128M','-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0','-d','sys_temp_dir='+str(root/'scratch'),'-d','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,exec,shell_exec,system,passthru,popen,proc_open']
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_','EAS_','VITE_'))}
rows=[]
for name in TESTS:
 p=subprocess.run(php+[str(root/'backend/tests'/name)],cwd=root,env=env,capture_output=True,timeout=15)
 (root/(name+'.log')).write_bytes(p.stdout+p.stderr);receipts=[]
 for line in p.stdout.splitlines():
  try:receipts.append(json.loads(line))
  except ValueError:pass
 rows.append(dict(test=name,exit_code=p.returncode,receipts=receipts))
 if p.returncode:break
version=subprocess.run(['/usr/bin/php','-n','-r','echo PHP_VERSION;'],capture_output=True,text=True,timeout=3,env=env,check=True).stdout
result=dict(status='NATIVE_LINUX_COMPONENTS_PASS'if len(rows)==len(TESTS)and all(r['exit_code']==0 for r in rows)else'NATIVE_LINUX_COMPONENTS_STOP_PRESERVE',tests=rows,php_version=version,source_files=len(expected),database_connections=0,production_configuration_read=False,production_services_changed=False,apache_http_tested=False,native_android_tested=False,genuine_emails_sent=0,sms_sent=0,production_changed=False,preserved_private_test_directory=str(root))
(root/'RESULT.json').write_text(json.dumps(result,indent=2)+chr(10));print(json.dumps(result));raise SystemExit(0 if result['status']=='NATIVE_LINUX_COMPONENTS_PASS'else 1)
'''
header='INVENTORY='+repr(json.dumps(inventory))+'\nPAYLOAD='+repr(base64.b64encode(zlib.compress(raw,9)).decode())+'\nARCHIVE_SHA='+repr(sha(raw))+'\nTESTS='+repr(tests)+'\n'
program=header+remote
compile(program,'<closed-native-linux-components>','exec')
(P/'SOURCE-INVENTORY.json').write_text(json.dumps(inventory,indent=2)+'\n')
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout --foreground 120s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=135,creationflags=subprocess.CREATE_NO_WINDOW)
(P/'SSH.PRIVATE.log').write_bytes(p.stdout+p.stderr)
try:result=json.loads(p.stdout);private=result.pop('preserved_private_test_directory',None);(P/'REMOTE-TEST-DIRECTORY.PRIVATE.json').write_text(json.dumps(dict(directory=private)))
except ValueError:result=dict(status='NATIVE_LINUX_TRANSPORT_STOP_PRESERVE',exit_code=p.returncode,production_changed=False,automatic_retry=False)
result['reviewed_backend_manifest_sha256']='53016819bf931e9121064967537f1b045f9a3a73b198e50642ec7ebe1e316e6c';result['archive_sha256']=sha(raw)
O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n');print(json.dumps({k:v for k,v in result.items()if k!='tests'}));raise SystemExit(0 if p.returncode==0 and result['status']=='NATIVE_LINUX_COMPONENTS_PASS'else 1)
