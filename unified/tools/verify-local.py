"""Explicit offline commands only. No services, MySQL driver, packages or providers."""
from pathlib import Path
import subprocess, json, hashlib, re, sys, os

root=Path(__file__).resolve().parents[1]
work=root.parent
php=Path(r'C:\xampp\php\php.exe')
node=Path(r'C:\Program Files\nodejs\node.exe')
reports=root/'docs'/'verification'
reports.mkdir(exist_ok=True)
results=json.loads((reports/'RESULTS.json').read_text()) if (reports/'RESULTS.json').exists() else []
session_results=[];run_id=os.urandom(6).hex()
def run(name,args,cwd=root,timeout=180,env=None):
    prior=[int(p.stem.rsplit('-r',1)[1]) for p in reports.glob(name+'-r*.txt')]
    attempt=1+max(prior,default=0);filename=name+'-r'+str(attempt)+'.txt'
    # Persistent, immediately visible output; no inherited PIPE can hide progress.
    try:
        with (reports/filename).open('xb')as f:
            p=subprocess.run([str(a) for a in args],cwd=cwd,env=env,stdout=f,stderr=subprocess.STDOUT,timeout=timeout)
            code=p.returncode
    except subprocess.TimeoutExpired:code='TIMEOUT'
    results.append({'name':name,'exit_code':code,'status':'PASS' if code==0 else 'FAIL','output':filename})
    session_results.append(results[-1])
    (reports/('RUN-'+group+'-'+run_id+'.json')).write_text(json.dumps(session_results,indent=2)+'\n',encoding='utf-8')
    print(json.dumps(results[-1]),flush=True)
    return code

group=sys.argv[1] if len(sys.argv)==2 else ''
if group=='php':
    # Copy policy-only tests so changed local composition, not old protected sources, is exercised.
    dest=root/'backend/tests/approval';dest.mkdir(exist_ok=True)
    for name in ('PolicyFixture.php','PolicyTest.php'):
        text=(work/'automatic-approval-20261202-r1/tests'/name).read_text(encoding='utf-8')
        text=text.replace("__DIR__.'/../src/ApprovalPolicy.php'","__DIR__.'/../../services/kyc/ApprovalPolicy.php'")
        (dest/name).write_text(text,encoding='utf-8',newline='\n')
    body=(work/'registration-completion-20261202-r1/tests/backend.test.php').read_text(encoding='utf-8')
    body=body.replace("__DIR__.'/../backend/", "__DIR__.'/../../services/kyc/")
    (dest/'registration-adapters.php').write_text(body,encoding='utf-8',newline='\n')
    args=[php,'-n','-d',r'extension_dir=C:\xampp\php\ext','-d','extension=mbstring','-d','extension=openssl','-d','extension=fileinfo']
    cases=['RegistrationIntakeFieldPolicyTest.php','RegistrationIntakeJsonTest.php','RegistrationIntakePersistenceDataTest.php',
           'RegistrationIntakeEvidenceBoundaryTest.php','RegistrationIntakeCParserTest.php','RegistrationIntakeCEngineContractTest.php',
           'RegistrationIntakeDTest.php','RegistrationIntakeETest.php','RegistrationKycFoundationTest.php','KycPolicyProfileTest.php',
           'KycHttpBoundaryTest.php','DocumentRequestCatalogTest.php','DocumentWorkflowDatabaseFreeSafetyTest.php',
           'DocumentWorkflowTransactionGuardTest.php','AppointmentCancellationPolicyTest.php','IdentityUploadBoundaryTest.php',
           'finance-transaction-guards.php','identity-encryption.php','approval/PolicyTest.php','approval/registration-adapters.php']
    for case in cases:run('php-'+Path(case).stem,args+[root/'backend/tests'/case])
    run('php-memory-integration',[php,'-n','-d',r'extension_dir=C:\xampp\php\ext','-d','extension=pdo_sqlite',root/'backend/tests/analytics-assistant.php'])
    changed=[]
    # Lint candidate PHP source without executing any bootstrap or test.
    for directory in ('services','config','controllers','helpers','migrations'):
        changed.extend(sorted((root/'backend'/directory).glob('*.php')))
    changed.extend(sorted((root/'backend/services/kyc').glob('*.php')))
    changed.extend([root/'backend/index.php',root/'backend/unified-router.php',root/'backend/integration/Profile.php',root/'backend/integration/router.php'])
    failures=[]
    for file in changed:
        p=subprocess.run([str(php),'-n','-l',str(file)],capture_output=True,text=True)
        if p.returncode:failures.append({'file':str(file.relative_to(root)),'output':p.stdout+p.stderr})
    (reports/'php-syntax.json').write_text(json.dumps({'files':len(changed),'failures':failures},indent=2)+'\n',encoding='utf-8')
    print(json.dumps({'syntax_files':len(changed),'failures':len(failures)}))
elif group=='mobile':
    cwd=root/'mobile'
    run('mobile-tests',[node,'--test','--test-concurrency=1'],cwd,timeout=240)
    run('mobile-typescript',[node,cwd/'node_modules/typescript/bin/tsc','--noEmit'],cwd)
    run('mobile-lint',[node,cwd/'node_modules/eslint/bin/eslint.js','.'],cwd)
