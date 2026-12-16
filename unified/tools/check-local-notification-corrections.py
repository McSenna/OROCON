"""Verify local notification corrections with no MySQL driver or real transport."""
from pathlib import Path
import hashlib,json,re,subprocess,sys
B=Path(__file__).resolve().parents[1]
revision=sys.argv[1:] == ['--queue-owner-binding']
transport_revision=sys.argv[1:]==['--transport-bounds']
operations_revision=sys.argv[1:]==['--operator-worker']
uncertainty_revision=sys.argv[1:]==['--worker-uncertainty']
assert not sys.argv[1:] or revision or transport_revision or operations_revision or uncertainty_revision,'UNRECOGNIZED_MODE'
O=B/('docs/verification/local-baseline-20261209/notification-corrections'+('-r2'if revision else'-r3'if transport_revision else'-r4'if operations_revision else'-r5'if uncertainty_revision else''));O.mkdir(parents=True,exist_ok=True)
assert not (O/'RESULT.json').exists(),'PRESERVE_EXISTING_RESULTS'
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext']
cases=[('ScheduledNotificationContainmentTest.php',[],52),('ScheduledEmailQueueTest.php',['pdo_sqlite'],49),
       ('ScheduledGmailTransportTest.php',[],20),('CoreMailTransportTest.php',['mbstring'],24),
       ('NotificationConfigSecurityTest.php',[],67)]
if revision:cases=[('ScheduledEmailQueueTest.php',['pdo_sqlite'],51)]
if transport_revision:cases=[('ScheduledGmailTransportTest.php',[],22)]
if operations_revision or uncertainty_revision:cases=[('ScheduledEmailOperationsTest.php',['pdo_sqlite'],38)]
results=[]
for name,extensions,expected in cases:
    command=php[:]
    for extension in extensions:command+=['-d','extension='+extension]
    file=B/'backend/tests'/name
    run=subprocess.run(command+[str(file)],capture_output=True,text=True,timeout=90)
    (O/(name+'.log')).write_text(run.stdout+run.stderr,encoding='utf-8')
    receipt=None
    for line in run.stdout.splitlines():
        try:value=json.loads(line)
        except ValueError:continue
        if isinstance(value,dict):receipt=value
    if receipt:
        ok=receipt.get('status')=='PASS' and receipt.get('checks',receipt.get('operator_worker_checks'))==expected
    else:
        ok=bool(re.search(r'\b'+str(expected)+r' (?:database-free scheduling containment checks passed|notification configuration/transport checks passed)',run.stdout))
    results.append({'test':name,'exit_code':run.returncode,'status':'PASS'if run.returncode==0 and ok else'FAIL',
                    'checks':expected if ok else None,'source_sha256':hashlib.sha256(file.read_bytes()).hexdigest(),'receipt':receipt})
    print(json.dumps(results[-1]),flush=True)
changed=['backend/controllers/NotificationController.php','backend/services/ScheduledNotificationInput.php',
         'backend/services/MailService.php','backend/services/scheduled/ScheduledEmailQueue.php',
         'backend/services/scheduled/ScheduledGmailTransport.php']
if operations_revision or uncertainty_revision:changed+=['backend/services/scheduled/ScheduledEmailWorker.php']
report={'status':'PASS'if all(v['status']=='PASS'for v in results)else'FAIL','tests':results,
        'source_pins':{name:hashlib.sha256((B/name).read_bytes()).hexdigest()for name in changed},
        'production_connections':0,'real_provider_calls':0,'worker_enabled':False,
        'production_schema_changed':False,'mariadb_concurrency_tested':False,
        'queue_http_and_private_runtime_composition':'PENDING_NOT_ROUTED'}
(O/'RESULT.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
raise SystemExit(0 if report['status']=='PASS'else 1)
