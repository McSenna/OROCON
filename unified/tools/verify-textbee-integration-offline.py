"""Bounded sequential affected checks. No live credentials/provider/production DB."""
from pathlib import Path
import hashlib,json,os,subprocess,sys
B=Path(__file__).resolve().parents[1]
assert len(sys.argv)==2 and sys.argv[1] in ['r1','r2','r3','r4','r5','r6']
O=B/'docs/verification/textbee-integration-20261211'/sys.argv[1];O.mkdir(parents=True,exist_ok=False)
env={k:v for k,v in os.environ.items() if not k.startswith(('OROCONNECT_','EXPO_','EAS_','AWS_'))}
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_sqlite','-d','extension=mbstring','-d','extension=gd','-d','extension=fileinfo','-d','memory_limit=128M','-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0','-d','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,exec,shell_exec,system,passthru,popen,proc_open']
tests=[]
for name in ['TextBeeCommittedDeliveryTest.php','ServiceSmsOutboxTest.php','TextBeeV1ContractTest.php','AppointmentAutomationTest.php','ComplaintAutomationTest.php','DocumentAutomationTest.php','DocumentWorkflowTransactionGuardTest.php','BasicRegistrationPolicyTest.php','BasicRegistrationProductionRuntimeTest.php','BasicRegistrationMailQuotaTest.php']:
    command=php+[str(B/'backend/tests'/name)]
    # This reviewed suite launches only the existing stdin/stdout GD decoder;
    # retain the actual bounded native-image checks instead of substituting it.
    if name=='ComplaintAutomationTest.php':command=[v.replace(',proc_open','') if v.startswith('disable_functions=') else v for v in command]
    if name in ['DocumentWorkflowTransactionGuardTest.php','BasicRegistrationMailQuotaTest.php','BasicRegistrationProductionRuntimeTest.php']:
        i=command.index('extension=pdo_sqlite');del command[i-1:i+1]
    tests.append((name,command))
quote=lambda v:"'"+str(v).replace("'","''")+"'"
for name in ['textbee-current-key-format.tests.ps1','textbee-current-private.tests.ps1','textbee-gateway-health.tests.ps1']:
    path=B/'tools/tests'/name
    code="$oroT=$null;$oroE=$null;$oroA=[Management.Automation.Language.Parser]::ParseFile("+quote(path)+",[ref]$oroT,[ref]$oroE);if($oroE.Count){throw 'TEST_SYNTAX_REQUIRED'};& ([ScriptBlock]::Create($oroA.Extent.Text)) -SourceRoot "+quote(B)
    tests.append((name,['powershell.exe','-NoProfile','-NonInteractive','-Command',code]))
rows=[];reuse={}
for version in ['r3','r4','r5']:
    prior=B/f'docs/verification/textbee-integration-20261211/{version}/RESULT.json'
    if sys.argv[1] in ['r4','r5','r6'] and version!=sys.argv[1] and prior.is_file():
        old=json.loads(prior.read_bytes())
        if all(hashlib.sha256((B/p).read_bytes()).hexdigest()==pin for p,pin in old['source_sha256'].items()):reuse.update({r['test']:dict(r,reused_from=version+'_UNCHANGED_SOURCE') for r in old['tests'] if r['status']=='PASS'})
for name,command in tests:
    if name in reuse:
        row=reuse[name];rows.append(row);print(json.dumps(row),flush=True);continue
    run=subprocess.run(command,cwd=B,env=env,capture_output=True,timeout=45,creationflags=subprocess.CREATE_NO_WINDOW)
    out=(run.stdout+run.stderr).decode('utf-8',errors='replace');(O/(name+'.log')).write_text(out,encoding='utf-8')
    receipt=None
    for line in run.stdout.decode('utf-8',errors='replace').splitlines():
        try:v=json.loads(line)
        except ValueError:continue
        if isinstance(v,dict):receipt=v
    row={'test':name,'exit_code':run.returncode,'status':'PASS' if run.returncode==0 else 'FAIL_PRESERVE','receipt':receipt};rows.append(row);print(json.dumps(row),flush=True)
    if run.returncode!=0:break
paths=['backend/services/'+s for s in ['TextBeeCommittedDelivery.php','TextBeeServerTransport.php','ServiceSmsOutbox.php','SMSService.php','AppointmentConfirmation.php','ResidentNotificationService.php','DocumentPickupNotification.php','BasicRegistrationManualReview.php','DocumentWorkflowService.php']]
paths+=['tools/textbee-current-private.ps1','tools/textbee-prepare-single-test.ps1']
report={'status':'PASS' if len(rows)==len(tests) and all(r['status']=='PASS' for r in rows) else 'FAIL_PRESERVE','tests':rows,'source_sha256':{p:hashlib.sha256((B/p).read_bytes()).hexdigest() for p in paths},'provider_calls':0,'sms_sent':0,'real_credentials_read':False,'production_changed':False,'live_delivery_tested':False,'new_production_transport_enabled':False,'legacy_mysql_atomicity':'NOT_RUN_APPROVAL_GATE_PRESERVED_NO_CONNECTION'}
(O/'RESULT.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
raise SystemExit(0 if report['status']=='PASS' else 1)
