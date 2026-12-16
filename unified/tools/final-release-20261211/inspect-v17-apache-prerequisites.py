"""One read-only inventory of installed Apache modules/font/PHP extension paths."""
from pathlib import Path
import json,subprocess
B=Path(__file__).resolve().parents[2]
O=B/'docs/verification/v17-closed-apache-prerequisites-20261211-r1.json'
assert not O.exists(),'PRESERVE_APACHE_PREREQUISITE_INVENTORY'
program=r'''
from pathlib import Path
import hashlib,json,os,stat,subprocess
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_EXISTING_HOST_ACCOUNT_REQUIRED'
p=subprocess.run(['/usr/bin/php','-n','-r','echo json_encode(["extension_dir"=>ini_get("extension_dir"),"openssl_compiled"=>extension_loaded("openssl")]);'],stdin=subprocess.DEVNULL,capture_output=True,timeout=5)
assert p.returncode==0 and len(p.stdout)<4096,'PUBLIC_PHP_METADATA_REQUIRED'
php=json.loads(p.stdout);ext=Path(php['extension_dir'])
assert ext.is_relative_to('/usr/lib/php')and ext.resolve()==ext,'NATIVE_PHP_EXTENSION_PATH_REQUIRED'
paths=['/usr/sbin/apache2','/usr/bin/php8.3','/usr/bin/tesseract','/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf']
paths+=['/usr/lib/apache2/modules/'+n for n in ('mod_mpm_prefork.so','mod_authz_core.so','mod_authz_host.so','mod_env.so','libphp8.3.so')]
paths+=[str(ext/(n+'.so'))for n in ('mysqlnd','pdo','pdo_mysql','fileinfo','gd','mbstring')]
files=[]
for name in paths:
 q=Path(name);s=q.lstat()
 assert q.resolve()==q and stat.S_ISREG(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022,'INSTALLED_COMPONENT_CUSTODY_REQUIRED'
 files.append(dict(path=name,sha256=hashlib.sha256(q.read_bytes()).hexdigest(),bytes=s.st_size))
assert php['openssl_compiled']is True,'COMPILED_OPENSSL_REQUIRED'
print(json.dumps(dict(status='V17_CLOSED_APACHE_PREREQUISITES_PRESENT',php=php,files=files,
 private_configuration_read=False,database_connections=0,files_changed=0,services_started=False,production_changed=False)))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519',
 '-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes',
 '-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1',
 '-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204',
 '/usr/bin/timeout --foreground 15s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=30,creationflags=subprocess.CREATE_NO_WINDOW)
try:result=json.loads(p.stdout);assert p.returncode==0 and result['status']=='V17_CLOSED_APACHE_PREREQUISITES_PRESENT'
except (ValueError,AssertionError,KeyError):result=dict(status='APACHE_PREREQUISITES_STOP_PRESERVE',exit_code=p.returncode,production_changed=False,automatic_retry=False)
O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n')
print(json.dumps({k:v for k,v in result.items()if k!='files'}));raise SystemExit(0 if result['status']=='V17_CLOSED_APACHE_PREREQUISITES_PRESENT'else 1)
