"""Native POSIX umask regression in a fictional private temp fixture only."""
from pathlib import Path
import json,subprocess
B=Path(__file__).resolve().parents[2];O=B/'docs/verification/v17-gate-umask-native-20261211-r1.json'
assert not O.exists(),'PRESERVE_UMASK_REGRESSION_RESULT'
program=r'''
from pathlib import Path
import json,os,pwd,stat,tempfile
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834'
root=Path(tempfile.mkdtemp(prefix='oroconnect-nonsecret-flag-fixture-',dir='/home/oroconnect'))
before=os.umask(0o077)
try:
 gate=root/'gate';gate.mkdir(mode=0o755);masked=stat.S_IMODE(gate.stat().st_mode)
 assert masked==0o700
 os.chmod(gate,0o755);assert stat.S_IMODE(gate.stat().st_mode)==0o755
 marker=gate/'active';marker.write_text('fictional nonsecret marker\n');os.chmod(marker,0o444)
 assert stat.S_IMODE(marker.stat().st_mode)==0o444
 assert stat.S_IMODE(root.stat().st_mode)==0o700
finally:os.umask(before)
assert pwd.getpwnam('www-data').pw_uid==33 and pwd.getpwnam('www-data').pw_gid==33
assert os.access('/usr/sbin/runuser',os.X_OK) and os.access('/usr/bin/test',os.X_OK)
print(json.dumps(dict(status='NATIVE_POSIX_GATE_UMASK_REGRESSION_PASS',masked_directory_mode=oct(masked),explicit_directory_mode='0o755',nonsecret_marker_mode='0o444',private_fixture_parent_mode='0o700',apache_account_uid_gid_33=True,runuser_and_test_present=True,
 actual_apache_identity_probe='PENDING_ROOT_OPERATION',production_paths_modified=0,database_connections=0,services_restarted=False,backup_attempts=0,production_changed=False)))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout --foreground 10s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=25,creationflags=subprocess.CREATE_NO_WINDOW)
try:v=json.loads(p.stdout);assert p.returncode==0
except Exception:v=dict(status='UMASK_REGRESSION_STOP_PRESERVE',exit_code=p.returncode,production_changed=False)
O.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8',newline='\n');print(json.dumps(v));raise SystemExit(p.returncode)
