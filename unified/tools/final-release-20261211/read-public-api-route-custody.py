"""Bounded read-only routing/file metadata; no private configuration or DB access."""
from pathlib import Path
from datetime import datetime,timezone
import json,subprocess
B=Path(__file__).resolve().parents[2]
remote=r'''from pathlib import Path
import hashlib,json,os,re,stat
assert os.uname().nodename.split('.')[0]=='srv2145834'
p=Path('/etc/apache2/sites-available/oroconnect-ssl.conf');s=p.lstat()
assert stat.S_ISREG(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022 and p.resolve()==p
raw=p.read_bytes()
assert hashlib.sha256(raw).hexdigest()=='d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32','PRESERVE_CHANGED_VHOST'
paths=set();kinds={}
for line in raw.decode().splitlines():
 m=re.match(r'^\s*(DocumentRoot|Alias|AliasMatch|RewriteRule)\s+',line)
 if not m:continue
 kinds[m[1]]=kinds.get(m[1],0)+1
 for path in re.findall(r'/(?:opt|var/www)/oroconnect[A-Za-z0-9._/-]*',line):paths.add(path.rstrip('/'))
paths.update(['/opt/oroconnect-official-release-20261209-r11/backend','/opt/oroconnect-official-release-20261209-r11/public/api','/var/www/oroconnect/backend-next'])
def meta(p):
 try:
  v=p.lstat();resolved=p.resolve().as_posix()
  safe=bool(re.fullmatch(r'/(?:opt|var/www)/oroconnect[A-Za-z0-9._/-]*',resolved))
  return{'exists':True,'directory':stat.S_ISDIR(v.st_mode),'regular_file':stat.S_ISREG(v.st_mode),'symlink':stat.S_ISLNK(v.st_mode),'uid':v.st_uid,'gid':v.st_gid,'mode':oct(stat.S_IMODE(v.st_mode)),'safe_application_path':safe,'resolved':resolved if safe else None}
 except FileNotFoundError:return{'exists':False}
 except PermissionError:return{'metadata_access_denied':True}
rows=[]
for name in sorted(paths):
 root=Path(name);row={'public_path':name,'metadata':meta(root)}
 if row['metadata'].get('directory'):
  row['public_router_metadata']={part:meta(root/part)for part in ['api','index.php','unified-router.php','backend']}
 rows.append(row)
print(json.dumps({'status':'PUBLIC_API_ROUTE_CUSTODY_METADATA_ONLY','directive_counts':kinds,'paths':rows,'configuration_private_contents_read':False,'application_source_read':False,'database_connections':0,'sms_sent':0,'files_changed':0,'production_changed':False}))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout 15s /usr/bin/python3 -I -S -B -']
r=subprocess.run(args,input=remote.encode(),capture_output=True,timeout=30,creationflags=subprocess.CREATE_NO_WINDOW)
out=json.loads(r.stdout)if r.returncode==0 else{'status':'PUBLIC_ROUTE_CUSTODY_UNCONFIRMED_PRESERVE','ssh_exit_code':r.returncode,'raw_ssh_output_printed':False,'production_changed':False}
p=B/'docs/verification'/('public-api-route-custody-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%S%fZ')+'.json')
p.write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8');print(json.dumps(out));raise SystemExit(0 if r.returncode==0 else 1)
