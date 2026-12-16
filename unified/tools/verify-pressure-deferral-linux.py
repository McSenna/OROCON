"""One fictional owned-sleep signal check over existing SSH; no model/service/DB."""
from pathlib import Path
import base64,hashlib,json,subprocess
B=Path(__file__).resolve().parents[1];raw=(B/'local-ai/release_orobot.py').read_bytes();pin=hashlib.sha256(raw).hexdigest()
source=r'''from pathlib import Path
import base64,hashlib,json,os,signal,stat,subprocess,time
assert os.getuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834'
raw=base64.b64decode(SOURCE_B64);assert hashlib.sha256(raw).hexdigest()==SOURCE_SHA
ns={'__name__':'fictional_owned_signal_fixture'};exec(compile(raw,'REVIEWED_PRESSURE_HELPERS','exec'),ns)
r=Path('/home/oroconnect/oroconnect-pressure-fixture-20261209-r1');r.mkdir(mode=0o700)
ns['pressure_transition'].__globals__['RUNTIME']=r
child=subprocess.Popen(['/usr/bin/sleep','5'],stdin=subprocess.DEVNULL,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
try:
 p=r/'ADMISSION.json';p.write_text(json.dumps({'guard_pid':os.getpid(),'server_pid':child.pid}));p.chmod(0o444);inode=p.stat().st_ino
 ns['pressure_transition'](child,True)
 for _ in range(20):
  state=next(x.split()[1]for x in Path('/proc/'+str(child.pid)+'/status').read_text().splitlines()if x.startswith('State:'))
  if state=='T':break
  time.sleep(.025)
 assert state=='T'and not p.exists()and(r/'ADMISSION.paused.json').exists()
 ns['pressure_transition'](child,False)
 assert p.stat().st_ino==inode and child.poll()is None
 result={'status':'REAL_LINUX_OWNED_SLEEP_PRESSURE_SIGNAL_PASS','runner_sha256':SOURCE_SHA,'paused_process_state':'T','admission_absent_while_paused':True,'same_receipt_inode_after_resume':True,'models_started':0,'services_started':False,'database_connections':0,'production_configuration_changed':False}
 (r/'RESULT.json').write_text(json.dumps(result)+'\n');print(json.dumps(result))
finally:
 if child.poll()is None:child.send_signal(signal.SIGCONT);child.terminate();child.wait(timeout=3)
'''.replace('SOURCE_B64',repr(base64.b64encode(raw).decode())).replace('SOURCE_SHA',repr(pin))
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout 15s /usr/bin/python3 -I -S -B -']
compile(source,'OWNED_SLEEP_FIXTURE_PREFLIGHT','exec')
p=subprocess.run(args,input=source.encode(),capture_output=True,timeout=25)
assert p.returncode==0,'OWNED_LINUX_SIGNAL_TEST_FAILED'
rows=[json.loads(x)for x in p.stdout.splitlines()];result=rows[-1]
assert result['status']=='REAL_LINUX_OWNED_SLEEP_PRESSURE_SIGNAL_PASS'
target=B/'docs/verification/official-local-integration-20261208-r1/PRESSURE-REAL-LINUX-SIGNAL-PASS.json'
with target.open('x',encoding='utf-8')as f:json.dump(result,f,indent=2);f.write('\n')
print(json.dumps(result))
