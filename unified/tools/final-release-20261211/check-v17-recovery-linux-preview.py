"""Pure maintenance-text preview against pinned vhosts; no changes or DB access."""
from pathlib import Path
import base64,hashlib,json,subprocess,sys
B=Path(__file__).resolve().parents[2];R=B/'releases/v17-current-recovery-20261211-r1'
assert sys.argv[1:]in([],['--preserved-template-diagnostics'])
revision='r2'if sys.argv[1:]else'r1'
O=B/('docs/verification/v17-recovery-native-preview-20261211-'+revision+'.json')
if revision=='r2':assert json.loads((B/'docs/verification/v17-recovery-native-preview-20261211-r1.json').read_bytes())['status']=='NATIVE_PREVIEW_STOP_PRESERVE'
assert not O.exists(),'PRESERVE_LINUX_PREVIEW'
raw=(R/'control.py').read_bytes();review=json.loads((R/'OFFLINE-REVIEW.json').read_bytes())
assert hashlib.sha256(raw).hexdigest()==review['sources_sha256']['control.py']
program='SOURCE='+repr(base64.b64encode(raw).decode())+'\nPIN='+repr(hashlib.sha256(raw).hexdigest())+'\n'+r'''
from pathlib import Path
import base64,hashlib,json,os
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834','EXISTING_HOST_OWNER_REQUIRED'
raw=base64.b64decode(SOURCE);assert hashlib.sha256(raw).hexdigest()==PIN
ns={'__name__':'read_only_template_preview','__file__':'SEALED_CURRENT_RECOVERY_CONTROL'}
exec(compile(raw,'SEALED_CURRENT_RECOVERY_CONTROL','exec'),ns)
rows=[]
for name,pin in ns['VHOSTS'].items():
 p=Path('/etc/apache2/sites-available')/name;before=p.read_bytes();assert hashlib.sha256(before).hexdigest()==pin,'CURRENT_ROUTE_CHANGED'
 candidate=ns['maintenance_text'](before)
 assert candidate.count(b'RewriteRule ^ - [R=503,L]')==before.count(b'RewriteRule ^ - [R=503,L]')+1 and candidate.count(b'OROCONNECT_V17_BACKUP_WINDOW')==2
 assert b'RewriteCond /var/lib/oroconnect-v17-backup-window-20261211-r1/active -f'in candidate
 assert p.read_bytes()==before
 rows.append(dict(vhost=name,original_sha256=pin,prospective_maintenance_sha256=hashlib.sha256(candidate).hexdigest(),original_unchanged=True,preexisting_503_rules=before.count(b'RewriteRule ^ - [R=503,L]'),one_new_window_rule=True))
print(json.dumps(dict(status='NATIVE_LINUX_MAINTENANCE_TEMPLATE_PREVIEW_PASS',vhosts=rows,
 source_sha256=PIN,root_operations=False,files_changed=0,apache_configtest_run=False,
 database_connections=0,actual_backup_or_restore=False,sms_sent=0,production_changed=False)))
'''
# Preserve safe diagnostic codes without printing the vhost or raw exception.
header,body=program.split('from pathlib import Path\n',1)
program=header+'import json,re\ntry:\n'+''.join(' '+line+'\n'for line in ('from pathlib import Path\n'+body).splitlines())+"except Exception as e:\n print(json.dumps(dict(status='NATIVE_PREVIEW_STOP_PRESERVE',code=str(e)if re.fullmatch('[A-Z0-9_]{1,100}',str(e))else type(e).__name__,production_changed=False)))\n raise SystemExit(1)\n"
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519',
 '-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes',
 '-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1',
 '-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204',
 '/usr/bin/timeout --foreground 15s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=30,creationflags=subprocess.CREATE_NO_WINDOW)
try:result=json.loads(p.stdout)
except Exception as e:result=dict(status='NATIVE_PREVIEW_STOP_PRESERVE',error_type=type(e).__name__,exit_code=p.returncode,production_changed=False,automatic_retry=False)
if revision=='r2':result['original_stop_receipt_preserved']=True
O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n')
print(json.dumps(result));raise SystemExit(0 if result['status']=='NATIVE_LINUX_MAINTENANCE_TEMPLATE_PREVIEW_PASS'else 1)
