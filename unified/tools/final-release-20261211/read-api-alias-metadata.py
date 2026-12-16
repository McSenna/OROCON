"""Resolve the public API routing shape after a guarded source check stopped.
Metadata only;no private config,source contents,DB,providers or host mutations.
"""
from pathlib import Path
from datetime import datetime,timezone
import json,subprocess
B=Path(__file__).resolve().parents[2]
remote=r'''from pathlib import Path
import hashlib,json,os,re,stat,subprocess
assert os.uname().nodename.split('.')[0]=='srv2145834'
p=Path('/etc/apache2/sites-available/oroconnect-ssl.conf');s=p.lstat()
assert stat.S_ISREG(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022
raw=p.read_bytes();aliases=[]
for line in raw.decode().splitlines():
 m=re.match(r'^\s*Alias\s+"?(/api/?)"?\s+"?([^"\s]+)"?\s*$',line)
 if not m:continue
 target=m[2];assert len(target)<300 and re.fullmatch(r'/(?:opt|var/www)/oroconnect[A-Za-z0-9._/-]*',target)
 root=Path(target);root=root.parent if root.suffix=='.php'else root
 def meta(v):
  try:
   q=v.lstat();return {'exists':True,'directory':stat.S_ISDIR(q.st_mode),'regular':stat.S_ISREG(q.st_mode),'symlink':stat.S_ISLNK(q.st_mode),'uid':q.st_uid,'gid':q.st_gid,'mode':oct(stat.S_IMODE(q.st_mode)),'resolved':v.resolve().as_posix()}
  except FileNotFoundError:return {'exists':False}
  except PermissionError:return {'readable_metadata':False}
 aliases.append({'route':m[1],'public_target':target,'root_metadata':meta(root),'router_metadata':meta(root/'unified-router.php')})
services={}
for name in ['apache2.service','nginx.service','php8.3-fpm.service','mariadb.service']:
 r=subprocess.run(['/usr/bin/systemctl','show',name,'--property=LoadState,ActiveState','--no-pager'],capture_output=True,text=True,timeout=3)
 services[name]=dict(line.split('=',1)for line in r.stdout.splitlines()if '='in line)
print(json.dumps({'status':'API_PUBLIC_ALIAS_METADATA_ONLY','ssl_vhost_sha256':hashlib.sha256(raw).hexdigest(),'api_aliases':aliases,'services':services,'private_configuration_read':False,'application_source_read':False,'database_connections':0,'files_changed':0,'production_changed':False}))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout 20s /usr/bin/python3 -I -S -B -']
r=subprocess.run(args,input=remote.encode(),capture_output=True,timeout=35,creationflags=subprocess.CREATE_NO_WINDOW)
if r.returncode:out={'status':'PUBLIC_ALIAS_METADATA_UNCONFIRMED_PRESERVE','ssh_exit_code':r.returncode,'raw_ssh_output_printed':False,'production_changed':False}
else:out=json.loads(r.stdout)
p=B/'docs/verification'/('api-alias-metadata-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%S%fZ')+'.json');p.write_text(json.dumps(out,indent=2)+'\n');print(json.dumps(out))
raise SystemExit(0 if out['status']=='API_PUBLIC_ALIAS_METADATA_ONLY'else 1)
