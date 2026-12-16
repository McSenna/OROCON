"""Affected backend checks with all network/provider ports disabled."""
from pathlib import Path
import hashlib,json,os,subprocess
B=Path(__file__).resolve().parents[2]
O=B/'docs/verification/basic-admin-mail-correction-20261211-r1'
assert not O.exists(),'PRESERVE_CHECK_RESULT'
O.mkdir()
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','EAS_','AWS_'))}
base=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext',
      '-d','extension=mbstring','-d','extension=openssl','-d','memory_limit=128M',
      '-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0',
      '-d','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,exec,shell_exec,system,passthru,popen,proc_open']
names=['IntegrationAdminOtpDeliveryTest.php','CoreMailTransportTest.php',
       'BasicRegistrationRoutingTest.php','BasicRegistrationProductionRuntimeTest.php',
       'BasicRegistrationPrivatePolicyTest.php']
rows=[]
for name in names:
    run=subprocess.run(base+[str(B/'backend/tests'/name)],capture_output=True,env=env,timeout=30)
    (O/(name+'.log')).write_bytes(run.stdout+run.stderr)
    parsed=[]
    for line in run.stdout.decode('utf-8',errors='replace').splitlines():
        try: value=json.loads(line)
        except ValueError: continue
        if isinstance(value,dict): parsed.append(value)
    rows.append({'test':name,'exit_code':run.returncode,'receipts':parsed})
    if run.returncode:break
files=['backend/integration/router.php','backend/tests/IntegrationAdminOtpDeliveryTest.php',
       'backend/controllers/AuthController.php','backend/services/MailService.php',
       'backend/integration/Profile.php','backend/helpers/NotificationConfig.php']
result={'status':'PASS'if len(rows)==len(names)and all(r['exit_code']==0 for r in rows)else'STOP_PRESERVE',
        'tests':rows,'source_sha256':{n:hashlib.sha256((B/n).read_bytes()).hexdigest()for n in files},
        'defect':'Official basic registration routed admin OTP to the fictional-only inbox adapter',
        'correction':'Use inherited protected MailService delivery only for the admitted basic scope; no fallback on failure',
        'initial_parent_mail_harness_failure':'The initial -n command omitted mbstring; preserved log, corrected extension-only harness here',
        'real_emails_sent':0,'sms_sent':0,'production_changed':False,'native_web_runtime_tested':False}
(O/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
print(json.dumps(result));raise SystemExit(0 if result['status']=='PASS'else 1)
