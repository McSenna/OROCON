"""Read fixed deployment hashes and native service metadata over existing SSH.

No journal, private configuration, database, inference, service or file mutation.
"""
from pathlib import Path
import json,subprocess

remote=r'''from pathlib import Path
import hashlib,json,subprocess
out={}
for name in ('apache2.service','mariadb.service','oroconnect-orobot.service'):
 r=subprocess.run(['/usr/bin/systemctl','show',name,'--property=ActiveState,SubState,MainPID,InvocationID,Result,CPUQuotaPerSecUSec,MemoryMax,MemorySwapMax,TasksMax,Restart','--no-pager'],capture_output=True,text=True,timeout=4,check=True)
 out[name]=dict(x.split('=',1)for x in r.stdout.splitlines()if '='in x)
expected={'apache2.service':'a7a00f0da0a447f0a5d4ed5f02bc6663','mariadb.service':'7c8c6540be9f48a3a8b59f347c1eceb6','oroconnect-orobot.service':'f1ca1411a9ec45b7bc41b8391fe17eb7'}
pins={'/opt/oroconnect-release-runtime-20261208-r1/release_orobot.py':'40de63ca60c7548f62d67c04c814ed2a7b0a6dd2bc42e4584414c8399dd756c7','/etc/systemd/system/oroconnect-orobot.service':'1a7bb8214c13cfd6218c2e323f6c8a78027a79890d07bf1ac36a97c79ac0ea32','/etc/apache2/sites-available/oroconnect.conf':'89032c27132335dffbf033df170f0ee886aa5d363ac778b7abed7bfd06405e76','/etc/apache2/sites-available/oroconnect-ssl.conf':'b11a35b3378be1dcbabf240ae63b9bfe0c833e26353a12a569c44dd6387dfc8b'}
checks=[{'path':p,'sha256':hashlib.sha256(Path(p).read_bytes()).hexdigest(),'matches':hashlib.sha256(Path(p).read_bytes()).hexdigest()==pin}for p,pin in pins.items()]
q=out['oroconnect-orobot.service']
ok=all(out[n].get('ActiveState')=='active'and out[n].get('InvocationID')==pin for n,pin in expected.items())and all(v['matches']for v in checks)
caps=q.get('CPUQuotaPerSecUSec')=='1s'and q.get('MemoryMax')=='2147483648'and q.get('MemorySwapMax')=='0'and q.get('TasksMax')=='64'and q.get('Restart')=='no'
print(json.dumps({'status':'PRESSURE_UI_LIVE_NATIVE_METADATA_READ_ONLY','service_generations_and_source_match':ok,'resource_caps_and_no_restart_match':caps,'services':out,'public_file_checks':checks,'database_connections':0,'model_requests':0,'services_started':False,'files_changed':0}))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout 18s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=remote.encode(),capture_output=True,timeout=30)
assert p.returncode==0,'LIVE_NATIVE_METADATA_UNCONFIRMED'
d=json.loads(p.stdout)
target=Path(__file__).resolve().parents[1]/'docs/verification/official-local-integration-20261208-r1/PRESSURE-UI-LIVE-NATIVE-READBACK.json'
with target.open('x',encoding='utf-8')as f:json.dump(d,f,indent=2);f.write('\n')
print(json.dumps(d))
assert d['service_generations_and_source_match']and d['resource_caps_and_no_restart_match'],'LIVE_NATIVE_METADATA_REVIEW_REQUIRED'
