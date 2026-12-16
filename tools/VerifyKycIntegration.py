"""Offline checks only. Does not launch a lab, open a DB or contact a provider."""
import json
import os
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[1]
REPO=ROOT.parents[1]
REPORT=ROOT/'reports/module01b-genuine-integration'
PHP='C:/xampp/php/php.exe'
env={**os.environ,'CI':'1','EXPO_NO_TELEMETRY':'1','EXPO_OFFLINE':'1','EXPO_NO_DOTENV':'1',
     'EXPO_PUBLIC_MODULE01B_SYNTHETIC_CAPTURE':'1','EXPO_PUBLIC_MODULE01A_INTEGRATION':'0'}

def run(name,cmd,cwd=ROOT,timeout=240):
    try:
        p=subprocess.run(cmd,cwd=cwd,env=env,capture_output=True,text=True,timeout=timeout)
        result={'command':cmd,'exit_code':p.returncode}
        output=p.stdout+p.stderr
    except subprocess.TimeoutExpired as e:
        result={'command':cmd,'exit_code':None,'status':'TIMEOUT_NOT_PASS'}
        captured=(e.stdout or b'')+(e.stderr or b'') if isinstance(e.stdout or e.stderr,bytes) else (e.stdout or '')+(e.stderr or '')
        output=(captured.decode('utf-8',errors='replace') if isinstance(captured,bytes) else captured)+'\n'+str(e)
    (REPORT/(name+'.json')).write_text(json.dumps(result,indent=2)+'\n')
    (REPORT/(name+'.txt')).write_text(output,encoding='utf-8')
    print(name+': '+str(result['exit_code']),flush=True)
    return result

def main():
    import sys
    mode=sys.argv[1]
    if mode=='php':
        old=json.loads((ROOT/'reports/module01b-capabilities/PHP-REGRESSIONS.json').read_text())
        results=[]
        for r in old:
            result=run('PHP-'+r['test'],r['command'],REPO)
            results.append({'test':r['test'],**result})
        for name in ['KycPolicyProfileTest.php']:
            cmd=[PHP,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=gd','-d','extension=fileinfo','-d','extension=openssl',str(ROOT/'backend/tests'/name)]
            results.append({'test':name,**run('PHP-'+name,cmd)})
        (REPORT/'PHP-REGRESSIONS.json').write_text(json.dumps(results,indent=2)+'\n')
        syntax=[]
        files=list((ROOT/'backend/services/kyc').glob('*.php'))+[ROOT/'backend/tests'/x for x in ['KycPolicyProfileTest.php','KycPersistenceNativeTest.php']]
        for f in files:
            p=subprocess.run([PHP,'-n','-l',str(f)],capture_output=True,text=True,timeout=15)
            syntax.append({'path':str(f.relative_to(REPO)),'exit_code':p.returncode,'output':p.stdout+p.stderr})
        (REPORT/'PHP-SYNTAX.json').write_text(json.dumps(syntax,indent=2)+'\n')
        print('PHP_SYNTAX_FAILURES='+str(sum(r['exit_code']!=0 for r in syntax)))
    elif mode=='mobile-tests':
        mobile=ROOT/'mobile'
        tests=sorted(str(p.relative_to(mobile)) for p in (mobile/'tests').rglob('*') if p.is_file() and p.name.endswith(('.test.cjs','.test.js','.test.mjs')))
        if not tests:raise RuntimeError('NO_MOBILE_TEST_FILES')
        run('MOBILE-TESTS-BOUNDED-WORKERS',['node','--test','--test-concurrency=2',*tests],mobile,600)
    elif mode=='mobile':
        mobile=ROOT/'mobile'
        run('MOBILE-TESTS',['node','--test'],mobile)
        run('TYPESCRIPT',['node','node_modules/typescript/bin/tsc','--noEmit'],mobile)
        run('LINT',['node','node_modules/eslint/bin/eslint.js','src/features/kycFoundation','tests/kycNativeFlow.test.cjs','app.config.js'],mobile)
        run('DEPENDENCIES',['node','node_modules/expo/bin/cli','install','--check'],mobile)
        run('ANDROID-EXPORT',['node','node_modules/expo/bin/cli','export','--platform','android','--output-dir',str(REPORT/'android-export')],mobile,360)
    else:raise ValueError('Unknown offline verification mode')

if __name__=='__main__':main()
