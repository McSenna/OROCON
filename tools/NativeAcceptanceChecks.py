"""Fresh offline regressions, preserving all historical checkpoint outputs."""
import importlib.util,json,os,subprocess,sys,time
from pathlib import Path
from NativeAcceptanceBuild import ROOT,HOST,REPORT,environment,daemons
PHP='C:/xampp/php/php.exe';REPO=ROOT.parents[1]
def execute(name,cmd,cwd,env,bound):
    with (REPORT/(name+'.txt')).open('xb') as log:
        start=time.monotonic();p=subprocess.Popen(cmd,cwd=cwd,env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
        try:code=p.wait(timeout=bound);timed=False
        except subprocess.TimeoutExpired:
            p.terminate();p.wait(timeout=20);code=None;timed=True
    return {'name':name,'command':cmd,'exit_code':code,'timed_out':timed,'seconds':round(time.monotonic()-start,2)}
def php():
    e=environment();e['AWS_EC2_METADATA_DISABLED']='true';results=[]
    rows=json.loads((ROOT/'reports/module01b-build-recovery/PHP-REGRESSIONS.json').read_text())
    for i,row in enumerate(rows):
        r=execute('PHP-'+str(i+1).zfill(2),row['command'],REPO,e,120);r['test']=row['test'];results.append(r)
        print(row['test'],r['exit_code'],flush=True)
    syntax=[]
    for row in json.loads((ROOT/'reports/module01b-build-recovery/PHP-SYNTAX.json').read_text()):
        r=subprocess.run([PHP,'-n','-l',str(ROOT/row['path'])],cwd=ROOT,env=e,capture_output=True,text=True,timeout=30)
        syntax.append({'path':row['path'],'exit_code':r.returncode,'output':r.stdout+r.stderr})
    (REPORT/'PHP-RESULTS.json').write_text(json.dumps({'regressions':results,'syntax':syntax,'network_calls':0,'sdk_reinstalled':False},indent=2))
    return int(any(r['exit_code']!=0 for r in results+syntax))
def suite_environment():
    # Config tests select their own build profile. A native build flag inherited
    # from the build harness would intentionally trip their conflicting-profile
    # guard before the branch the test is meant to exercise.
    e=environment()
    e.pop('OROCONNECT_KYC_DEVELOPMENT_BUILD',None)
    e.pop('EAS_BUILD_PROFILE',None)
    return e

def mobile():
    assert not daemons(),'PRIVATE_GRADLE_STILL_RUNNING'
    e=environment();e['OROCONNECT_TEST_REPOSITORY_ROOT']=str(REPO)
    prior=REPORT/'MOBILE-RESULTS.json'
    assert prior.exists() and not (REPORT/'MOBILE-RESULTS-R1.json').exists()
    with (REPORT/'MOBILE-RESULTS-R1.json').open('xb') as f:f.write(prior.read_bytes())
    commands=[('MOBILE-FULL-R2',['node','--test','--test-concurrency=2',*[str(p.relative_to(HOST)) for p in sorted((HOST/'tests').glob('*.test.cjs'))]],900),
      ('MOBILE-TYPES',['node','node_modules/typescript/bin/tsc','--noEmit'],240),
      ('MOBILE-LINT',['node','node_modules/eslint/bin/eslint.js','--cache','--cache-location',str(ROOT/'.build/native-acceptance-private/eslint-cache'),'App.tsx','app.config.js','src/features/kycFoundation','src/features/module01aIntegration/IntegrationScreen.tsx','tests/kycTransport.test.cjs','tests/kycIntegratedScreen.test.cjs','tests/kycRegistrationHandoff.test.cjs','tests/kycDevelopmentIdentity.test.cjs'],240),
      ('MOBILE-ALIGNMENT',['node','node_modules/expo/bin/cli','install','--check'],180),
      ('MOBILE-HERMES',['node','node_modules/expo/bin/cli','export','--platform','android','--output-dir','dist-native-acceptance','--max-workers','1','--source-maps'],900)]
    results=[]
    for name,cmd,bound in commands:
        selected=suite_environment() if name=='MOBILE-FULL-R2' else e
        selected['OROCONNECT_TEST_REPOSITORY_ROOT']=str(REPO)
        r=execute(name,cmd,HOST,selected,bound);results.append(r);print(json.dumps(r),flush=True)
        (REPORT/'MOBILE-RESULTS.json').write_text(json.dumps(results,indent=2))
        if r['exit_code']!=0:return 1
    assert 'KYC_PRIVATE_METRO_CACHE_CONFIG_LOADED' in (REPORT/'MOBILE-HERMES.txt').read_text(errors='replace')
    return 0
def database():
    assert not daemons(),'PRIVATE_GRADLE_STILL_RUNNING'
    # Reuse the exact previously verified unit-fixture ownership and graceful
    # mysqladmin checks. Change only its report destination at composition time;
    # never rewrite the old helper or restart a consumed acceptance launcher.
    e=environment();os.environ.clear();os.environ.update(e)
    spec=importlib.util.spec_from_file_location('existing_kyc_database_unit_fixture',ROOT/'tools/RunKycTransportTests.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m);m.REPORT=REPORT;m.main()
    r=json.loads((REPORT/'DATABASE-RESULT.json').read_text())
    return int(r.get('test_exit_code')!=0 or r.get('http_exit_code')!=0 or r.get('final_exit_code')!=0 or r.get('graceful_shutdown_exit_code')!=0 or r.get('cleanup')!='OWNED_DATABASE_STOPPED')
def configuration():
    r=execute('PROVIDER-DEFAULT-DENY',[sys.executable,str(ROOT/'tools/ValidateKycProviderConfig.py'),'--config',str(ROOT/'configuration/provider-readiness.disabled.json')],ROOT,environment(),30)
    r['expected_exit_code']=2;r['default_deny_verified']=r['exit_code']==2 and not r['timed_out']
    (REPORT/'PROVIDER-DEFAULT-DENY.json').write_text(json.dumps(r,indent=2));print(json.dumps(r))
    return int(not r['default_deny_verified'])
if __name__=='__main__':raise SystemExit({'php':php,'mobile':mobile,'database':database,'configuration':configuration}[sys.argv[1]]())
