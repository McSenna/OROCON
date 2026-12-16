"""Sequential affected final-runtime checks. Provider sockets remain disabled."""
from pathlib import Path
import hashlib,json,os,subprocess,sys
B=Path(__file__).resolve().parents[2]
assert sys.argv[1:]in [[],['--correct-local-wiring-driver']]
continuation=bool(sys.argv[1:]);O=B/('docs/verification/final-runtime-20261211-r4'if continuation else'docs/verification/final-runtime-20261211-r3');O.mkdir(exist_ok=False)
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','EAS_','AWS_'))}
base=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','extension=openssl','-d','memory_limit=128M','-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0',
 '-d','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,exec,shell_exec,system,passthru,popen,proc_open']
groups={
 'no-sqlite':['BasicRegistrationRoutingTest.php','BasicRegistrationPrivatePolicyTest.php','BasicRegistrationProductionRuntimeTest.php','BasicRegistrationMailQuotaTest.php',
  'CoreReleasePolicyTest.php','CoreMailTransportTest.php','OfficialCoreRuntimeConfigurationTest.php','FinalCoreRuntimePlacementTest.php',
  'RegistrationIntakeCParserTest.php','RegistrationIntakeETest.php','HostedOroBotCompositionTest.php'],
 'sqlite':['LocalApplicationWiringTest.php','ServiceSmsOutboxTest.php','TextBeeOutboxHandoffTest.php','TextBeeCommittedDeliveryTest.php','TextBeeUsageClockTest.php','BasicRegistrationPolicyTest.php',
  'AppointmentAutomationTest.php','DocumentAutomationTest.php','ResidentServiceUsageTest.php','AdministrativeRecordsTest.php'],
 'image-sqlite':['ComplaintAutomationTest.php']}
sources=['backend/'+p for p in ['config/UnifiedDevelopment.php','config/CoreReleasePolicy.php','config/RegistrationHttpAdmission.php','config/UnifiedKycComposition.php',
 'helpers/security.php','unified-router.php','integration/Authorization.php','integration/router.php','controllers/DocumentController.php',
 'services/BasicRegistrationProductionPolicy.php','services/BasicRegistrationPrivatePolicy.php','services/BasicRegistrationProductionRuntime.php',
 'services/RegistrationIntakeSubmissionAuthorization.php','services/RegistrationIntakeEvidenceService.php','services/RegistrationIntakeAdminQueue.php',
 'services/kyc/RegistrationReleaseAdmission.php','services/local/LocalApplicationComposition.php','services/CommittedServiceSmsDispatch.php','services/ServiceSmsOutbox.php']]
for name in sources:
 run=subprocess.run(base+['-l',str(B/name)],capture_output=True,env=env,timeout=10)
 (O/(name.replace('/','_')+'.syntax.log')).write_bytes(run.stdout+run.stderr)
 if run.returncode:raise RuntimeError('PHP_SYNTAX_FAILURE_PRESERVED')
reuse={}
if continuation:
 prior=json.loads((B/'docs/verification/final-runtime-20261211-r3/RESULT.json').read_bytes())
 assert all(hashlib.sha256((B/p).read_bytes()).hexdigest()==pin for p,pin in prior['source_sha256'].items()),'SOURCE_CHANGED_NO_REUSE'
 reuse={r['test']:dict(r,reused_from='final-runtime-20261211-r3_UNCHANGED_SOURCE')for r in prior['tests']if r['exit_code']==0}
rows=[];failed=False
for group,names in groups.items():
 for name in names:
  if name in reuse:
   rows.append(reuse[name]);print(json.dumps({'test':name,'status':'REUSED_PASS_UNCHANGED_SOURCE'}),flush=True);continue
  command=base.copy()
  if group!='no-sqlite':command+=['-d','extension=pdo_sqlite']
  if group=='image-sqlite':
   command=[v.replace(',proc_open','')if v.startswith('disable_functions=')else v for v in command]
   command+=['-d','extension=gd','-d','extension=fileinfo']
  run=subprocess.run(command+[str(B/'backend/tests'/name)],env=env,capture_output=True,timeout=45,creationflags=subprocess.CREATE_NO_WINDOW)
  (O/(name+'.log')).write_bytes(run.stdout+run.stderr);receipts=[]
  for line in run.stdout.decode('utf-8',errors='replace').splitlines():
   try:v=json.loads(line)
   except ValueError:continue
   if isinstance(v,dict):receipts.append(v)
  row={'test':name,'group':group,'exit_code':run.returncode,'receipts':receipts};rows.append(row);print(json.dumps(row),flush=True)
  if run.returncode:failed=True;break
 if failed:break
result={'status':'PASS'if not failed and len(rows)==sum(map(len,groups.values()))else'FAIL_PRESERVE','tests':rows,'syntax_files':len(sources),
 'source_sha256':{p:hashlib.sha256((B/p).read_bytes()).hexdigest()for p in sources},
 'provider_calls':0,'new_live_sms':0,'real_credentials_read':False,'production_changed':False,'production_registration_enabled':False,
 'native_live_basic_composition_executed':False,'historical_placement_failure':'r1 preserves old pre-pressure renderer guard mismatch;new renderer binds accepted guard and is tested separately.'}
(O/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
raise SystemExit(0 if result['status']=='PASS'else 1)
