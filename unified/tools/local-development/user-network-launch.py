"""Run the existing bounded local session under its verified Windows owner."""
from pathlib import Path
import csv,hashlib,json,os,subprocess,sys,time
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210'
assert len(sys.argv)==1
request=json.loads((D/'WINDOWS-OWNER-NETWORK-REQUEST.json').read_text());assert request['status']=='EXPLICIT_OWNER_NETWORK_LAUNCH_READY'and request['expires_at']>time.time()
sid=list(csv.reader(subprocess.check_output(['whoami','/user','/fo','csv','/nh'],text=True).splitlines()))[0][1]
assert hashlib.sha256(sid.encode()).hexdigest()==request['owner_sid_sha256'],'VERIFIED_REGULAR_WINDOWS_OWNER_REQUIRED'
for name,pin in request['source_sha256'].items():assert hashlib.sha256((B/name).read_bytes()).hexdigest()==pin,'OWNER_LAUNCH_SOURCE_CHANGED'
root=Path(request['private_root']);attempt=Path(request['attempt'])
assert root.parent==Path(os.environ['TEMP'])and root.name.startswith('oroconnect-unified-local-')and root.resolve()==root and attempt.parent==root and attempt.name.startswith('network-rebind-owner-')
raw=(root/'configuration.json').read_bytes();assert hashlib.sha256(raw).hexdigest()==request['configuration_sha256'];c=json.loads(raw)
assert c['environment']=='isolated-development'and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'and c['db_port']==33975
marker=attempt/'OWNER-LAUNCH-ATTEMPT.json'
with marker.open('x')as f:json.dump(dict(status='ONE_EXPLICIT_OWNER_SESSION_LAUNCH',time_utc=time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime()),automatic_retry=False),f)
with(attempt/'supervisor.log').open('xb')as log:
 p=subprocess.Popen([sys.executable,'-I','-S','-B',str(Path(__file__).with_name('session.py')),'--serve',str(root),str(attempt)],cwd=B,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
print(json.dumps(dict(status='REGULAR_OWNER_LOCAL_NETWORK_SESSION_STARTED',pid=p.pid,existing_database_and_accounts_preserved=True,firewall_changed=False,production_changed=False,new_eas_builds=0)))
