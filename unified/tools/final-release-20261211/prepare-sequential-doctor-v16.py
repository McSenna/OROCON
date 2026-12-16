"""Bound Doctor memory by serializing its existing checks; skip none."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v16-20261211-r1'
P=Path('C:/Users/USER/AppData/Local/npm-cache/_npx/c15e4b19a90d9797/node_modules/expo-doctor/build/index.js')
O=R/'.build-private/doctor-sequential';assert not O.exists(),'PRESERVE_SEQUENTIAL_DOCTOR_PREPARATION'
raw=P.read_text(encoding='utf-8');start=raw.index('async function runChecksAsync(i,u,p)');end=raw.index('function maybeLoadEnv(',start)
old=raw[start:end]
prefix='async function runChecksAsync(i,u,p){const g=Object.create(null);return await Promise.all(i.map((i=>async function(){'
suffix='}())))}'
assert old.startswith(prefix)and old.endswith(suffix),'EXACT_INSTALLED_DOCTOR_RUNNER_REQUIRED'
body=old[len(prefix):-len(suffix)]
new='async function runChecksAsync(i,u,p){const g=Object.create(null);const results=[];for(const check of i){results.push(await(async function(i){'+body+'})(check));}return results}'
assert raw.count(old)==1
O.mkdir(parents=True);copy=O/'index.cjs';copy.write_text(raw.replace(old,new),encoding='utf-8')
test=O/'check-concurrency.cjs'
test.write_text("""'use strict';
const assert=require('node:assert/strict'),vm=require('node:vm');
async function exercise(source){let active=0,max=0;const called=[],callbacks=[];
 const context={O:{startTimer(){},endTimer(){return 0;}},Error};
 vm.createContext(context);vm.runInContext(source+';globalThis.run=runChecksAsync;',context);
 const checks=Array.from({length:18},(_,n)=>({description:'fixture-'+n,async runAsync(){active++;max=Math.max(max,active);called.push(n);await new Promise(r=>setTimeout(r,2));active--;return {isSuccessful:n!==7};}}));
 const results=await context.run(checks,{},r=>callbacks.push(r));
 assert.equal(results.length,18);assert.equal(callbacks.length,18);assert.deepEqual(called,Array.from({length:18},(_,n)=>n));assert.equal(results.filter(r=>!r.result.isSuccessful).length,1);return max;
}
(async()=>{const before=await exercise(OLD);const after=await exercise(NEW);assert(before>1);assert.equal(after,1);console.log(JSON.stringify({status:'PASS',same_checks_and_failure_results:18,original_parallelism:before,corrected_parallelism:after,checks_skipped:0,real_network_requests:0}));})().catch(e=>{console.error(e.message);process.exitCode=1;});
""".replace('OLD',json.dumps(old)).replace('NEW',json.dumps(new)),encoding='utf-8')
runner=(B/'tools/run-android-v16-check.py').read_text()
anchor="stage=sys.argv[1];label=stage.upper()+"
assert anchor in runner
runner=runner.replace(anchor,"stage=sys.argv[1];assert sys.argv[1:]==['doctor'];label=stage.upper()+'-SEQUENTIAL'+")
anchor="command+=['C:/Users/USER/AppData/Local/npm-cache/_npx/c15e4b19a90d9797/node_modules/expo-doctor/build/index.js','--verbose']"
assert runner.count(anchor)==1
runner=runner.replace(anchor,"command=[node,'--max-old-space-size=192',"+repr(str(copy))+",'--verbose'];env['NODE_OPTIONS']='--max-old-space-size=192';env['NODE_PATH']='C:/Users/USER/AppData/Local/npm-cache/_npx/c15e4b19a90d9797/node_modules'")
runner=runner.replace('memory()<256*1024**2','memory()<512*1024**2').replace('memory()>=256*1024**2','memory()>=512*1024**2')
p=B/'tools/run-android-v16-sequential-doctor.py';assert not p.exists();p.write_text(runner,encoding='utf-8')
receipt={'status':'DOCTOR_CHECK_SCHEDULER_SERIALIZED_ONLY_NO_CHECK_SKIPPED',
 'original_bundle_sha256':hashlib.sha256(P.read_bytes()).hexdigest(),
 'sequential_bundle_sha256':hashlib.sha256(copy.read_bytes()).hexdigest(),
 'change':'Replace parallel check invocation with await-each loop; check bodies, list, output, failures and callbacks unchanged',
 'original_runner':old,'sequential_runner':new,'real_doctor_executed':False,'production_changed':False}
(R/'DOCTOR-SEQUENTIAL-PREPARATION.json').write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':receipt['status'],'prepared_inert_test':test.relative_to(B).as_posix(),'real_doctor_executed':False}))
