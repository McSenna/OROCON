"""SQLite/pure/mounted tests only. No native DB, HTTP lab, build or provider calls."""
from pathlib import Path
import json,os,re,subprocess,sys
r=Path(__file__).resolve().parents[1];group,run=sys.argv[1:];assert re.fullmatch('r[1-9][0-9]*',run)
out=r/'docs/verification/complaint-automation-20261205-r1';report=out/(group+'-'+run+'.json');assert not report.exists()
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext']
sql=php+sum((['-d','extension='+v]for v in ['pdo_sqlite','mbstring','gd','fileinfo','openssl','curl']),[])
node='C:/Program Files/nodejs/node.exe';env={k:v for k,v in os.environ.items()if not k.startswith('OROCONNECT_')};jobs=[]
if group=='backend':
 for name in ['ComplaintAutomationTest','ComplaintReportingIntegrationTest','AppointmentAutomationTest','AppointmentReportingIntegrationTest','OroBotConversationTest','DocumentPhysicalPaymentTest','AdministrativeRecordsTest','ServiceAssistantCompletionTest']:
  jobs.append((name,sql+['backend/tests/'+name+'.php'],r))
 for p in ['backend/services/ComplaintWorkflowService.php','backend/services/ComplaintEvidenceService.php','backend/services/ResidentNotificationService.php','backend/services/SMSService.php','backend/services/RegistrationIntakeJson.php','backend/services/AdministrativeRecordService.php','backend/services/OroBotConversation.php','backend/controllers/ComplaintController.php','backend/migrations/ComplaintLifecycleSchema.php','backend/tests/ComplaintAutomationTest.php','backend/tests/ComplaintReportingIntegrationTest.php']:
  jobs.append(('syntax-'+Path(p).stem,php+['-l',p],r))
elif group=='admin':
 jobs=[('mounted',[node,'node_modules/vitest/vitest.mjs','run','src/pages/Complaints.race.test.jsx','src/pages/ServiceAnalytics.race.test.jsx','src/pages/DefenseDashboard.race.test.jsx','src/admin/residents/ResidentRecords.race.test.jsx','src/pages/DocumentPhysicalPayment.race.test.jsx','src/pages/AppointmentAutomation.race.test.jsx','--maxWorkers=1'],r/'frontend'),('editor',[node,'--test','src/utils/complaintWorkflow.test.mjs'],r/'frontend'),('lint',[node,'node_modules/eslint/bin/eslint.js','src/pages/Complaints.jsx','src/pages/Complaints.race.test.jsx','src/pages/ServiceAnalytics.jsx','src/components/StatusBadge.jsx','src/utils/complaintWorkflow.js','src/utils/complaintWorkflow.test.mjs'],r/'frontend')]
elif group=='mobile':
 jobs=[('tests',[node,'--test'],r/'mobile'),('types',[node,'node_modules/typescript/bin/tsc','--noEmit'],r/'mobile'),('lint',[node,'node_modules/eslint/bin/eslint.js','src/screens/ComplaintScreen.tsx','src/screens/MyComplaintsScreen.tsx','src/utils/complaintWorkflow.ts','src/types/complaint.ts','src/utils/residentBadges.ts','src/theme/styles.ts','tests/formsPhase4.test.cjs','tests/complaintAutomation.test.cjs'],r/'mobile')]
elif group=='focused':jobs=[('tests',[node,'--test','tests/complaintAutomation.test.cjs','tests/complaintWorkflow.test.cjs','tests/formsPhase4.test.cjs'],r/'mobile')]
elif group=='registration':jobs=[(name,php+['-d','extension=mbstring','backend/tests/'+name+'.php'],r)for name in ['RegistrationIntakeJsonTest','RegistrationIntakeFieldPolicyTest']]
else:raise SystemExit('UNKNOWN_GROUP')
results=[]
for name,args,cwd in jobs:
 logname=group+'-'+run+'-'+name+'.txt'
 with(out/logname).open('x',encoding='utf-8')as log:
  try:code=subprocess.run(args,cwd=cwd,env=env,stdout=log,stderr=subprocess.STDOUT,timeout=360).returncode
  except subprocess.TimeoutExpired:code='TIMEOUT'
 results.append({'name':name,'exit_code':code,'output':logname});report.write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8');print(json.dumps(results[-1]),flush=True)
raise SystemExit(any(v['exit_code']!=0 for v in results))
