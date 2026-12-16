from pathlib import Path
import json
B=Path(__file__).resolve().parents[1]
D=B/'docs/verification/local-development-20261210'
assert json.loads((D/'RESIDENT-HISTORY-COMPILE-RESOURCE-r3.json').read_bytes())['status']=='PASS'
p=B/'tools/local-development/static-admin.py';s=p.read_text(encoding='utf-8');needle="'docs/verification/local-baseline-20261209/RESIDENT-HISTORY-LOCAL-R1-COMPILE.json'";assert s.count(needle)==1;s=s.replace(needle,needle+",'docs/verification/local-baseline-20261209/RESIDENT-HISTORY-LOCAL-R3-COMPILE.json'");p.write_text(s,encoding='utf-8')
p=B/'tools/local-development/switch-admin-resident-history.py';s=p.read_text(encoding='utf-8')
for old,new in [('RESIDENT-HISTORY-LOCAL-R1-COMPILE.json','RESIDENT-HISTORY-LOCAL-R3-COMPILE.json'),('RESIDENT-HISTORY-COMPILE-RESOURCE-r1.json','RESIDENT-HISTORY-COMPILE-RESOURCE-r3.json'),("else:assert state['safe_reason']=='HOST_MEMORY_RESERVE_LOST'and not(root/'STOP').exists()", "else:assert state['safe_reason']in ['HOST_MEMORY_RESERVE_LOST','EXPLICIT_STOP_OR_EXPIRY']and not(root/'STOP').exists() and read(D/'RESIDENT-HISTORY-COMPILE-LOCAL-PAUSE.json')['status']=='ISOLATED_LOCAL_SERVICES_PAUSED_SAME_DATABASE'")]:assert old in s;s=s.replace(old,new)
p.write_text(s,encoding='utf-8');print('PASS_LOCAL_COMPILE_BOUND_TO_GUARDED_SWITCH')
