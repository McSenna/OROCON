"""Lightweight targeted checks only. Never calls a native lab, Expo build or provider."""
from pathlib import Path
import json,os,subprocess,sys,time
r=Path(__file__).resolve().parents[1];php='C:/xampp/php/php.exe';node='C:/Program Files/nodejs/node.exe'
group=sys.argv[1]if len(sys.argv)==2 else''
out=r/'docs/verification'/('engineering-'+group+'-'+time.strftime('%Y%m%d-%H%M%S')+'-'+os.urandom(3).hex());out.mkdir(exist_ok=False)
results=[]
def run(name,args,cwd=r,timeout=150):
    with(out/(name+'.txt')).open('xb')as f:
        try:code=subprocess.run(list(map(str,args)),cwd=cwd,stdout=f,stderr=subprocess.STDOUT,timeout=timeout).returncode
        except subprocess.TimeoutExpired:code='TIMEOUT'
    results.append({'name':name,'exit_code':code,'status':'PASS'if code==0 else'FAIL'})
    (out/'RESULTS.json').write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8')
    print(json.dumps(results[-1]),flush=True)
flags=[php,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_sqlite','-d','extension=mbstring','-d','extension=fileinfo','-d','extension=gd','-d','extension=openssl','-d','extension=curl']
if group=='policy':run('document-compliance',flags+[r/'backend/tests/DocumentComplianceTest.php'])
elif group=='eligibility':run('document-eligibility',flags+[r/'backend/tests/DocumentEligibilityCompletionTest.php'])
elif group=='catalogue-pdf':run('catalogue-pdf',flags+[r/'backend/tests/DocumentCatalogPdfTest.php'])
elif group=='analytics':run('analytics',flags+[r/'backend/tests/ServiceAnalyticsCompletionTest.php'])
elif group=='assistant':run('assistant',flags+[r/'backend/tests/ServiceAssistantCompletionTest.php'])
elif group=='services-regression':run('services-regression',flags+[r/'backend/tests/UnifiedServicesCompletionTest.php'])
elif group=='php-current':
    for name in ['DocumentEligibilityCompletionTest','DocumentCatalogPdfTest','ServiceAnalyticsCompletionTest','ServiceAssistantCompletionTest','UnifiedServicesCompletionTest']:
        run(name,flags+[r/('backend/tests/'+name+'.php')])
elif group=='privacy-current':run('privacy-current',[node,'--test','--test-concurrency=1','tests/sensitiveLifecycle.test.cjs','tests/assistantConversation.test.cjs','tests/paymentScreen.test.cjs'],r/'mobile')
elif group=='upload-scope':run('upload-scope',[node,r/'tools/check-upload.cjs'])
elif group=='mobile':
    run('mobile-targeted',[node,'--test','--test-concurrency=1','tests/sensitiveLifecycle.test.cjs','tests/unifiedSecurity.test.cjs','tests/paymentScreen.test.cjs','tests/paymentPdf.test.cjs','tests/documentNavigation.test.cjs','tests/documentWorkflow.test.cjs','tests/documentPurposeWorkflow.test.cjs','tests/formsPhase4.test.cjs','tests/assistantConversation.test.cjs'],r/'mobile')
elif group=='types':run('mobile-typescript',[node,'--max-old-space-size=384',r/'mobile/node_modules/typescript/bin/tsc','--noEmit'],r/'mobile')
elif group=='frontend':run('admin-targeted',[node,r/'frontend/node_modules/vitest/vitest.mjs','run','src/pages/DocumentFinance.race.test.jsx','src/pages/ServiceAnalytics.race.test.jsx','src/admin/documents/WalkInDocumentModal.race.test.jsx','--maxWorkers=1','--configLoader=runner'],r/'frontend')
elif group=='a1':
    run('field-policy',[php,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring',r/'backend/tests/RegistrationIntakeFieldPolicyTest.php'])
    run('strict-json',[php,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring',r/'backend/tests/RegistrationIntakeJsonTest.php'])
    for name in ['DocumentCreateLockingTest','DocumentStatusHistoryTest','DocumentWorkflowTransactionGuardTest','finance-transaction-guards']:
        run(name,[php,'-n',r/('backend/tests/'+name+'.php')])
elif group=='harness':run('offline-harness-guards',[sys.executable,'-B',r/'tools/registration-harness-tests.py'])
elif group=='lint':
    run('mobile-changed-lint',[node,r/'mobile/node_modules/eslint/bin/eslint.js','src/screens/RequestDocumentScreen.tsx','src/screens/UnifiedServiceScreens.tsx','src/features/security/SensitiveScreen.tsx','src/navigation/AppNavigator.tsx','src/types/document.ts','tests/assistantConversation.test.cjs','tests/sensitiveLifecycle.test.cjs','tests/formsPhase4.test.cjs','tests/documentNavigation.test.cjs'],r/'mobile')
    run('admin-changed-lint',[node,r/'frontend/node_modules/eslint/bin/eslint.js','src/pages/DocumentFinance.jsx','src/pages/DocumentFinance.race.test.jsx','src/pages/ServiceAnalytics.jsx','src/pages/ServiceAnalytics.race.test.jsx','src/admin/documents/WalkInDocumentModal.jsx','src/admin/documents/WalkInDocumentModal.race.test.jsx','src/admin/documents/DocumentDetailModal.jsx'],r/'frontend')
elif group=='syntax':
    failures=[];checked=0
    for folder in ['backend/controllers','backend/services','backend/migrations','tools']:
        for p in (r/folder).rglob('*.php'):
            v=subprocess.run([php,'-n','-l',str(p)],capture_output=True,text=True,timeout=20);checked+=1
            if v.returncode:failures.append({'path':p.relative_to(r).as_posix(),'output':v.stdout+v.stderr})
    (out/'SYNTAX.json').write_text(json.dumps({'files':checked,'failures':failures},indent=2)+'\n',encoding='utf-8')
    results.append({'name':'php-syntax','exit_code':1 if failures else 0,'status':'FAIL'if failures else'PASS','files':checked})
    (out/'RESULTS.json').write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8')
else:raise SystemExit('Unknown focused check group')
print(json.dumps({'report':out.relative_to(r).as_posix(),'services_started':False,'production_calls':0}),flush=True)
raise SystemExit(1 if any(x['exit_code']!=0 for x in results)else 0)
