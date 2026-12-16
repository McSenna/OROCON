"""Actual native Apache syntax check of exact generated settings; no listener."""
from pathlib import Path
import base64,hashlib,json,subprocess
B=Path(__file__).resolve().parents[2]
O=B/'docs/verification/v17-closed-apache-syntax-20261211-r1.json'
assert not O.exists(),'PRESERVE_NATIVE_APACHE_SYNTAX_RESULT'
worker=(Path(__file__).with_name('v17-closed-apache-worker.py')).read_bytes()
native=json.loads((B/'docs/verification/v17-closed-apache-prerequisites-20261211-r1.json').read_bytes())
program='WORKER='+repr(base64.b64encode(worker).decode())+'\nEXTENSION_DIR='+repr(native['php']['extension_dir'])+'\n'+r'''
from pathlib import Path
import ast,base64,hashlib,json,os,stat,subprocess,tempfile
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834'
raw=base64.b64decode(WORKER);tree=ast.parse(raw)
root=Path(tempfile.mkdtemp(prefix='oroconnect-apache-syntax-fixture-',dir='/home/oroconnect'))
os.chmod(root,0o700);(root/'web').mkdir(mode=0o700);(root/'tmp').mkdir(mode=0o700)
ns={'ROOT':root,'SOURCE':root,'params':dict(extension_dir=EXTENSION_DIR,server_environment={},tesseract_sha256='0'*64,admin_sha256='0'*64),'token':'f'*64,'pin':'0'*64}
nodes=[]
for n in ast.walk(tree):
 if isinstance(n,ast.Assign)and len(n.targets)==1 and isinstance(n.targets[0],ast.Name)and n.targets[0].id in ('phpini','settings'):nodes.append(n)
 if isinstance(n,ast.AugAssign)and isinstance(n.target,ast.Name)and n.target.id=='settings':nodes.append(n)
nodes.sort(key=lambda n:n.lineno);assert len(nodes)==4
for n in nodes:exec(compile(ast.Module(body=[n],type_ignores=[]),'<exact-generated-fixture-settings>','exec'),ns)
assert ns['settings'].index('StartServers 1')>next(i for i,v in enumerate(ns['settings'])if 'mod_mpm_prefork.so'in v)
(root/'php.ini').write_text(ns['phpini']);(root/'httpd.conf').write_text('\n'.join(ns['settings'])+'\n')
p=subprocess.run(['/usr/sbin/apache2','-t','-f',str(root/'httpd.conf')],stdin=subprocess.DEVNULL,capture_output=True,timeout=10,env={'PATH':'/usr/bin:/usr/sbin','LANG':'C.UTF-8'})
(root/'syntax.private.log').write_bytes(p.stdout+p.stderr)
print(json.dumps(dict(status='NATIVE_EXACT_APACHE_SYNTAX_PASS'if p.returncode==0 else'NATIVE_APACHE_SYNTAX_STOP_PRESERVE',exit_code=p.returncode,
 exact_worker_sha256=hashlib.sha256(raw).hexdigest(),exact_configuration_assignments=4,
 mpm_loaded_before_mpm_directives=True,private_fictional_fixture=True,listener_started=False,
 production_configuration_read=False,database_connections=0,production_changed=False)))
raise SystemExit(p.returncode)
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout --foreground 15s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=30,creationflags=subprocess.CREATE_NO_WINDOW)
try:result=json.loads(p.stdout);assert p.returncode==0
except (ValueError,AssertionError):result=dict(status='NATIVE_APACHE_SYNTAX_STOP_PRESERVE',exit_code=p.returncode,production_changed=False,automatic_retry=False)
O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n');print(json.dumps(result));raise SystemExit(p.returncode)
