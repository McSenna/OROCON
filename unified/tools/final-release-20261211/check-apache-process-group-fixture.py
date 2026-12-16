"""Native synthetic lifecycle reproduction; no official source/config/DB is used."""
from pathlib import Path
import base64,hashlib,json,subprocess
B=Path(__file__).resolve().parents[2]
O=B/'docs/verification/v17-apache-process-group-fixture-20261211-r1.json'
assert not O.exists(),'PRESERVE_NATIVE_LIFECYCLE_FIXTURE'
raw=(B/'releases/v17-closed-apache-20261211-r2/worker.py').read_bytes()
assert hashlib.sha256(raw).hexdigest()=='cfb057ccbf22781dfa8344656927d1bda37bca39149dca755e26bdf085d8ef51'
child=r'''
from pathlib import Path
import ast,base64,http.client,json,os,signal,socket,subprocess,sys,time
ROOT=Path(sys.argv[1]);SOURCE=ROOT;separate=sys.argv[2]=='separate'
assert os.geteuid()==1000 and os.getsid(0)==os.getpid(),'DISPOSABLE_SUPERVISOR_SESSION_REQUIRED'
received=[]
def record(signum,_frame):received.append(signum)
for signum in (signal.SIGTERM,signal.SIGINT,signal.SIGHUP):signal.signal(signum,record)
raw=base64.b64decode(sys.argv[3]);tree=ast.parse(raw)
params=dict(extension_dir='/usr/lib/php/20230831',server_environment={},tesseract_sha256='0'*64,admin_sha256='0'*64)
token='f'*64;pin='0'*64
nodes=[]
for n in ast.walk(tree):
 if isinstance(n,ast.Assign)and len(n.targets)==1 and isinstance(n.targets[0],ast.Name)and n.targets[0].id in ('phpini','settings'):nodes.append(n)
 if isinstance(n,ast.AugAssign)and isinstance(n.target,ast.Name)and n.target.id=='settings':nodes.append(n)
nodes.sort(key=lambda n:n.lineno);assert len(nodes)==4
for n in nodes:exec(compile(ast.Module(body=[n],type_ignores=[]),'<fictional-only-settings>','exec'))
settings=[s.replace('127.0.0.1:33941','127.0.0.1:33942')for s in settings]
(ROOT/'php.ini').write_text(phpini)
(ROOT/'httpd.conf').write_text('\n'.join(settings)+'\n')
(ROOT/'web/probe.php').write_text('<?php header("Content-Type: application/json");http_response_code(404);echo "{\\"status\\":\\"FICTIONAL_ONLY\\"}";')
env={'PATH':'/usr/bin:/usr/sbin','LANG':'C.UTF-8'}
with (ROOT/'apache-process.private.log').open('xb')as log:
 p=subprocess.Popen(['/usr/sbin/apache2','-f',str(ROOT/'httpd.conf'),'-DFOREGROUND'],env=env,stdin=subprocess.DEVNULL,stdout=log,stderr=log,start_new_session=separate)
 started=time.monotonic();status=None;shared=None;closed=False
 try:
  shared=os.getpgid(p.pid)==os.getpgrp()
  due=time.monotonic()+7
  while True:
   assert p.poll()is None,'FICTIONAL_APACHE_START_FAILED'
   try:
    with socket.create_connection(('127.0.0.1',33942),timeout=.2):break
   except OSError:
    assert time.monotonic()<due,'FICTIONAL_START_TIMEOUT';time.sleep(.1)
  c=http.client.HTTPConnection('127.0.0.1',33942,timeout=4)
  try:c.request('GET','/probe.php');r=c.getresponse();r.read(8192);status=r.status
  finally:c.close()
  p.send_signal(signal.SIGWINCH)
  try:p.wait(timeout=3)
  except subprocess.TimeoutExpired:
   p.terminate()
   try:p.wait(timeout=2)
   except subprocess.TimeoutExpired:p.kill();p.wait(timeout=2)
 finally:
  if p.poll()is None:p.kill();p.wait(timeout=2)
  closed=p.poll()is not None
print(json.dumps({'mode':'separate'if separate else'inherited','http_status':status,
 'shared_process_group':shared,'supervisor_sigterm_received':signal.SIGTERM in received,
 'owned_apache_parent_closed':closed,'seconds':round(time.monotonic()-started,2)}),flush=True)
'''
program='WORKER='+repr(base64.b64encode(raw).decode())+'\nCHILD='+repr(base64.b64encode(child.encode()).decode())+'\n'+r'''
from pathlib import Path
import base64,json,os,subprocess,tempfile
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834'
root=Path(tempfile.mkdtemp(prefix='oroconnect-apache-group-fixture-',dir='/home/oroconnect'));os.chmod(root,0o700)
runner=root/'fixture.py';runner.write_bytes(base64.b64decode(CHILD))
cases=[]
for mode in ('inherited','separate'):
 d=root/mode;d.mkdir(mode=0o700);(d/'web').mkdir(mode=0o700);(d/'tmp').mkdir(mode=0o700)
 p=subprocess.run(['/usr/bin/python3','-I','-S','-B',str(runner),str(d),mode,WORKER],
  stdin=subprocess.DEVNULL,capture_output=True,timeout=20,start_new_session=True)
 assert p.returncode==0 and len(p.stdout)<8192,'SYNTHETIC_LIFECYCLE_CASE_UNCONFIRMED'
 cases.append(json.loads(p.stdout))
confirmed=all(v['http_status']==404 and v['owned_apache_parent_closed']for v in cases)and cases[0]['shared_process_group']and cases[0]['supervisor_sigterm_received']and not cases[1]['shared_process_group']and not cases[1]['supervisor_sigterm_received']
print(json.dumps({'status':'APACHE_SHARED_PROCESS_GROUP_FAILURE_REPRODUCED_AND_ISOLATION_FIX_PASS'if confirmed else'APACHE_PROCESS_GROUP_REPRODUCTION_INCONCLUSIVE',
 'cases':cases,'fixture_account_uid':1000,'actual_application_tested':False,
 'private_configuration_read':False,'database_connections':0,'public_routes_changed':False,
 'production_service_operations':0,'production_changed':False,'automatic_retry':False}))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519',
 '-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes',
 '-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1',
 '-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204',
 '/usr/bin/timeout --foreground 48s /usr/bin/python3 -I -S -B -']
try:
 p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=58,creationflags=subprocess.CREATE_NO_WINDOW)
 assert p.returncode==0
 value=json.loads(p.stdout)
except Exception as e:
 value={'status':'NATIVE_SYNTHETIC_LIFECYCLE_STOP_PRESERVE','safe_error_class':type(e).__name__,
        'production_changed':False,'raw_output_printed':False,'automatic_retry':False}
O.write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8');print(json.dumps(value))
raise SystemExit(0 if value['status']=='APACHE_SHARED_PROCESS_GROUP_FAILURE_REPRODUCED_AND_ISOLATION_FIX_PASS' else 1)
