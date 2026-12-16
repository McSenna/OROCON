"""Targeted new-profile and unchanged-security regressions, no lab or DB start."""
import json,os,subprocess,sys,time
from pathlib import Path
from ApkResourceRecovery import ROOT,REPO,REPORT,OLD,SOURCE,save
from NativeAcceptanceBuild import environment

def execute(label,cmd,cwd,e,bound):
    start=time.monotonic()
    with (REPORT/(label+'.txt')).open('xb') as f:
        r=subprocess.run(cmd,cwd=cwd,env=e,stdout=f,stderr=f,timeout=bound,creationflags=subprocess.CREATE_NO_WINDOW)
    v={'label':label,'command':cmd,'exit_code':r.returncode,'seconds':round(time.monotonic()-start,2)}
    print(json.dumps(v),flush=True);return v
def main():
    e=environment();e.pop('OROCONNECT_KYC_DEVELOPMENT_BUILD',None);e.pop('EAS_BUILD_PROFILE',None)
    # Existing helper created paths inside the previous private writable area,
    # but does not reset caches or rewrite the sealed reports/source.
    e['OROCONNECT_TEST_REPOSITORY_ROOT']=str(REPO)
    php=json.loads((OLD/'PHP-RESULTS.json').read_text(encoding='utf-8'))
    selected={'RegistrationKycFoundationTest.php','RegistrationKycCapabilitiesTest.php','KycPolicyProfileTest.php','KycAwsSdkTest.php','KycHttpBoundaryTest.php'}
    results=[]
    for row in php['regressions']:
        if row['test'] in selected:results.append(execute(row['test'],row['command'],REPO,e,120))
    tests=['kycDevelopmentIdentity.test.cjs','kycFoundation.test.cjs','kycNativeFlow.test.cjs','kycTransport.test.cjs','kycIntegratedScreen.test.cjs','kycRegistrationHandoff.test.cjs']
    results.append(execute('MOBILE-TARGETED',['node','--test','--test-concurrency=1',*[str(Path('tests')/n) for n in tests]],SOURCE,e,360))
    results.append(execute('CONFIG-TARGETED',['node','--test',str(ROOT/'tools/apk-completion/config.test.cjs')],ROOT,e,60))
    save('TARGETED-RESULTS.json',{'commands':results,'database_started':False,'provider_calls':0,'production_calls':0,'historical_full_suites_not_rerun':True})
    return int(any(r['exit_code']!=0 for r in results))
if __name__=='__main__':raise SystemExit(main())