elif group=='php-corrections':
    (root/'.codex-tmp/module01a-b2-20261129-r1').mkdir(parents=True,exist_ok=True)
    args=[php,'-n','-d',r'extension_dir=C:\xampp\php\ext','-d','extension=mbstring','-d','extension=openssl','-d','extension=fileinfo']
    for case,extra in [('RegistrationIntakeEvidenceBoundaryTest.php',[]),('RegistrationIntakeCEngineContractTest.php',['-d','disable_functions=proc_open']),('KycPolicyProfileTest.php',['-d','extension=gd']),('approval/PolicyTest.php',[])]:
        run('php-'+Path(case).stem,args+extra+[root/'backend/tests'/case])
elif group=='frontend':
    cwd=root/'frontend'
    run('frontend-targeted-tests',[node,cwd/'node_modules/vitest/vitest.mjs','run','src/api/unifiedEndpoint.test.js','src/pages/DocumentFinance.race.test.jsx','--maxWorkers=1'],cwd)
    run('frontend-changed-lint',[node,cwd/'node_modules/eslint/bin/eslint.js','src/pages/DocumentFinance.jsx','src/pages/ServiceAnalytics.jsx','src/api/axios.js','src/api/unifiedEndpoint.js','src/router/Router.jsx','src/constants/sidebarSections.js'],cwd)
elif group=='mobile-corrections':
    cwd=root/'mobile'
    files=['cloudStagingConfig','csrfTransport','kycCaptureScreen','kycDevelopmentIdentity','kycIntegratedScreen','kycNativeFlow','kycRegistrationHandoff','kycTransport','module01aFetchReceiver','module01aIntegration','registrationIntakeCaptureScreens','releaseBuildConfig','residentNotifications','sessionRecovery','stagingApiResolution','unifiedSecurity']
    run('mobile-affected-tests',[node,'--test','--test-concurrency=1',*[cwd/'tests'/(name+'.test.cjs') for name in files]],cwd,timeout=300)
    run('mobile-changed-lint',[node,cwd/'node_modules/eslint/bin/eslint.js','App.tsx','src/UnifiedApplication.tsx','src/config/api.ts','src/config/unifiedApi.ts','src/services/api.ts','src/navigation/AppNavigator.tsx','src/screens/UnifiedServiceScreens.tsx','src/screens/ServicesScreen.tsx','src/features/security','src/features/module01aIntegration/CapturedRegistrationScreen.tsx','src/features/kycFoundation/KycScreen.tsx'],cwd,timeout=180)
elif group=='final':
    cwd=root/'mobile'
    run('mobile-final-tests',[node,'--test','--test-concurrency=1'],cwd,timeout=600)
    run('mobile-final-typescript',[node,cwd/'node_modules/typescript/bin/tsc','--noEmit'],cwd)
    run('mobile-final-lint',[node,cwd/'node_modules/eslint/bin/eslint.js','.'],cwd,timeout=600)
    run('mobile-upload-scope',[node,root/'tools/check-upload.cjs'])
elif group=='bundles':
    cwd=root/'mobile';env=os.environ.copy()
    for key in list(env):
        if key.startswith(('OROCONNECT_','EXPO_PUBLIC_','EAS_BUILD_PROFILE','VITE_')):env.pop(key)
    env.update({'OROCONNECT_KYC_DEVELOPMENT_BUILD':'1','EAS_BUILD_PROFILE':'module01b-development','EXPO_PUBLIC_UNIFIED_LAB':'1',
        'EXPO_PUBLIC_UNIFIED_API_BASE':'http://127.0.0.1:33939/api/index.php','EXPO_NO_DOTENV':'1','EXPO_NO_TELEMETRY':'1','EXPO_OFFLINE':'1','CI':'1'})
    run('android-metro-hermes-export',[node,cwd/'node_modules/expo/bin/cli','export','--platform','android','--max-workers','1','--output-dir','.build/unified-android'],cwd,timeout=600,env=env)
    cwd=root/'frontend';env['VITE_API_BASE_URL']='http://127.0.0.1:33939/api/index.php'
    run('frontend-unified-build',[node,cwd/'node_modules/vite/bin/vite.js','build','--mode','unified'],cwd,timeout=300,env=env)
elif group in {'metro-recheck','registration-bundles'}:
    cwd=root/'mobile';env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_PUBLIC_','EAS_BUILD_PROFILE'))}
    env.update({'OROCONNECT_KYC_DEVELOPMENT_BUILD':'1','EAS_BUILD_PROFILE':'module01b-development','EXPO_PUBLIC_UNIFIED_LAB':'1',
        'EXPO_PUBLIC_UNIFIED_API_BASE':'http://127.0.0.1:33939/api/index.php','EXPO_NO_DOTENV':'1','EXPO_NO_TELEMETRY':'1','EXPO_OFFLINE':'1','CI':'1','NODE_OPTIONS':'--max-old-space-size=1024'})
    run('android-metro-hermes-export',[node,cwd/'node_modules/expo/bin/cli','export','--platform','android','--max-workers','1','--output-dir','.build/unified-android'],cwd,timeout=600,env=env)
    if group=='registration-bundles':
        cwd=root/'frontend'
        env={k:v for k,v in env.items()if not k.startswith('VITE_')}
        env['VITE_API_BASE_URL']='http://127.0.0.1:33939/api/index.php'
        run('frontend-unified-build',[node,cwd/'node_modules/vite/bin/vite.js','build','--mode','unified'],cwd,timeout=300,env=env)
