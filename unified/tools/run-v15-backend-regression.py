"""Bounded selected PHP pure/SQLite regressions; no MySQL driver or outbound transport."""
from pathlib import Path
import json,os,subprocess,sys
B=Path(__file__).resolve().parents[1];O=B/'docs/verification/v15-integration-20261210-r1/backend-regression';O.mkdir()
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext']
sql=php+sum((['-d','extension='+n]for n in ['pdo_sqlite','mbstring','gd','fileinfo','openssl']),[])+['-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec']
names=['DocumentPhysicalPaymentTest','DocumentCashierWorkflowTest','DocumentCashierExportTest','UnifiedServicesCompletionTest','DocumentCatalogPdfTest','ServiceAnalyticsCompletionTest','TrustedExchangeGapTest','RegistrationIntakeJsonTest','BasicRegistrationPolicyTest','RegistrationMailAcceptanceTest','RegistrationMailLocalBoundaryTest','RegistrationOtpAcknowledgementTest','RegistrationNoticeIntegrationTest','finance-transaction-guards','DocumentWorkflowTransactionGuardTest','DocumentCreateLockingTest','DocumentStatusHistoryTest']
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_','EAS_','VITE_'))};rows=[]
for name in names:
 with(O/(name+'.log')).open('xb')as log:
  try:code=subprocess.run(sql+[str(B/'backend/tests'/(name+'.php'))],cwd=B,env=env,stdout=log,stderr=log,timeout=120,creationflags=subprocess.CREATE_NO_WINDOW).returncode
  except subprocess.TimeoutExpired:code='TIMEOUT'
 rows.append({'name':name,'exit_code':code,'status':'PASS'if code==0 else'FAIL'});print(json.dumps(rows[-1]),flush=True)
 (O/'RESULT.json').write_text(json.dumps({'status':'PASS'if all(r['exit_code']==0 for r in rows)else'FAIL_PRESERVE','results':rows,'mysql_driver_loaded':False,'production_changed':False,'outbound_transport_disabled':True},indent=2)+'\n')
sys.exit(0 if all(r['exit_code']==0 for r in rows)else 1)
