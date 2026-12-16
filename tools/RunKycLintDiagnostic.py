"""Serial ESLint diagnostic after native/export children have stopped."""
import hashlib,json,os,subprocess,time,sys
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];HOST=ROOT/'.build/kyc-recovery-host';REPORT=ROOT/'reports/module01b-build-recovery'
command=['node','node_modules/eslint/bin/eslint.js','--debug','--cache','--cache-location','.eslintcache-kyc-recovery','App.tsx','src/features/kycFoundation','tests/kycTransport.test.cjs','tests/kycIntegratedScreen.test.cjs']
handoff='--handoff' in sys.argv
if handoff:command+=['src/features/module01aIntegration/IntegrationScreen.tsx','tests/kycRegistrationHandoff.test.cjs']
label='HANDOFF-LINT-SERIAL' if handoff else 'LINT-SERIAL-DIAGNOSTIC'
files=[HOST/'App.tsx',*list((HOST/'src/features/kycFoundation').glob('*.ts')),*list((HOST/'src/features/kycFoundation').glob('*.tsx')),HOST/'tests/kycTransport.test.cjs',HOST/'tests/kycIntegratedScreen.test.cjs']
if handoff:files += [HOST/'src/features/module01aIntegration/IntegrationScreen.tsx',HOST/'tests/kycRegistrationHandoff.test.cjs']
pins={p.relative_to(HOST).as_posix():hashlib.sha256(p.read_bytes()).hexdigest() for p in files}
start=time.monotonic();code=None;timed=False
with (REPORT/(label+'.txt')).open('xb') as log:
    try:code=subprocess.run(command,cwd=HOST,env={**os.environ,'CI':'1'},stdout=log,stderr=log,timeout=240,creationflags=subprocess.CREATE_NO_WINDOW).returncode
    except subprocess.TimeoutExpired:timed=True
assert all(hashlib.sha256((HOST/name).read_bytes()).hexdigest()==pin for name,pin in pins.items())
r={'command':command,'exit_code':code,'timed_out':timed,'seconds':round(time.monotonic()-start,2),'native_build_running':False,'metro_export_running':False,'actual_final_source':True,'source_sha256':pins}
(REPORT/(label+'.json')).write_text(json.dumps(r,indent=2)+'\n');print(json.dumps(r));raise SystemExit(code if code is not None else 1)
