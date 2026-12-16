"""Add only reviewed Composer/mail autoload files missing from the test harness."""
from pathlib import Path
import ast,base64,hashlib,json,subprocess
B=Path(__file__).resolve().parents[2];W=B/'releases/official-coordinated-deployment-20261211-r6';P=B/'.build-private/v17-native-linux-components-r1';O=B/'docs/verification/v17-native-linux-components-20261211-r3.json'
assert not O.exists(),'PRESERVE_AUTOLOAD_CONTINUATION'
prior=json.loads((B/'docs/verification/v17-native-linux-components-20261211-r2.json').read_bytes());assert prior['status']=='NATIVE_LINUX_COMPONENTS_STOP_PRESERVE'and[case['exit_code']for case in prior['tests']]==[0,0,255]
root=json.loads((P/'REMOTE-TEST-DIRECTORY.PRIVATE.json').read_bytes())['directory'];assert root=='/home/oroconnect/oroconnect-native-photo-pnde7l3d'
inventory=json.loads((P/'SOURCE-INVENTORY.json').read_bytes());addon={}
for row in json.loads((W/'PAYLOAD-INVENTORY.json').read_bytes())['inventory']:
 name=row['path']
 if name=='backend/vendor/autoload.php'or name.startswith(('backend/vendor/composer/','backend/vendor/phpmailer/phpmailer/src/')):
  raw=(W/'payload'/name).read_bytes();assert hashlib.sha256(raw).hexdigest()==row['sha256']and name not in inventory
  addon[name]=base64.b64encode(raw).decode();inventory[name]=row['sha256']
tree=ast.parse((Path(__file__).with_name('continue-v17-linux-components.py')).read_text());remote=next(n.value.value for n in tree.body if isinstance(n,ast.Assign)and any(isinstance(t,ast.Name)and t.id=='remote'for t in n.targets))
remote=remote.replace('RESULT-r2.json','RESULT-r3.json').replace("name+'-r2.log'","name+'-r3.log'")
anchor="for name,pin in json.loads(INVENTORY).items():"
assert remote.count(anchor)==1
added=r'''
assert json.loads((root/'RESULT-r2.json').read_bytes())['status']=='NATIVE_LINUX_COMPONENTS_STOP_PRESERVE'
assert '../vendor/autoload.php'in(root/'BasicRegistrationRetentionWorkerTest.php-r2.log').read_text()
import base64
for name,encoded in json.loads(ADDON).items():
 assert name.startswith(('backend/vendor/composer/','backend/vendor/phpmailer/phpmailer/src/'))or name=='backend/vendor/autoload.php'
 target=root/name;assert not target.exists()and target.resolve().is_relative_to(root)
 body=base64.b64decode(encoded);assert hashlib.sha256(body).hexdigest()==json.loads(INVENTORY)[name]
 target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(body);os.chmod(target,0o600)
'''
remote=remote.replace(anchor,added+'\n'+anchor)
program='ROOT='+repr(root)+'\nINVENTORY='+repr(json.dumps(inventory))+'\nADDON='+repr(json.dumps(addon))+'\n'+remote;compile(program,'<reviewed-autoload-continuation>','exec')
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout --foreground 100s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=115,creationflags=subprocess.CREATE_NO_WINDOW);(P/'SSH-r3.PRIVATE.log').write_bytes(p.stdout+p.stderr)
try:result=json.loads(p.stdout)
except ValueError:result=dict(status='NATIVE_LINUX_AUTOLOAD_TRANSPORT_STOP',exit_code=p.returncode,production_changed=False)
result.update(reviewed_backend_manifest_sha256=prior['reviewed_backend_manifest_sha256'],reviewed_autoload_files_added=len(addon),new_dependencies_installed=False)
O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n');print(json.dumps({k:v for k,v in result.items()if k!='tests'}));raise SystemExit(0 if p.returncode==0 and result['status']=='NATIVE_LINUX_COMPONENTS_PASS'else 1)
