"""Read-only nonsecret maintenance flag directory metadata and routing hashes."""
from pathlib import Path
import json,subprocess
B=Path(__file__).resolve().parents[2];O=B/'docs/verification/v17-maintenance-gate-metadata-20261211-r1.json'
assert not O.exists(),'PRESERVE_METADATA_INSPECTION'
program=r'''
from pathlib import Path
import hashlib,json,os,stat
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834'
gate=Path('/var/lib/oroconnect-v17-backup-window-20261211-r1');s=gate.lstat()
rows=[]
pins={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663','oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
for name,pin in pins.items():
 raw=(Path('/etc/apache2/sites-available')/name).read_bytes()
 rows.append(dict(vhost=name,r11_hash_matches=hashlib.sha256(raw).hexdigest()==pin))
print(json.dumps(dict(status='MAINTENANCE_GATE_METADATA_ONLY',gate=dict(directory=stat.S_ISDIR(s.st_mode),symlink=stat.S_ISLNK(s.st_mode),uid=s.st_uid,gid=s.st_gid,mode=oct(stat.S_IMODE(s.st_mode)),other_execute=bool(s.st_mode&stat.S_IXOTH),other_read=bool(s.st_mode&stat.S_IROTH)),
 r11_routes=rows,gate_contents_read=False,private_configuration_read=False,database_connections=0,files_changed=0,services_restarted=False,production_changed=False)))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout --foreground 10s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=25,creationflags=subprocess.CREATE_NO_WINDOW)
try:v=json.loads(p.stdout);assert p.returncode==0
except Exception:v=dict(status='GATE_METADATA_STOP_PRESERVE',exit_code=p.returncode,production_changed=False)
O.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8',newline='\n');print(json.dumps(v));raise SystemExit(p.returncode)
