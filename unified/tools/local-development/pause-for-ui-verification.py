"""Graceful owned-local pause to free RAM;no reset,seed,production or user-app stop."""
from pathlib import Path
import hashlib,json,os,time
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'LOCAL-UI-MEMORY-PAUSE.json'
assert not O.exists(),'PRESERVE_EXISTING_LOCAL_PAUSE'
S=D/'LOCAL-SERVICES.json';state=json.loads(S.read_text());assert state['status']=='LOCALHOST_ONLY_READY','OWNED_READY_LOCAL_SESSION_REQUIRED'
root=Path(state['private_root']);assert root.parent==Path(os.environ['TEMP'])and root.name.startswith('oroconnect-unified-local-')and root.resolve()==root and not root.is_junction(),'OWNED_PRIVATE_LOCAL_ROOT_REQUIRED'
config=root/'configuration.json';pin=hashlib.sha256(config.read_bytes()).hexdigest();c=json.loads(config.read_text())
assert c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['environment']=='isolated-development'and c['db_host']=='127.0.0.1'and c['db_port']==33975,'FICTIONAL_ONLY_REQUIRED'
stop=root/'STOP';assert not stop.exists(),'EXISTING_STOP_REQUEST_PRESERVE'
stop.write_text('EXPLICIT_LOCAL_UI_MEMORY_PAUSE_NO_RESET\n',encoding='ascii')
end=time.monotonic()+40
while time.monotonic()<end:
 if json.loads(S.read_text())['status']=='LOCAL_SERVICES_CLOSED_PRESERVE':break
 time.sleep(.25)
else:raise RuntimeError('OWNED_LOCAL_CLOSURE_UNCONFIRMED')
stop.rename(root/'STOP-UI-MEMORY-PAUSE.PRESERVED.txt')
assert hashlib.sha256(config.read_bytes()).hexdigest()==pin,'LOCAL_CONFIGURATION_CHANGED'
report={'status':'OWNED_LOCAL_SERVICES_PAUSED_FOR_BOUNDED_UI_CHECKS','graceful_local_database_shutdown':True,'existing_fictional_database_preserved':True,'configuration_unchanged':True,'database_reset':False,'production_changed':False,'user_applications_stopped':False,'resume':'tools/local-development/switch-admin-local-r2.py after verified r2 compilation'}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report))
