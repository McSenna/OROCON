from pathlib import Path
B=Path(__file__).resolve().parents[1]
s=(B/'tools/build-resident-history-local.cjs').read_text(encoding='utf-8')
for old,new in [("latestLayout?'r7'","latestLayout?'r8'"),('RESIDENT-HISTORY-LOCAL-R1-COMPILE.json','RESIDENT-HISTORY-LOCAL-R2-COMPILE.json')]:assert old in s;s=s.replace(old,new)
with(B/'tools/build-resident-history-followup-local.cjs').open('x',encoding='utf-8')as f:f.write(s)
s=(B/'tools/local-development/run-resident-history-compile.py').read_text(encoding='utf-8')
for old,new in [('RESIDENT-HISTORY-COMPILE-RESOURCE-r1.json','RESIDENT-HISTORY-COMPILE-RESOURCE-r2.json'),('RESIDENT-HISTORY-COMPILE-r1.log','RESIDENT-HISTORY-COMPILE-r2.log'),('build-resident-history-local.cjs','build-resident-history-followup-local.cjs'),('--max-old-space-size=384','--max-old-space-size=256'),("CI='1',EXPO_OFFLINE", "CI='1',RAYON_NUM_THREADS='1',EXPO_OFFLINE")]:assert old in s;s=s.replace(old,new)
with(B/'tools/local-development/run-resident-history-followup-compile.py').open('x',encoding='utf-8')as f:f.write(s)
print('LOWER_HEAP_SINGLE_NATIVE_WORKER_COMPILE_PREPARED_PRIOR_STOP_PRESERVED')
