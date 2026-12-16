"""Full development regression using physically private pinned dependencies."""
import ctypes,json,os,subprocess,time,sys
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];HOST=ROOT/'.build/kyc-recovery-host';REPORT=ROOT/'reports/module01b-build-recovery'
def main():
    assert not HOST.is_junction() and not (HOST/'node_modules').is_junction()
    env={**os.environ,'CI':'1','EXPO_OFFLINE':'1','EXPO_NO_DOTENV':'1','EXPO_NO_TELEMETRY':'1','OROCONNECT_TEST_REPOSITORY_ROOT':str(ROOT.parents[1]),'EXPO_PUBLIC_MODULE01B_KYC_TRANSPORT':'1'}
    tasks=[('MOBILE-FULL',['node','--test','--test-concurrency=2',*[str(p.relative_to(HOST)) for p in sorted((HOST/'tests').glob('*.test.cjs'))]],900),
      ('MOBILE-TYPES',['node','node_modules/typescript/bin/tsc','--noEmit'],240),
      ('MOBILE-LINT',['node','node_modules/eslint/bin/eslint.js','--cache','--cache-location','.eslintcache-kyc-recovery','App.tsx','src/features/kycFoundation','src/features/module01aIntegration/IntegrationScreen.tsx','tests/kycTransport.test.cjs','tests/kycIntegratedScreen.test.cjs','tests/kycRegistrationHandoff.test.cjs'],180),
      ('MOBILE-ALIGNMENT',['node','node_modules/expo/bin/cli','install','--check'],180),
      ('MOBILE-HERMES',['node','node_modules/expo/bin/cli','export','--platform','android','--output-dir','dist-kyc-recovery-handoff' if '--handoff' in sys.argv else 'dist-kyc-recovery-final' if '--final' in sys.argv else 'dist-kyc-recovery','--max-workers','1','--source-maps'],900)]
    prefix='HANDOFF-' if '--handoff' in sys.argv else 'FINAL-' if '--final' in sys.argv else ''
    results=[]
    for name,cmd,bound in tasks:
        name=prefix+name
        with (REPORT/(name+'.txt')).open('xb') as log:
            start=time.monotonic();p=subprocess.Popen(cmd,cwd=HOST,env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
            (REPORT/(name+'-PROCESS.json')).write_text(json.dumps({'pid':p.pid,'command':cmd,'test_file_count':len(list((HOST/'tests').glob('*.test.cjs'))),'timeout_seconds':bound},indent=2)+'\n')
            try:code=p.wait(timeout=bound);timed=False
            except subprocess.TimeoutExpired:
                # Only this owned automated Node child; no database, acceptance
                # session, production process or dependency service is touched.
                p.terminate();p.wait(timeout=20);code=None;timed=True
        r={'name':name,'command':cmd,'exit_code':code,'timed_out':timed,'seconds':round(time.monotonic()-start,2)};results.append(r)
        (REPORT/(prefix+'MOBILE-RESULTS.json')).write_text(json.dumps(results,indent=2)+'\n');print(json.dumps(r),flush=True)
    return int(any(r['exit_code']!=0 for r in results))
if __name__=='__main__':raise SystemExit(main())
