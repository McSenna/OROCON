"""Read existing public source metadata over pinned SSH;no root,DB or app execution."""
from pathlib import Path
from datetime import datetime,timezone
import json,subprocess
B=Path(__file__).resolve().parents[2]
remote=r'''from pathlib import Path
import hashlib,json,os,re,stat,subprocess
assert os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_EXISTING_HOST_REQUIRED'
v=Path('/etc/apache2/sites-available/oroconnect-ssl.conf');s=v.lstat()
assert v.resolve()==v and stat.S_ISREG(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022,'VHOST_CUSTODY_REQUIRED'
raw=v.read_bytes();match=hashlib.sha256(raw).hexdigest()=='d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'
assert match,'CHANGED_ROUTING_PRESERVE_NO_SOURCE_READ'
text=raw.decode();aliases=re.findall(r'^\s*Alias\s+"?/api/?"?\s+"?([^"\s]+)"?\s*$',text,re.M)
assert len(aliases)==1,'EXACT_EXISTING_API_ALIAS_REQUIRED'
root=Path(aliases[0]);assert root.is_absolute()and root.as_posix()in ['/opt/oroconnect-official-release-20261209-r11/backend','/var/www/oroconnect/backend-next'],'EXPECTED_EXISTING_API_ROOT_REQUIRED'
files=[]
for name in ['unified-router.php','integration/router.php','services/BasicRegistrationCapabilities.php','services/BasicRegistrationProductionPolicy.php','services/BasicRegistrationPrivatePolicy.php','services/BasicRegistrationProductionRuntime.php','services/BasicRegistrationMailQuota.php','services/TextBeeServerTransport.php','services/TextBeeNativeHttpTransport.php','services/CommittedServiceSmsDispatch.php','migrations/DocumentPdfMigrationPreflight.php']:
 p=root/name
 try:
  s=p.lstat();assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022 and s.st_size<=524288,'PUBLIC_SOURCE_CUSTODY_REQUIRED'
  b=p.read_bytes();files.append({'member':name,'state':'PRESENT_READABLE','sha256':hashlib.sha256(b).hexdigest(),'basic_availability_route_literal_present':b'register/basic-capabilities'in b if name=='integration/router.php'else None})
 except FileNotFoundError:files.append({'member':name,'state':'ABSENT'})
 except PermissionError:files.append({'member':name,'state':'NOT_READABLE_BY_EXISTING_SSH_ACCOUNT'})
services={}
for name in ['apache2.service','nginx.service','php8.3-fpm.service','mariadb.service']:
 r=subprocess.run(['/usr/bin/systemctl','show',name,'--property=LoadState,ActiveState','--no-pager'],capture_output=True,text=True,timeout=3)
 services[name]=dict(line.split('=',1)for line in r.stdout.splitlines()if '='in line)
print(json.dumps({'status':'REGISTRATION_DEPLOYED_SOURCE_METADATA_READ_ONLY','r11_vhost_hash_matches':match,'api_alias_matches_existing_unified_backend':True,'files':files,'services':services,'private_configuration_read':False,'database_connections':0,'application_source_executed':False,'files_changed':0,'services_restarted':False,'sms_sent':0,'production_changed':False}))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout 22s /usr/bin/python3 -I -S -B -']
r=subprocess.run(args,input=remote.encode(),capture_output=True,timeout=35,creationflags=subprocess.CREATE_NO_WINDOW)
if r.returncode:out={'status':'DEPLOYED_SOURCE_METADATA_UNCONFIRMED_PRESERVE','ssh_exit_code':r.returncode,'raw_ssh_output_printed':False,'production_changed':False}
else:
 try:out=json.loads(r.stdout)
 except ValueError:out={'status':'DEPLOYED_SOURCE_RESPONSE_UNCONFIRMED','raw_ssh_output_printed':False,'production_changed':False}
p=B/'docs/verification'/('registration-deployed-source-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%S%fZ')+'.json');p.write_text(json.dumps(out,indent=2)+'\n');print(json.dumps(out))
raise SystemExit(0 if out['status']=='REGISTRATION_DEPLOYED_SOURCE_METADATA_READ_ONLY'else 1)
