"""Offline Modules02-08 regression evidence; no server, external provider or DB service.

SQLite is memory-only. PHP tests create/delete only exclusive synthetic OS-temp
fixtures. Does not run the memory-gated MariaDB campaign or any older launcher.
"""
from pathlib import Path
import json, os, subprocess, sys, time

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'docs'/'verification'/('modules-completion-'+time.strftime('%Y%m%d-%H%M%S')+'-'+os.urandom(3).hex())
OUT.mkdir(exist_ok=False)
PHP='C:/xampp/php/php.exe'
NODE='C:/Program Files/nodejs/node.exe'
results=[]
def run(name,args,cwd=ROOT,timeout=180,env=None):
    with (OUT/(name+'.txt')).open('xb') as log:
        try:
            code=subprocess.run(list(map(str,args)),cwd=cwd,stdout=log,stderr=subprocess.STDOUT,timeout=timeout,env=env).returncode
        except subprocess.TimeoutExpired:
            code='TIMEOUT'
    result={'name':name,'exit_code':code,'status':'PASS' if code==0 else 'FAIL'}
    results.append(result)
    (OUT/'RESULTS.json').write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8')
    print(json.dumps(result),flush=True)

flags=[PHP,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_sqlite',
       '-d','extension=mbstring','-d','extension=fileinfo','-d','extension=gd','-d','extension=openssl']
if sys.argv[1:]==['--native-coverage-only']:
    run('services-sqlite',flags+[ROOT/'backend/tests/UnifiedServicesCompletionTest.php'])
    run('native-resource-console-guards',[sys.executable,'-B',ROOT/'tools/registration-harness-tests.py'])
    bad=[]
    paths=['backend/tests/UnifiedServicesCompletionTest.php','tools/unified-services-native.php','tools/registration-native.php']
    for name in paths:
        p=subprocess.run([PHP,'-n','-l',str(ROOT/name)],capture_output=True,text=True,timeout=20)
        if p.returncode:bad.append({'path':name,'output':p.stdout+p.stderr})
    (OUT/'SYNTAX.json').write_text(json.dumps({'files':len(paths),'failures':bad},indent=2)+'\n',encoding='utf-8')
    print(json.dumps({'report':str(OUT.relative_to(ROOT)),'syntax_files':len(paths),'syntax_failures':len(bad)}),flush=True)
    raise SystemExit(1 if bad or any(r['exit_code']!=0 for r in results) else 0)
if sys.argv[1:]==['--selection-only']:
    run('admin-selection',[NODE,ROOT/'frontend/node_modules/vitest/vitest.mjs','run',
        'src/pages/AdminSelection.race.test.jsx','--maxWorkers=1','--configLoader=runner'],ROOT/'frontend',180)
    raise SystemExit(0 if all(r['exit_code']==0 for r in results) else 1)
if sys.argv[1:] not in [[],['--browser-only']]: raise SystemExit('Unsupported test selection')
if sys.argv[1:]!=['--browser-only']:
    run('services-sqlite',flags+[ROOT/'backend/tests/UnifiedServicesCompletionTest.php'])
    for name in ['finance-transaction-guards','DocumentWorkflowTransactionGuardTest','DocumentCreateLockingTest','DocumentStatusHistoryTest']:
        run(name,[PHP,'-n',ROOT/('backend/tests/'+name+'.php')])
run('admin-mounted',[NODE,ROOT/'frontend/node_modules/vitest/vitest.mjs','run',
    'src/pages/DocumentFinance.race.test.jsx','src/pages/RegistrationIntakeReview.test.jsx',
    'src/api/unifiedEndpoint.test.js','--maxWorkers=1','--configLoader=runner'],ROOT/'frontend',240)
run('admin-lint-changed',[NODE,ROOT/'frontend/node_modules/eslint/bin/eslint.js','src/pages/DocumentFinance.jsx','src/pages/DocumentFinance.race.test.jsx'],ROOT/'frontend')
env=dict(os.environ);env['VITE_API_BASE_URL']='http://127.0.0.1:33939/api/index.php'
run('admin-build',[NODE,ROOT/'frontend/node_modules/vite/bin/vite.js','build','--mode','unified','--configLoader=runner'],ROOT/'frontend',240,env)
bad=[]
paths=['backend/services/DocumentLedgerInbox.php','backend/services/UnifiedServerAuthority.php',
       'backend/services/DocumentFinanceService.php','backend/services/ServiceAssistant.php',
       'backend/services/UnifiedAnalytics.php','backend/services/DocumentWorkflowService.php',
       'backend/controllers/UnifiedServicesController.php','backend/tests/UnifiedServicesCompletionTest.php',
       'tools/registration-native.php','tools/unified-services-native.php']
for name in paths:
    p=subprocess.run([PHP,'-n','-l',str(ROOT/name)],capture_output=True,text=True,timeout=20)
    if p.returncode:bad.append({'path':name,'output':p.stdout+p.stderr})
(OUT/'SYNTAX.json').write_text(json.dumps({'files':len(paths),'failures':bad},indent=2)+'\n',encoding='utf-8')
print(json.dumps({'report':str(OUT.relative_to(ROOT)),'syntax_files':len(paths),'syntax_failures':len(bad)}),flush=True)
raise SystemExit(1 if bad or any(r['exit_code']!=0 for r in results) else 0)
