"""Read only the installed appointment code checksums, never credentials or rows."""
from pathlib import Path
import json,shlex,subprocess
code="""from pathlib import Path
import hashlib,json,os,stat
assert os.getuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834'
out=[]
for name in ('controllers/AppointmentController.php','services/AppointmentWorkflowService.php'):
 p=Path('/var/www/oroconnect/backend-next')/name;s=p.lstat()
 assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022
 raw=p.read_bytes();out.append({'path':name,'sha256':hashlib.sha256(raw).hexdigest()})
print(json.dumps({'status':'LEGACY_APPOINTMENT_CODE_METADATA_READ_ONLY','files':out,'code_executed':False,'database_connections':0,'files_changed':0}))
"""
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout 10s /usr/bin/python3 -I -S -B -c '+shlex.quote(code)]
r=subprocess.run(args,capture_output=True,timeout=25)
if r.returncode==0:
    v=json.loads(r.stdout);out=Path(__file__).resolve().parents[1]/'docs/verification/official-local-integration-20261208-r1/LEGACY-APPOINTMENT-CODE-METADATA.json'
    with out.open('x',encoding='utf-8')as f:json.dump(v,f,indent=2);f.write('\n')
    print(json.dumps(v))
else:print(json.dumps({'status':'LEGACY_APPOINTMENT_METADATA_UNAVAILABLE_NO_CHANGES','ssh_exit_code':r.returncode,'code_executed':False,'database_connections':0}))
raise SystemExit(0 if r.returncode==0 else 1)
