"""Bounded offline checks; SQLite memory only, never native services or providers."""
from pathlib import Path
import json,os,re,subprocess,sys
r=Path(__file__).resolve().parents[1];group,run=sys.argv[1:];assert re.fullmatch('r[1-9][0-9]*',run)
out=r/'docs/verification/activity-records-20261204-r1';out.mkdir(parents=True,exist_ok=True)
report=out/(group+'-'+run+'.json');assert not report.exists()
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext']
sql=php+sum((['-d','extension='+v]for v in ['pdo_sqlite','mbstring','gd','fileinfo','openssl','curl','xmlwriter']),[])
node='C:/Program Files/nodejs/node.exe';env={k:v for k,v in os.environ.items()if not k.startswith('OROCONNECT_')};jobs=[]
if group=='focused':jobs=[('AdministrativeRecordsTest',sql+['backend/tests/AdministrativeRecordsTest.php'],r)]
elif group=='php':
 for name in ['AdministrativeRecordsTest','DocumentAutomationTest','ServiceAnalyticsCompletionTest','DocumentPhysicalPaymentTest','DocumentCatalogPdfTest']:
  jobs.append((name,sql+['backend/tests/'+name+'.php'],r))
 for path in ['backend/services/AdministrativeAnalytics.php','backend/services/AdministrativeRecordService.php','backend/services/UnifiedAnalytics.php','backend/controllers/UnifiedServicesController.php','backend/controllers/ResidentController.php','backend/controllers/MasterlistExportController.php','backend/services/MasterlistExportService.php','backend/routes/api.php','backend/tests/AdministrativeRecordsTest.php']:
  jobs.append(('syntax-'+Path(path).stem,php+['-l',path],r))
elif group=='admin':
 jobs.append(('mounted',[node,'node_modules/vitest/vitest.mjs','run','src/pages/ServiceAnalytics.race.test.jsx','src/pages/DefenseDashboard.race.test.jsx','src/admin/residents/ResidentRecords.race.test.jsx','src/admin/residents/ResidentVisibility.race.test.jsx','src/admin/residents/DefenseResidents.race.test.jsx','src/admin/documents/DocumentQueue.race.test.jsx','src/pages/DocumentPhysicalPayment.race.test.jsx','--maxWorkers=1'],r/'frontend'))
 jobs.append(('lint',[node,'node_modules/eslint/bin/eslint.js','src/pages/Dashboard.jsx','src/pages/DashboardNotices.jsx','src/pages/ServiceAnalytics.jsx','src/pages/Residents.jsx','src/pages/reportingPeriod.js','src/admin/residents/ResidentRecords.jsx','src/admin/residents/ResidentRecords.race.test.jsx','src/pages/DefenseDashboard.race.test.jsx','src/test/analyticsFixture.js'],r/'frontend'))
else:raise SystemExit('UNKNOWN_GROUP')
results=[]
for name,args,cwd in jobs:
 logname=group+'-'+run+'-'+name+'.txt'
 with (out/logname).open('x',encoding='utf-8')as log:
  try:code=subprocess.run(args,cwd=cwd,env=env,stdout=log,stderr=subprocess.STDOUT,timeout=180).returncode
  except subprocess.TimeoutExpired:code='TIMEOUT'
 results.append({'name':name,'exit_code':code,'output':logname});report.write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8');print(json.dumps(results[-1]),flush=True)
raise SystemExit(any(v['exit_code']!=0 for v in results))
