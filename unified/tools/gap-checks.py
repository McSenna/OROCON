"""Focused offline checks; no native DB, server, cloud, build or resource polling."""
from pathlib import Path
import subprocess,json,sys,os,time
r=Path(__file__).resolve().parents[1];php='C:/xampp/php/php.exe';node='C:/Program Files/nodejs/node.exe'
group=sys.argv[1];out=r/'docs/verification'/('gap-'+group+'-'+time.strftime('%Y%m%d-%H%M%S')+'-'+os.urandom(3).hex());out.mkdir(exist_ok=False)
results=[]
def run(name,args,cwd=r,timeout=150):
    with (out/(name+'.txt')).open('xb') as f:
        try: code=subprocess.run(list(map(str,args)),cwd=cwd,stdout=f,stderr=subprocess.STDOUT,timeout=timeout).returncode
        except subprocess.TimeoutExpired: code='TIMEOUT'
    results.append({'name':name,'exit_code':code,'status':'PASS' if code==0 else 'FAIL'})
    (out/'RESULTS.json').write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8');print(json.dumps(results[-1]),flush=True)
base=[php,'-n','-d','extension_dir=C:/xampp/php/ext']
pure=base+['-d','extension=mbstring','-d','extension=gd','-d','extension=fileinfo','-d','extension=openssl']
sql=pure+['-d','extension=pdo_sqlite','-d','extension=curl']
if group=='quality':run('quality',pure+[r/'backend/tests/DocumentImageQualityTest.php'])
elif group=='quality-attestation':run('quality-attestation',sql+[r/'backend/tests/DocumentQualityAttestationTest.php'])
elif group=='authority':
    for name in ['RegistrationCompletionTest','RegistrationDefinitiveTest','approval/PolicyTest','KycPolicyProfileTest']:
        run(name.replace('/','-'),pure+[r/('backend/tests/'+name+'.php')])
elif group=='exchanges':run('exchanges',sql+[r/'backend/tests/TrustedExchangeGapTest.php'])
elif group=='ledger-expiry':run('ledger-expiry',sql+[r/'backend/tests/LedgerExpiryGapTest.php'])
elif group=='legacy-models':
    for name in ['RegistrationApprovalInterleavingTest','RegistrationApprovalSyntheticTest']:
        run(name,pure+[r/('backend/tests/'+name+'.php')])
elif group=='upload-scope':run('upload-scope',[node,r/'tools/check-upload.cjs'])
elif group=='syntax':
    failures=[];checked=0
    for folder in ['backend/controllers','backend/services','backend/migrations','tools','backend/integration']:
        for p in (r/folder).rglob('*.php'):
            v=subprocess.run([php,'-n','-l',str(p)],capture_output=True,text=True,timeout=20);checked+=1
            if v.returncode:failures.append({'path':p.relative_to(r).as_posix(),'output':v.stdout+v.stderr})
    (out/'SYNTAX.json').write_text(json.dumps({'files':checked,'failures':failures},indent=2)+'\n',encoding='utf-8')
    results.append({'name':'php-syntax','exit_code':1 if failures else 0,'files':checked,'status':'FAIL' if failures else 'PASS'})
    (out/'RESULTS.json').write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8');print(json.dumps(results[-1]),flush=True)
elif group=='assistant':run('assistant',sql+[r/'backend/tests/ServiceAssistantCompletionTest.php'])
elif group=='mobile':run('mobile',[node,'--test','--test-concurrency=1','tests/registrationIntakeCapturePolicy.test.cjs','tests/registrationIntakeCaptureState.test.cjs','tests/registrationIntakeCaptureFiles.test.cjs','tests/registrationIntakeCaptureScreens.test.cjs','tests/module01aIntegration.test.cjs','tests/imageQualityFeedback.test.cjs','tests/assistantConversation.test.cjs','tests/sensitiveLifecycle.test.cjs'],r/'mobile')
elif group=='types':run('types',[node,'--max-old-space-size=384',r/'mobile/node_modules/typescript/bin/tsc','--noEmit'],r/'mobile')
elif group=='frontend':run('frontend',[node,r/'frontend/node_modules/vitest/vitest.mjs','run','src/pages/DocumentFinance.race.test.jsx','src/pages/ServiceAnalytics.race.test.jsx','src/admin/documents/WalkInDocumentModal.race.test.jsx','--maxWorkers=1','--configLoader=runner'],r/'frontend')
elif group=='php-regression':
    for name in ['RegistrationIntakeFieldPolicyTest','RegistrationIntakeJsonTest','RegistrationIntakeEvidenceBoundaryTest','DocumentEligibilityCompletionTest','DocumentCatalogPdfTest','ServiceAnalyticsCompletionTest','UnifiedServicesCompletionTest']:
        run(name,(pure if name in ['RegistrationIntakeFieldPolicyTest','RegistrationIntakeJsonTest','RegistrationIntakeEvidenceBoundaryTest'] else sql)+[r/('backend/tests/'+name+'.php')])
elif group=='lint':
    run('mobile-lint',[node,r/'mobile/node_modules/eslint/bin/eslint.js','src/features/registrationIntake/imageQualityFeedback.ts','src/features/registrationIntake/captureImagePolicy.ts','src/features/registrationIntake/CaptureDraftProvider.tsx','src/features/module01aIntegration/client.ts','src/features/module01aIntegration/IntegrationScreen.tsx','src/features/module01aIntegration/AuthorizedTrialCapture.tsx','src/features/security/SensitiveScreen.tsx','src/screens/UnifiedServiceScreens.tsx','tests/imageQualityFeedback.test.cjs','tests/assistantConversation.test.cjs','tests/sensitiveLifecycle.test.cjs','tests/registrationIntakeCaptureScreens.test.cjs','tests/registrationIntakeCapturePolicy.test.cjs'],r/'mobile')
    run('admin-lint',[node,r/'frontend/node_modules/eslint/bin/eslint.js','src/pages/DocumentFinance.jsx','src/pages/DocumentFinance.race.test.jsx'],r/'frontend')
else:raise SystemExit('UNKNOWN_GROUP')
print(json.dumps({'report':out.relative_to(r).as_posix(),'services_started':0,'provider_calls':0,'production_calls':0}),flush=True)
raise SystemExit(1 if any(x['exit_code']!=0 for x in results) else 0)
