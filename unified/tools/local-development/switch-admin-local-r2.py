"""Explicit local compiled-UI refresh; preserve the existing fictional database.

Gracefully closes the owned local session,selects verified assets and starts the
same DB with its no-init resume config. No seed,migration,reset,LAN or production.
"""
from pathlib import Path
import hashlib,http.client,json,os,subprocess,sys,time
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'LOCAL-ADMIN-REDESIGN-R2-READINESS.json'
assert not O.exists(),'PRESERVE_LOCAL_REFRESH_RECEIPT'
state_path=D/'LOCAL-SERVICES.json';state=json.loads(state_path.read_text());root=Path(state['private_root'])
assert root.parent==Path(os.environ['TEMP'])and root.name.startswith('oroconnect-unified-local-')and root.resolve()==root and not root.is_junction(),'OWNED_PRIVATE_ROOT_REQUIRED'
config=root/'configuration.json';config_pin=hashlib.sha256(config.read_bytes()).hexdigest();c=json.loads(config.read_text())
assert c['environment']=='isolated-development'and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'and c['db_host']=='127.0.0.1'and c['db_port']==33975,'EXISTING_FICTIONAL_DATABASE_REQUIRED'
accounts=root/'LOCAL-ACCOUNTS.PRIVATE.txt';accounts_pin=hashlib.sha256(accounts.read_bytes()).hexdigest()
assert(root/'my-resume-r2.ini').is_file()and'init-file='not in(root/'my-resume-r2.ini').read_text(),'NO_INIT_RESUME_REQUIRED'
compile_name='docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-R2-COMPILE.json';compiled=json.loads((B/compile_name).read_text())
assert compiled['api']=='http://127.0.0.1:33939/api/index.php'and compiled['production_changed']is False,'LOCAL_COMPILE_REQUIRED'
output=(B/compiled['output_directory']).resolve();assert output.is_relative_to((B/'frontend/.build-private').resolve()),'LOCAL_COMPILED_ROOT_REQUIRED'
assert hashlib.sha256((output/'index.html').read_bytes()).hexdigest()==compiled['index_sha256']
for asset in compiled['assets']:assert hashlib.sha256((output/asset['route'].lstrip('/')).read_bytes()).hexdigest()==asset['sha256']
assert json.loads((B/'docs/verification/local-baseline-20261209/frontend-operational-redesign-followup/RESULT.json').read_text())['status']=='PASS','LOCAL_REGRESSION_REQUIRED'
assert json.loads((B/'docs/verification/admin-complete-visual-20261209/r20-BOUNDED-RESULT.json').read_text())['status']=='PASS','LOCAL_VISUAL_REQUIRED'
assert (B/'docs/verification/admin-complete-visual-20261209/r18/REVIEWED-RESULT.json').is_file(),'FULL_ADMIN_VISUAL_REVIEW_REQUIRED'
assert state['status']in ['LOCALHOST_ONLY_READY','LOCAL_SERVICES_CLOSED_PRESERVE'],'KNOWN_OWNED_SESSION_REQUIRED'
attempt=root/('admin-redesign-r2-'+time.strftime('%Y%m%dT%H%M%SZ',time.gmtime()));attempt.mkdir()
(attempt/'before-state.json').write_bytes(state_path.read_bytes())
selection=D/'LOCAL-ADMIN-ASSETS.json';assert not selection.exists(),'PRESERVE_EXISTING_LOCAL_ASSET_SELECTION'
if state['status']!='LOCAL_SERVICES_CLOSED_PRESERVE':
 stop=root/'STOP';assert not stop.exists(),'EXISTING_STOP_REQUEST_PRESERVE'
 stop.write_text('EXPLICIT_LOCAL_COMPILED_UI_REFRESH_NO_DATABASE_RESET\n',encoding='ascii')
 end=time.monotonic()+40
 while time.monotonic()<end:
  if json.loads(state_path.read_text())['status']=='LOCAL_SERVICES_CLOSED_PRESERVE':break
  time.sleep(.25)
 else:raise RuntimeError('OWNED_LOCAL_SESSION_CLOSURE_UNCONFIRMED')
 stop.rename(attempt/'STOP-REQUEST.PRESERVED.txt')
selection.write_text(json.dumps({'receipt':compile_name,'receipt_sha256':hashlib.sha256((B/compile_name).read_bytes()).hexdigest(),'production_changed':False},indent=2)+'\n',encoding='utf-8')
p=subprocess.run([sys.executable,'-I','-S','-B',str(Path(__file__).with_name('serve-localhost.py')),'--start'],capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
assert p.returncode==0,'LOCAL_SESSION_START_STOP_PRESERVE'
end=time.monotonic()+50
while time.monotonic()<end:
 try:
  connection=http.client.HTTPConnection('127.0.0.1',33940,timeout=2);connection.request('GET','/login');r=connection.getresponse();raw=r.read();connection.close()
  if r.status==200 and hashlib.sha256(raw).hexdigest()==compiled['index_sha256']:break
 except(OSError,TimeoutError):pass
 time.sleep(.5)
else:raise RuntimeError('LOCAL_REDESIGNED_INDEX_NOT_VERIFIED')
for asset in compiled['assets']:
 connection=http.client.HTTPConnection('127.0.0.1',33940,timeout=5);connection.request('GET',asset['route']);r=connection.getresponse();raw=r.read();connection.close()
 assert r.status==200 and hashlib.sha256(raw).hexdigest()==asset['sha256'],'LOCAL_REDESIGNED_ASSET_NOT_VERIFIED'
connection=http.client.HTTPConnection('127.0.0.1',33939,timeout=5);connection.request('GET','/api/index.php/csrf-token');r=connection.getresponse();body=json.loads(r.read());connection.close()
assert r.status==200 and isinstance(body.get('data',{}).get('csrf_token'),str),'NORMAL_LOCAL_AUTH_BOUNDARY_REQUIRED'
assert hashlib.sha256(config.read_bytes()).hexdigest()==config_pin and hashlib.sha256(accounts.read_bytes()).hexdigest()==accounts_pin,'CONFIG_OR_PRIVATE_ACCOUNTS_CHANGED'
s=json.loads(state_path.read_text());assert s['status']=='LOCALHOST_ONLY_RUNNING_READINESS_PENDING','OWNED_SERVICES_NOT_READY'
s.update(status='LOCALHOST_ONLY_READY',readiness_receipt=O.relative_to(B).as_posix(),compiled_admin_receipt=compile_name)
state_path.write_text(json.dumps(s,indent=2)+'\n',encoding='utf-8')
report={'status':'LOCAL_REDESIGNED_ADMIN_READY','admin_url':'http://127.0.0.1:33940/login','compiled_receipt':compile_name,'index_and_all_public_asset_hashes_match':True,
 'normal_csrf_endpoint':200,'existing_private_accounts_and_configuration_unchanged':True,'existing_fictional_database_preserved':True,
 'database_reset':False,'seed_executed':False,'migration_executed':False,'production_changed':False,'new_eas_builds':0,'native_android_runtime_tested':False}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report))
