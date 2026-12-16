"""Read only route-layout directives needed to preserve the existing download."""
from pathlib import Path
import json,subprocess
B=Path(__file__).resolve().parents[2]
O=B/'docs/verification/v17-core-route-layout-20261211-r1.json'
assert not O.exists(),'PRESERVE_ROUTE_LAYOUT_RESULT'
program=r'''
from pathlib import Path
import hashlib,json,os,re,stat
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834'
pins={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663',
 'oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
out={}
for name,pin in pins.items():
 p=Path('/etc/apache2/sites-available')/name;s=p.lstat()
 assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022
 raw=p.read_bytes();assert hashlib.sha256(raw).hexdigest()==pin
 chosen=[]
 for line in raw.decode().splitlines():
  v=line.strip()
  if re.match(r'^(?:DocumentRoot|Alias|<Directory|</Directory>|<Files|</Files>|Require|Options|AllowOverride|AcceptPathInfo|RewriteRule|RewriteCond|RewriteEngine)\b',v):
   assert len(v)<1000 and not any(x in v.lower()for x in ('password','token=','secret','setenv'))
   chosen.append(v)
 out[name]=chosen
print(json.dumps({'status':'PINNED_CORE_ROUTE_LAYOUT_READ_ONLY','route_directives':out,
 'private_configuration_read':False,'database_connections':0,'files_changed':0,'production_changed':False}))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519',
 '-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes',
 '-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1',
 '-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204',
 '/usr/bin/timeout --foreground 10s /usr/bin/python3 -I -S -B -']
try:
 p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=25,creationflags=subprocess.CREATE_NO_WINDOW)
 assert p.returncode==0
 value=json.loads(p.stdout)
except Exception as e:value={'status':'CORE_ROUTE_LAYOUT_STOP_PRESERVE','safe_error_class':type(e).__name__,'production_changed':False}
O.write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8');print(json.dumps(value))
raise SystemExit(0 if value['status']=='PINNED_CORE_ROUTE_LAYOUT_READ_ONLY' else 1)
