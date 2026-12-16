"""One bounded local compile/switch; preserve fictional DB, accounts and prior UI."""
from pathlib import Path
import hashlib,http.client,json,os,subprocess,sys,time
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210'
assert sys.argv[1:]in [[],['--continue-before-compile']]
continued=bool(sys.argv[1:]);revision='r2'if continued else'r1'
O=D/('RESIDENT-LINKS-LOCAL-REFRESH-'+revision+'.json');assert not O.exists(),'PRESERVE_LOCAL_REFRESH'
state_path=D/'LOCAL-SERVICES.json';read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
state=read(state_path);root=Path(state['private_root'])
assert root.parent==Path(os.environ['TEMP'])and root.name=='oroconnect-unified-local-7e54f43fd73875f0'and root.resolve()==root and not root.is_junction()
c=read(root/'configuration.json');assert c['environment']=='isolated-development'and c['db_port']==33975 and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'
config_pin=sha(root/'configuration.json');accounts_pin=sha(root/'LOCAL-ACCOUNTS.PRIVATE.txt')
selection=D/'LOCAL-ADMIN-ASSETS.json';before=selection.read_bytes();old=json.loads(before)
assert old['receipt']=='docs/verification/local-baseline-20261209/RESIDENT-HISTORY-LOCAL-R3-COMPILE.json'and sha(B/old['receipt'])==old['receipt_sha256']
assert state['status']in ['LOCALHOST_ONLY_RUNNING_READINESS_PENDING','LOCALHOST_ONLY_READY','LOCAL_SERVICES_CLOSED_PRESERVE']
if continued:
 prior=read(D/'RESIDENT-LINKS-LOCAL-REFRESH-r1.json')
 assert prior['stop_code']=='JSONDecodeError'and prior['compile_pass']is False and prior['local_assets_selected']is False
 assert not(D/'RESIDENT-LINKS-COMPILE-RESOURCE-r1.json').exists()and not(D/'RESIDENT-LINKS-COMPILE-r1.log').exists()
 assert state['status']=='LOCAL_SERVICES_CLOSED_PRESERVE'and state['safe_reason']=='EXPLICIT_STOP_OR_EXPIRY'
 stop=root/'STOP';assert stop.read_text(encoding='ascii')=='OWNED_LOCAL_RESIDENT_LINKS_COMPILE_PAUSE_NO_RESET\n'
 stop.rename(root/'resident-links-local-refresh-r1/STOP-REQUEST.PRESERVED.txt')
attempt=root/('resident-links-local-refresh-'+revision);attempt.mkdir();(attempt/'ASSET-SELECTION-BEFORE.json').write_bytes(before)
report={'status':'STOP_PRESERVE','compile_pass':False,'local_assets_selected':False,'local_services_resumed':False,'database_reset':False,'production_changed':False,'new_eas_builds':0}
paused=False
def get(path):
 con=http.client.HTTPConnection('127.0.0.1',33940,timeout=3)
 try:con.request('GET',path);r=con.getresponse();return r.status,r.read(4194305)
 finally:con.close()
try:
 if state['status']!='LOCAL_SERVICES_CLOSED_PRESERVE':
  stop=root/'STOP';assert not stop.exists();stop.write_text('OWNED_LOCAL_RESIDENT_LINKS_COMPILE_PAUSE_NO_RESET\n',encoding='ascii')
  end=time.monotonic()+45
  while time.monotonic()<end:
   if read(state_path)['status']=='LOCAL_SERVICES_CLOSED_PRESERVE':break
   time.sleep(.25)
  else:raise RuntimeError('OWNED_LOCAL_SHUTDOWN_UNCONFIRMED')
  stop.rename(attempt/'STOP-REQUEST.PRESERVED.txt')
 else:assert state['safe_reason']in ['HOST_MEMORY_RESERVE_LOST','EXPLICIT_STOP_OR_EXPIRY']and not(root/'STOP').exists()
 paused=True
 print('OWNED_LOCAL_SERVICES_PAUSED_DATABASE_PRESERVED',flush=True)
 run=subprocess.run([sys.executable,'-I','-S','-B',str(Path(__file__).with_name('run-resident-links-compile.py'))],cwd=B,capture_output=True,timeout=270,creationflags=subprocess.CREATE_NO_WINDOW)
 (attempt/'COMPILE-OUTPUT.log').write_bytes(run.stdout+run.stderr)
 assert run.returncode==0,'LOCAL_COMPILE_FAILED_PRESERVE_NO_RETRY'
 name='docs/verification/local-baseline-20261209/RESIDENT-HISTORY-LINKS-LOCAL-COMPILE.json';compiled=read(B/name)
 assert compiled['api']=='http://127.0.0.1:33939/api/index.php'and compiled['local_only_fictional_identity_interfaces']is True and compiled['backend_policy_activated']is False
 output=(B/compiled['output_directory']).resolve();assert output.is_relative_to((B/'frontend/.build-private').resolve())and sha(output/'index.html')==compiled['index_sha256']
 for asset in compiled['assets']:assert sha(output/asset['route'].lstrip('/'))==asset['sha256']
 assert read(D/'RESIDENT-LINKS-COMPILE-RESOURCE-r1.json')['status']=='PASS'
 report['compile_pass']=True
 p=Path(__file__).with_name('static-admin.py');s=p.read_text(encoding='utf-8');needle=repr(old['receipt']);assert s.count(needle)==1 and repr(name)not in s
 (attempt/'STATIC-ADMIN-BEFORE.py').write_bytes(p.read_bytes());p.write_text(s.replace(needle,needle+','+repr(name)),encoding='utf-8')
 selection.write_text(json.dumps({'receipt':name,'receipt_sha256':sha(B/name),'production_changed':False,'local_fictional_identity_only':True},indent=2)+'\n')
 report['local_assets_selected']=True
except Exception as e:
 report['stop_code']=str(e)if str(e).replace('_','').isalnum()else type(e).__name__
finally:
 if paused and read(state_path)['status']=='LOCAL_SERVICES_CLOSED_PRESERVE':
  run=subprocess.run([sys.executable,'-I','-S','-B',str(Path(__file__).with_name('serve-localhost.py')),'--start'],cwd=B,capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
  (attempt/'RESUME-OUTPUT.log').write_bytes(run.stdout+run.stderr)
  if run.returncode==0:
   target=read(B/read(selection)['receipt']);end=time.monotonic()+40
   while time.monotonic()<end:
    try:
     code,raw=get('/login')
     if code==200 and hashlib.sha256(raw).hexdigest()==target['index_sha256']:
      report['local_services_resumed']=True;break
    except OSError:pass
    time.sleep(.25)
 report['private_configuration_unchanged']=sha(root/'configuration.json')==config_pin
 report['existing_private_accounts_unchanged']=sha(root/'LOCAL-ACCOUNTS.PRIVATE.txt')==accounts_pin
 if report['compile_pass']and report['local_assets_selected']and report['local_services_resumed']and report['private_configuration_unchanged']and report['existing_private_accounts_unchanged']:
  report['status']='LOCAL_COMPILED_RESIDENT_LINKS_READY_BROWSER_ACCEPTANCE_PENDING'
 O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report),flush=True)
raise SystemExit(0 if report['status']!='STOP_PRESERVE'else 1)
