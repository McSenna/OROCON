"""Offline SQLite/pure/mock checks only. No native DB driver, services or live AI."""
from pathlib import Path
import json,os,re,subprocess,sys
r=Path(__file__).resolve().parents[1];group,run=sys.argv[1:];assert re.fullmatch('r[1-9][0-9]*',run)
out=r/'docs/verification/orobot-20261205-r1';report=out/(group+'-'+run+'.json');assert not report.exists()
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext']
sql=php+sum((['-d','extension='+v]for v in ['pdo_sqlite','mbstring','gd','fileinfo','openssl','curl']),[])
node='C:/Program Files/nodejs/node.exe';env={k:v for k,v in os.environ.items()if not k.startswith('OROCONNECT_')};jobs=[]
if group=='backend':
 for name in ['OroBotConversationTest','ServiceAssistantCompletionTest','ServiceAnalyticsCompletionTest','AppointmentAutomationTest','AppointmentReportingIntegrationTest','DocumentPhysicalPaymentTest','AdministrativeRecordsTest']:
  jobs.append((name,sql+['backend/tests/'+name+'.php'],r))
 for p in ['backend/services/OroBotConversation.php','backend/services/ServiceAssistant.php','backend/services/ServiceAssistantRuntime.php','backend/controllers/UnifiedServicesController.php','backend/tests/OroBotConversationTest.php']:
  jobs.append(('syntax-'+Path(p).stem,php+['-l',p],r))
elif group=='mobile':
 jobs=[('tests',[node,'--test'],r/'mobile'),('types',[node,'node_modules/typescript/bin/tsc','--noEmit'],r/'mobile'),('lint',[node,'node_modules/eslint/bin/eslint.js','src/features/orobot','src/navigation/AppNavigator.tsx','src/screens/UnifiedServiceScreens.tsx','src/screens/ServicesScreen.tsx','tests/assistantConversation.test.cjs','tests/orobot.test.cjs','tests/helpers/orobotHarness.cjs','tests/paymentScreen.test.cjs','tests/registrationIntakeCaptureScreens.test.cjs','tests/residentNotifications.test.cjs'],r/'mobile')]
elif group=='focused':
 jobs=[('tests',[node,'--test','tests/assistantConversation.test.cjs','tests/orobot.test.cjs','tests/paymentScreen.test.cjs','tests/registrationIntakeCaptureScreens.test.cjs','tests/residentNotifications.test.cjs'],r/'mobile')]
else:raise SystemExit('UNKNOWN_GROUP')
results=[]
for name,args,cwd in jobs:
 logname=group+'-'+run+'-'+name+'.txt'
 with (out/logname).open('x',encoding='utf-8')as log:
  try:code=subprocess.run(args,cwd=cwd,env=env,stdout=log,stderr=subprocess.STDOUT,timeout=300).returncode
  except subprocess.TimeoutExpired:code='TIMEOUT'
 results.append({'name':name,'exit_code':code,'output':logname});report.write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8');print(json.dumps(results[-1]),flush=True)
raise SystemExit(any(v['exit_code']!=0 for v in results))