elif group=='finish-mobile':
    cwd=root/'mobile'
    run('mobile-final-additions',[node,'--test','--test-concurrency=1','tests/paymentPdf.test.cjs','tests/paymentScreen.test.cjs','tests/unifiedMetroCache.test.cjs'],cwd)
    run('mobile-post-integration-typescript',[node,cwd/'node_modules/typescript/bin/tsc','--noEmit'],cwd)
    run('mobile-post-integration-lint',[node,cwd/'node_modules/eslint/bin/eslint.js','src/screens/UnifiedServiceScreens.tsx','src/screens/RequestDocumentScreen.tsx','src/features/payments/paymentPdf.ts','metro.config.js','tests/paymentPdf.test.cjs','tests/paymentScreen.test.cjs','tests/unifiedMetroCache.test.cjs'],cwd,timeout=600)
elif group=='lint-correction':
    cwd=root/'mobile'
    run('mobile-test-import-lint',[node,cwd/'node_modules/eslint/bin/eslint.js','tests/paymentPdf.test.cjs','tests/paymentScreen.test.cjs'],cwd,timeout=600)
elif group=='registration-mobile':
    cwd=root/'mobile'
    run('registration-mobile-full-tests',[node,'--test','--test-concurrency=1'],cwd,timeout=600)
    run('registration-mobile-typescript',[node,cwd/'node_modules/typescript/bin/tsc','--noEmit'],cwd,timeout=240)
    run('registration-mobile-lint',[node,cwd/'node_modules/eslint/bin/eslint.js','App.tsx','app.config.js','src/config/api.ts','src/config/unifiedApi.ts','src/features/module01aIntegration','src/features/registrationIntake','src/screens/RegistrationStatusScreen.tsx','src/navigation/AppNavigator.tsx','src/utils/registrationStatus.ts','tests/registrationGenuineRuntime.test.cjs','tests/module01aIntegration.test.cjs','tests/module01aFetchReceiver.test.cjs'],cwd,timeout=600)
elif group=='registration-frontend':
    cwd=root/'frontend'
    run('registration-admin-tests',[node,cwd/'node_modules/vitest/vitest.mjs','run','src/pages/RegistrationIntakeReview.test.jsx','src/pages/DocumentFinance.race.test.jsx','src/api/unifiedEndpoint.test.js','--maxWorkers=1'],cwd,timeout=240)
    run('registration-admin-lint',[node,cwd/'node_modules/eslint/bin/eslint.js','src/pages/RegistrationIntakeReview.jsx','src/api/axios.js','src/api/unifiedEndpoint.js','src/router/Router.jsx','src/constants/sidebarSections.js','vite.config.js','vitest.config.js','src/pages/RegistrationIntakeReview.test.jsx'],cwd,timeout=240)
elif group=='php-final':
    args=[php,'-n','-d',r'extension_dir=C:\xampp\php\ext','-d','extension=mbstring','-d','extension=openssl','-d','extension=fileinfo']
    for case in ['DocumentCreateLockingTest.php','finance-transaction-guards.php','identity-encryption.php']:
        run('php-final-'+Path(case).stem,args+[root/'backend/tests'/case])
    for case in ['analytics-assistant.php','activation-guard.php']:
        run('php-final-'+Path(case).stem,args+['-d','extension=pdo_sqlite',root/'backend/tests'/case])
    run('php-encrypted-image-storage',args+['-d','extension=gd',root/'backend/tests/encrypted-image-storage.php'])
    # Every changed/new PHP source and test is parsed, without executing bootstrap.
    baseline=json.loads((root/'docs/SOURCE-BASELINE.json').read_text())
    failures=[];checked=0
    for file in (root/'backend').rglob('*.php'):
        if any(p in {'vendor','node_modules','.codex-tmp'} for p in file.relative_to(root).parts):continue
        name=file.relative_to(root).as_posix();digest=hashlib.sha256(file.read_bytes()).hexdigest()
        if baseline.get(name)==digest:continue
        p=subprocess.run([str(php),'-n','-l',str(file)],capture_output=True,text=True);checked+=1
        if p.returncode:failures.append({'path':name,'output':p.stdout+p.stderr})
    (reports/'php-final-syntax.json').write_text(json.dumps({'files':checked,'failures':failures},indent=2)+'\n',encoding='utf-8')
    print(json.dumps({'changed_php_syntax_files':checked,'failures':len(failures)}))
else:raise SystemExit('Select php, mobile or frontend; no server launcher is included.')
