"""Local pure/SQLite/mounted regressions only; no native DB, HTTP, build or providers."""
from pathlib import Path
import json, os, re, subprocess, sys
r=Path(__file__).resolve().parents[1]
group,run=sys.argv[1:];assert re.fullmatch('r[1-9][0-9]*',run)
out=r/'docs/verification/final-integration-20261206-r1'
report=out/(group+'-'+run+'.json');assert not report.exists()
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext']
pure=php+['-d','extension=mbstring','-d','extension=gd','-d','extension=fileinfo','-d','extension=openssl','-d','extension=curl']
sql=pure+['-d','extension=pdo_sqlite']
node='C:/Program Files/nodejs/node.exe'
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_'))}
jobs=[]
if group=='backend':
    names=['RegistrationNoticeIntegrationTest','ComplaintAutomationTest','ComplaintReportingIntegrationTest','AppointmentAutomationTest','AppointmentReportingIntegrationTest','DocumentAutomationTest','DocumentPhysicalPaymentTest','DocumentEligibilityCompletionTest','AdministrativeRecordsTest','ServiceAnalyticsCompletionTest','ServiceAssistantCompletionTest','OroBotConversationTest']
    jobs=[(n,sql+['backend/tests/'+n+'.php'],r)for n in names]
elif group=='registration':
    names=['RegistrationIntakeJsonTest','RegistrationIntakeFieldPolicyTest','RegistrationCompletionTest','RegistrationIntakePersistenceDataTest','RegistrationIntakeEvidenceBoundaryTest','RegistrationIntakeCParserTest','RegistrationIntakeCEngineContractTest','RegistrationKycFoundationTest','approval/PolicyTest','approval/registration-adapters']
    jobs=[(n.replace('/','-'),pure+(['-d','disable_functions=proc_open']if n=='RegistrationIntakeCEngineContractTest'else[])+['backend/tests/'+n+'.php'],r)for n in names]
elif group=='integration':
    jobs=[('workflow',sql+['backend/tests/UnifiedWorkflowIntegrationTest.php'],r),('migration',pure+['backend/tests/UnifiedMigrationPlanTest.php'],r)]
elif group=='contract':
    jobs=[('engine',pure+['-d','disable_functions=proc_open','backend/tests/RegistrationIntakeCEngineContractTest.php'],r)]
elif group=='syntax':
    names=['backend/services/ResidentNotificationService.php','backend/services/RegistrationIntakeSubmissionService.php','backend/services/kyc/AutomaticApproval.php','backend/tests/RegistrationNoticeIntegrationTest.php','backend/tests/UnifiedWorkflowIntegrationTest.php','backend/tests/UnifiedMigrationPlanTest.php','backend/tests/RegistrationIntakeCEngineContractTest.php','tools/unified-services-native.php']
    jobs=[(Path(n).stem,php+['-l',n],r)for n in names]
elif group=='mobile':
    jobs=[('tests',[node,'--test'],r/'mobile'),('types',[node,'node_modules/typescript/bin/tsc','--noEmit'],r/'mobile'),('lint',[node,'node_modules/eslint/bin/eslint.js','src/features/security','tests/appWideScreenProtection.test.cjs','src/navigation/AppNavigator.tsx'],r/'mobile')]
elif group=='focused':
    jobs=[('tests',[node,'--test','tests/appWideScreenProtection.test.cjs','tests/sensitiveLifecycle.test.cjs'],r/'mobile')]
elif group=='admin':
    jobs=[('mounted',[node,'node_modules/vitest/vitest.mjs','run','--maxWorkers=1'],r/'frontend'),('lint',[node,'node_modules/eslint/bin/eslint.js','src/pages/Complaints.jsx','src/pages/ServiceAnalytics.jsx','src/pages/Documents.jsx','src/pages/Appointments.jsx'],r/'frontend')]
elif group=='auth':
    jobs=[('mounted',[node,'node_modules/vitest/vitest.mjs','run','src/api/csrf.race.test.jsx','src/api/unifiedEndpoint.test.js','--maxWorkers=1'],r/'frontend'),('lint',[node,'node_modules/eslint/bin/eslint.js','src/api/csrf.race.test.jsx'],r/'frontend')]
else:raise SystemExit('UNKNOWN_GROUP')
results=[]
for name,args,cwd in jobs:
    logname=group+'-'+run+'-'+name+'.txt'
    with(out/logname).open('x',encoding='utf-8')as log:
        try:code=subprocess.run(args,cwd=cwd,env=env,stdout=log,stderr=subprocess.STDOUT,timeout=420).returncode
        except subprocess.TimeoutExpired:code='TIMEOUT'
    results.append(dict(name=name,exit_code=code,output=logname))
    report.write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8')
    print(json.dumps(results[-1]),flush=True)
raise SystemExit(any(v['exit_code']!=0 for v in results))
