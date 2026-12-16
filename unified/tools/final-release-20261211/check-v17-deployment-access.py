"""Read-only deployment admission; never reads credentials or changes services."""
from pathlib import Path
import json,subprocess
B=Path(__file__).resolve().parents[2]
O=B/'docs/verification/v17-deployment-access-20261211-r1.json'
assert not O.exists(),'PRESERVE_ACCESS_RESULT'
program=r'''
from pathlib import Path
import hashlib,json,os,shutil,subprocess
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_EXISTING_HOST_ACCOUNT_REQUIRED'
def run(args):return subprocess.run(args,stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=6)
sudo=run(['/usr/bin/sudo','-n','-l'])
services={}
for name in ('apache2.service','mariadb.service'):
 p=run(['/usr/bin/systemctl','show',name,'--property=ActiveState,InvocationID','--no-pager'])
 assert p.returncode==0,'CORE_SERVICE_READ_REQUIRED'
 v=dict(line.split('=',1)for line in p.stdout.splitlines()if '='in line)
 services[name]=dict(active=v.get('ActiveState')=='active',invocation_id=v.get('InvocationID'))
pins={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663','oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
routes={}
for name,pin in pins.items():
 p=Path('/etc/apache2/sites-available')/name
 try:routes[name]=hashlib.sha256(p.read_bytes()).hexdigest()==pin
 except PermissionError:routes[name]=None
paths={}
for label,name in {'release_parent':'/opt','root_backup_directory':'/root/oroconnect-backups','existing_release':'/opt/oroconnect-official-release-20261209-r11'}.items():
 p=Path(name);paths[label]=dict(readable=os.access(p,os.R_OK),writable=os.access(p,os.W_OK),traversable=os.access(p,os.X_OK))
mem=dict(line.split(':',1)for line in Path('/proc/meminfo').read_text().splitlines())
print(json.dumps(dict(status='EXISTING_VPS_DEPLOYMENT_ACCESS_READ_ONLY',host_matches=True,uid=os.geteuid(),
 passwordless_sudo_listing_available=sudo.returncode==0,root_operations_not_attempted=True,paths=paths,
 core_services=services,r11_vhost_hashes_match=routes,free_disk_bytes=shutil.disk_usage('/home/oroconnect').free,
 memory_available_bytes=int(mem['MemAvailable'].split()[0])*1024,
 production_configuration_read=False,database_connections=0,files_changed=0,services_restarted=False,
 sms_sent=0,production_changed=False)))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519',
 '-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes',
 '-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1',
 '-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204',
 '/usr/bin/timeout --foreground 25s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=40,creationflags=subprocess.CREATE_NO_WINDOW)
try:result=json.loads(p.stdout);assert result['status']=='EXISTING_VPS_DEPLOYMENT_ACCESS_READ_ONLY'
except (ValueError,KeyError,AssertionError):result=dict(status='DEPLOYMENT_ACCESS_STOP_PRESERVE',exit_code=p.returncode,production_changed=False,automatic_retry=False)
O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n')
print(json.dumps(result));raise SystemExit(p.returncode if p.returncode else (0 if result['status']=='EXISTING_VPS_DEPLOYMENT_ACCESS_READ_ONLY'else 1))
