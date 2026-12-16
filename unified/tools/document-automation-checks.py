"""Offline document checks only: no MySQL driver, listeners, build or provider."""
from pathlib import Path
import json, os, re, subprocess, sys

r = Path(__file__).resolve().parents[1]
group, run = sys.argv[1:]
assert re.fullmatch(r'r[1-9][0-9]*', run)
out = r / 'docs/verification/document-automation-20261204-r1'
out.mkdir(parents=True, exist_ok=True)
report = out / (group + '-' + run + '.json')
if report.exists():
    raise SystemExit('PRESERVE_EXISTING_REPORT')
php = ['C:/xampp/php/php.exe', '-n', '-d', 'extension_dir=C:/xampp/php/ext']
sql = php + sum((['-d', 'extension=' + v] for v in ['pdo_sqlite', 'mbstring', 'gd', 'fileinfo', 'openssl', 'curl']), [])
node = 'C:/Program Files/nodejs/node.exe'
env = {k:v for k,v in os.environ.items() if not k.startswith('OROCONNECT_')}
jobs = []
if group == 'focused':
    jobs.append(('DocumentAutomationTest',sql+['backend/tests/DocumentAutomationTest.php'],r))
elif group == 'php':
    for v in ['DocumentAutomationTest','DocumentEligibilityCompletionTest','DocumentCatalogPdfTest','DocumentPhysicalPaymentTest','DocumentCashierWorkflowTest','DocumentCashierExportTest','UnifiedServicesCompletionTest','ServiceAnalyticsCompletionTest','TrustedExchangeGapTest']:
        if (r / ('backend/tests/' + v + '.php')).exists():
            jobs.append((v, sql + ['backend/tests/' + v + '.php'], r))
    jobs.append(('strict-json', php + ['backend/tests/RegistrationIntakeJsonTest.php'], r))
    jobs.append(('create-locking', php + ['-d','extension=mbstring','backend/tests/DocumentCreateLockingTest.php'], r))
    for v in ['DocumentServicePolicy','DocumentComplianceService','DocumentResidentProfile','DocumentPolicyEligibilitySource','DocumentEligibilityService','DocumentWorkflowService','DocumentPickupNotification','DocumentServiceCatalog','DocumentQueueService','SMSService']:
        jobs.append(('syntax-'+v, php+['-l','backend/services/'+v+'.php'],r))
    jobs.append(('syntax-controller',php+['-l','backend/controllers/DocumentController.php'],r))
elif group == 'admin':
    jobs.append(('mounted', [node,'node_modules/vitest/vitest.mjs','run','src/admin/documents/DocumentQueue.race.test.jsx','src/admin/documents/DocumentAutomation.race.test.jsx','src/pages/DocumentFinance.race.test.jsx','src/pages/DocumentPhysicalPayment.race.test.jsx','--maxWorkers=1'],r/'frontend'))
    jobs.append(('lint',[node,'node_modules/eslint/bin/eslint.js','src/admin/documents/DocumentDetailModal.jsx','src/admin/documents/DocumentQueue.jsx','src/pages/DocumentFinance.jsx','src/admin/documents/DocumentAutomation.race.test.jsx'],r/'frontend'))
elif group == 'mobile':
    jobs.append(('tests',[node,'--test','--test-concurrency=1','tests/documentNavigation.test.cjs','tests/documentWorkflow.test.cjs','tests/documentPurposeWorkflow.test.cjs','tests/documentStatusHistory.test.cjs','tests/unifiedSecurity.test.cjs','tests/releaseBuildConfig.test.cjs'],r/'mobile'))
    jobs.append(('typescript',[node,'node_modules/typescript/bin/tsc','--noEmit'],r/'mobile'))
    jobs.append(('lint',[node,'node_modules/eslint/bin/eslint.js','src/screens/RequestDocumentScreen.tsx','tests/documentNavigation.test.cjs'],r/'mobile'))
else:
    raise SystemExit('UNKNOWN_GROUP')
results=[]
for name,args,cwd in jobs:
    logname=group+'-'+run+'-'+name+'.txt'
    with (out/logname).open('x',encoding='utf-8') as log:
        try: code=subprocess.run(args,cwd=cwd,env=env,stdout=log,stderr=subprocess.STDOUT,timeout=150).returncode
        except subprocess.TimeoutExpired: code='TIMEOUT'
    results.append({'name':name,'exit_code':code,'output':logname})
    report.write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8')
    print(json.dumps(results[-1]),flush=True)
raise SystemExit(any(v['exit_code']!=0 for v in results))
