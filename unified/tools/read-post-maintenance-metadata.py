"""Reconcile observed service generations through fixed read-only public metadata."""
from pathlib import Path
import json,subprocess
remote=r'''from pathlib import Path
import hashlib,json,subprocess
pins={'/opt/oroconnect-release-runtime-20261208-r1/release_orobot.py':'40de63ca60c7548f62d67c04c814ed2a7b0a6dd2bc42e4584414c8399dd756c7','/etc/systemd/system/oroconnect-orobot.service':'1a7bb8214c13cfd6218c2e323f6c8a78027a79890d07bf1ac36a97c79ac0ea32'}
files=[{'path':p,'matches':hashlib.sha256(Path(p).read_bytes()).hexdigest()==pin}for p,pin in pins.items()]
vhosts=[]
for name in ('oroconnect.conf','oroconnect-ssl.conf'):
 raw=(Path('/etc/apache2/sites-available')/name).read_bytes()
 vhosts.append({'name':name,'sha256':hashlib.sha256(raw).hexdigest(),'r9_routing_present':b'/opt/oroconnect-official-release-20261209-r9/public'in raw,'pressure_runtime_binding_present':b'/etc/oroconnect/release-20261209-r2/runtime.json'in raw and b'7c6f640d7869aab4ed90149997ad65239d8d4fe24dfa980afd545dcae3135f1c'in raw,'apk_alias_present':b'/var/www/oroconnect-downloads/current/'in raw})
services={}
for name in ('apache2.service','mariadb.service','oroconnect-orobot.service'):
 q=subprocess.run(['/usr/bin/systemctl','show',name,'--property=Id,ActiveState,InvocationID,ActiveEnterTimestamp,ExecMainStartTimestamp,CPUQuotaPerSecUSec,MemoryMax,MemorySwapMax,TasksMax,Restart','--no-pager'],capture_output=True,text=True,timeout=4,check=True)
 services[name]=dict(x.split('=',1)for x in q.stdout.splitlines()if '='in x)
print(json.dumps({'status':'POST_MAINTENANCE_METADATA_READ_ONLY','public_source_checks':files,'vhosts':vhosts,'services':services,'database_connections':0,'model_requests':0,'files_changed':0,'services_started':False}))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout 15s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=remote,capture_output=True,text=True,timeout=28)
assert p.returncode==0,'READ_ONLY_METADATA_UNCONFIRMED'
d=json.loads(p.stdout)
out=Path(__file__).resolve().parents[1]/'docs/verification/official-local-integration-20261208-r1/POST-MAINTENANCE-NATIVE-METADATA.json'
with out.open('x',encoding='utf-8')as f:json.dump(d,f,indent=2);f.write('\n')
print(json.dumps(d))
