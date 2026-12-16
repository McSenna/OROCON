"""One existing-account SSH read: platform/resources/current public runtime only."""
from pathlib import Path
import json,subprocess
B=Path(__file__).resolve().parents[2];O=B/'docs/verification/final-host-metadata-20261211-r1.json'
assert not O.exists(),'PRESERVE_PREVIOUS_HOST_READ'
remote=r'''from pathlib import Path
import hashlib,json,subprocess
assert __import__('os').uname().nodename.split('.')[0]=='srv2145834'
services={}
for name in ('apache2.service','nginx.service','php8.3-fpm.service','mariadb.service','oroconnect-orobot.service'):
 p=subprocess.run(['/usr/bin/systemctl','show',name,'--property=LoadState,ActiveState,SubState,CPUQuotaPerSecUSec,MemoryMax,MemorySwapMax,TasksMax,Restart','--no-pager'],capture_output=True,text=True,timeout=3)
 services[name]=dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)
system={}
for line in Path('/etc/os-release').read_text().splitlines():
 k,_,v=line.partition('=')
 if k in ('ID','VERSION_ID'):system[k]=v.strip('"')
memory={}
for line in Path('/proc/meminfo').read_text().splitlines():
 k,_,v=line.partition(':')
 if k in ('MemTotal','MemAvailable','SwapTotal','SwapFree'):memory[k]=int(v.strip().split()[0])
vhosts=[]
for name in ('oroconnect.conf','oroconnect-ssl.conf'):
 p=Path('/etc/apache2/sites-available')/name
 if p.is_file():
  raw=p.read_bytes();vhosts.append({'name':name,'sha256':hashlib.sha256(raw).hexdigest(),'r11_routing_present':b'/opt/oroconnect-official-release-20261209-r11/public'in raw,'download_alias_present':b'/var/www/oroconnect-downloads/current/'in raw})
p=Path('/opt/oroconnect-release-runtime-20261208-r1/release_orobot.py')
print(json.dumps({'status':'NATIVE_HOST_METADATA_READ_ONLY','system':system,'services':services,'memory_kib':memory,'vhosts':vhosts,
 'accepted_pressure_guard_matches':p.is_file()and hashlib.sha256(p.read_bytes()).hexdigest()=='40de63ca60c7548f62d67c04c814ed2a7b0a6dd2bc42e4584414c8399dd756c7',
 'database_connections':0,'model_requests':0,'provider_requests':0,'files_changed':0,'services_started':False}))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout 22s /usr/bin/python3 -I -S -B -']
run=subprocess.run(args,input=remote.encode(),capture_output=True,timeout=35,creationflags=subprocess.CREATE_NO_WINDOW)
if run.returncode:
 result={'status':'READ_ONLY_HOST_METADATA_UNCONFIRMED','ssh_exit_code':run.returncode,'raw_ssh_output_printed':False,'automatic_retry':False,'production_changed':False}
else:
 try:result=json.loads(run.stdout)
 except ValueError:result={'status':'READ_ONLY_HOST_RESPONSE_UNCONFIRMED','raw_output_printed':False,'production_changed':False}
O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps(result))
raise SystemExit(0 if result.get('status')=='NATIVE_HOST_METADATA_READ_ONLY'else 1)
