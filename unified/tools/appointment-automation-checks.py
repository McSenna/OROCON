"""Bounded offline checks only. No MySQL driver, service, RAM polling or live transport."""
from pathlib import Path
import json,os,re,subprocess,sys
r=Path(__file__).resolve().parents[1];group,run=sys.argv[1:];assert re.fullmatch('r[1-9][0-9]*',run)
out=r/'docs/verification/appointment-automation-20261204-r1';report=out/(group+'-'+run+'.json');assert not report.exists()
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext']
sql=php+sum((['-d','extension='+v]for v in ['pdo_sqlite','mbstring','gd','fileinfo','openssl','curl']),[])
node='C:/Program Files/nodejs/node.exe';env={k:v for k,v in os.environ.items()if not k.startswith('OROCONNECT_')};jobs=[]
if group=='focused':jobs=[('appointments',sql+['backend/tests/AppointmentAutomationTest.php'],r),('reporting',sql+['backend/tests/AppointmentReportingIntegrationTest.php'],r)]
elif group=='php':
 for name in ['AppointmentAutomationTest','AdministrativeRecordsTest','DocumentAutomationTest','ServiceAnalyticsCompletionTest','DocumentPhysicalPaymentTest','DocumentCatalogPdfTest']:
  jobs.append((name,sql+['backend/tests/'+name+'.php'],r))
 for path in ['backend/services/AppointmentWorkflowService.php','backend/services/AppointmentSchedulePolicy.php','backend/services/AppointmentConfirmation.php','backend/services/SMSService.php','backend/controllers/AppointmentController.php','backend/routes/api.php','backend/tests/AppointmentAutomationTest.php']:
  jobs.append(('syntax-'+Path(path).stem,php+['-l',path],r))
elif group=='models':
 for name in ['AppointmentCancellationPolicyTest','AppointmentOfficialServiceTest','AppointmentCancellationAtomicityTest','AppointmentRejectionAtomicityTest']:
  jobs.append((name,php+['-d','extension=mbstring','backend/tests/'+name+'.php'],r))
elif group=='final-backend':
 jobs=[('appointments',sql+['backend/tests/AppointmentAutomationTest.php'],r),('reporting',sql+['backend/tests/AppointmentReportingIntegrationTest.php'],r)]
 for path in ['backend/services/AppointmentWorkflowService.php','backend/services/AppointmentSchedulePolicy.php','backend/services/AppointmentConfirmation.php','backend/services/SMSService.php','backend/controllers/AppointmentController.php','backend/routes/api.php','backend/tests/AppointmentAutomationTest.php','backend/tests/AppointmentReportingIntegrationTest.php','backend/tests/AppointmentCancellationAtomicityTest.php','backend/tests/AppointmentRejectionAtomicityTest.php','backend/tests/AppointmentOfficialServiceTest.php']:
  jobs.append(('syntax-'+Path(path).stem,php+['-l',path],r))
elif group=='admin':
 jobs.append(('mounted',[node,'node_modules/vitest/vitest.mjs','run','src/pages/AppointmentAutomation.race.test.jsx','src/pages/appointmentPolicy.race.test.jsx','src/pages/ServiceAnalytics.race.test.jsx','src/pages/DefenseDashboard.race.test.jsx','src/admin/residents/ResidentRecords.race.test.jsx','src/admin/residents/ResidentVisibility.race.test.jsx','src/admin/residents/DefenseResidents.race.test.jsx','src/admin/documents/DocumentQueue.race.test.jsx','src/pages/DocumentPhysicalPayment.race.test.jsx','--maxWorkers=1'],r/'frontend'))
 jobs.append(('editor',[node,'--test','src/utils/appointmentWorkflow.test.mjs'],r/'frontend'))
 jobs.append(('lint',[node,'node_modules/eslint/bin/eslint.js','src/pages/Appointments.jsx','src/pages/AppointmentSettings.jsx','src/pages/AppointmentScheduleControls.jsx','src/pages/AppointmentReschedule.jsx','src/utils/appointmentWorkflow.js','src/pages/appointmentPolicy.js','src/pages/AppointmentAutomation.race.test.jsx','src/pages/ServiceAnalytics.jsx'],r/'frontend'))
elif group=='mobile':
 jobs=[('tests',[node,'--test'],r/'mobile'),('types',[node,'node_modules/typescript/bin/tsc','--noEmit'],r/'mobile'),('lint',[node,'node_modules/eslint/bin/eslint.js','src/screens/AppointmentScreen.tsx','src/screens/MyAppointmentsScreen.tsx','src/components/services/DatePickerModal.tsx','src/types/appointment.ts','src/utils/appointmentWorkflow.ts','src/components/services/AppointmentReschedule.tsx','tests/appointmentAutomation.test.cjs'],r/'mobile')]
elif group=='mobile-focused':
 jobs=[('tests',[node,'--test','tests/appointmentCancellationScreen.test.cjs','tests/formsPhase4.test.cjs','tests/appointmentAutomation.test.cjs','tests/appointmentWorkflow.test.cjs'],r/'mobile')]
else:raise SystemExit('UNKNOWN_GROUP')
results=[]
for name,args,cwd in jobs:
 logname=group+'-'+run+'-'+name+'.txt'
 with (out/logname).open('x',encoding='utf-8')as log:
  try:code=subprocess.run(args,cwd=cwd,env=env,stdout=log,stderr=subprocess.STDOUT,timeout=240).returncode
  except subprocess.TimeoutExpired:code='TIMEOUT'
 results.append({'name':name,'exit_code':code,'output':logname});report.write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8');print(json.dumps(results[-1]),flush=True)
raise SystemExit(any(v['exit_code']!=0 for v in results))
