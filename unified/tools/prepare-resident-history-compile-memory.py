"""Pause only our isolated services and compile with native allocator headroom."""
from pathlib import Path
import json,os,time
B=Path(__file__).resolve().parents[1];D=B/'docs/verification/local-development-20261210'
state_path=D/'LOCAL-SERVICES.json';state=json.loads(state_path.read_bytes());root=Path(state['private_root']);assert root.parent==Path(os.environ['TEMP']) and root.name=='oroconnect-unified-local-7e54f43fd73875f0'
c=json.loads((root/'configuration.json').read_bytes());assert c['environment']=='isolated-development' and c['db_port']==33975 and c['production_enabled'] is False and c['provider_dispatch_enabled'] is False
O=D/'RESIDENT-HISTORY-COMPILE-LOCAL-PAUSE.json';assert not O.exists()
if state['status']!='LOCAL_SERVICES_CLOSED_PRESERVE':
 assert state['status']=='LOCALHOST_ONLY_RUNNING_READINESS_PENDING' and not(root/'STOP').exists();(root/'STOP').write_text('OWNED_LOCAL_COMPILE_MEMORY_PAUSE_NO_RESET\n',encoding='ascii')
 for _ in range(90):
  if json.loads(state_path.read_bytes())['status']=='LOCAL_SERVICES_CLOSED_PRESERVE':break
  time.sleep(.5)
 else:raise RuntimeError('OWNED_LOCAL_STOP_UNCONFIRMED')
 (root/'STOP').rename(root/'RESIDENT-HISTORY-COMPILE-STOP.PRESERVED.txt')
O.write_text(json.dumps({'status':'ISOLATED_LOCAL_SERVICES_PAUSED_SAME_DATABASE','database_reset':False,'production_changed':False})+'\n')
s=(B/'tools/build-resident-history-followup-local.cjs').read_text(encoding='utf-8')
for old,new in [("latestLayout?'r8'","latestLayout?'r9'"),('RESIDENT-HISTORY-LOCAL-R2-COMPILE.json','RESIDENT-HISTORY-LOCAL-R3-COMPILE.json')]:assert old in s;s=s.replace(old,new)
with(B/'tools/build-resident-history-memory-local.cjs').open('x',encoding='utf-8')as f:f.write(s)
s=(B/'tools/local-development/run-resident-history-followup-compile.py').read_text(encoding='utf-8')
for old,new in [('RESIDENT-HISTORY-COMPILE-RESOURCE-r2.json','RESIDENT-HISTORY-COMPILE-RESOURCE-r3.json'),('RESIDENT-HISTORY-COMPILE-r2.log','RESIDENT-HISTORY-COMPILE-r3.log'),('build-resident-history-followup-local.cjs','build-resident-history-memory-local.cjs'),('memory()>=256*1024**2','memory()>=384*1024**2'),('limit.job_memory=768*1024**2','limit.job_memory=1024*1024**2')]:assert old in s;s=s.replace(old,new)
with(B/'tools/local-development/run-resident-history-memory-compile.py').open('x',encoding='utf-8')as f:f.write(s)
print('OWNED_LOCAL_SERVICES_PAUSED_NATIVE_HEADROOM_CORRECTION_PREPARED')
