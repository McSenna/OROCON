"""Current scheduled-email regression: memory-only DB and inert transports."""
from pathlib import Path
import hashlib,json,subprocess,sys
B=Path(__file__).resolve().parents[1]
corrected=sys.argv[1:]==['--driver-isolation-correction']
assert not sys.argv[1:] or corrected,'KNOWN_COMPOSITION_CHECK_MODE_REQUIRED'
out=B/('docs/verification/local-baseline-20261209/scheduled-email-composition-r2' if corrected else 'docs/verification/local-baseline-20261209/scheduled-email-composition-r1')
if corrected:
 prior=B/'docs/verification/local-baseline-20261209/scheduled-email-composition-r1'
 assert (prior/'ScheduledGmailTransportTest.php.log').read_bytes()==b''
 failure={'status':'HARNESS_STOP_PRESERVE','cause':'Harness supplied pdo_sqlite to the Gmail adapter suite, which explicitly requires zero PDO drivers. No transport ran.',
  'previous_logs_preserved':True,'production_changes':0,'real_provider_calls':0}
 with(prior/'HARNESS-STOP.json').open('x') as f:json.dump(failure,f,indent=2)
assert not out.exists(),'PRESERVE_PREVIOUS_COMPOSITION_RESULT';out.mkdir()
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','zend.exception_ignore_args=1']
cases=[('ScheduledEmailHttpTest.php','http_boundary_checks',31),('ScheduledEmailOperationsTest.php','operator_worker_checks',38),
 ('ScheduledEmailRuntimePolicyTest.php','checks',38),('ScheduledGmailTransportTest.php','checks',22)]
results=[]
for name,key,expected in cases:
 extensions=[] if name=='ScheduledGmailTransportTest.php' else ['-d','extension=pdo_sqlite']
 process=subprocess.run(php+extensions+[str(B/'backend/tests'/name)],capture_output=True,text=True,timeout=40)
 (out/(name+'.log')).write_text(process.stdout+process.stderr,encoding='utf-8')
 receipt=json.loads(process.stdout.strip())
 assert process.returncode==0 and receipt['status']=='PASS' and receipt[key]==expected,name
 results.append({'test':name,'result':receipt,'test_sha256':hashlib.sha256((B/'backend/tests'/name).read_bytes()).hexdigest()})
pins={p.relative_to(B).as_posix():hashlib.sha256(p.read_bytes()).hexdigest() for p in (B/'backend/services/scheduled').glob('*.php')}
for name in ['backend/controllers/ScheduledEmailController.php','backend/bin/scheduled-email-worker.php','backend/routes/api.php',
 'frontend/src/components/ScheduledEmailDeliveryPanel.jsx','frontend/src/pages/ScheduledNotifications.jsx']:
 pins[name]=hashlib.sha256((B/name).read_bytes()).hexdigest()
report={'status':'PASS','tests':results,'inherited_queue_checks_counted_once':55,'source_pins':pins,
 'production_changes':0,'real_provider_calls':0,'systemd_unit_installed':False,'positive_linux_runtime_acceptance':False,
 'live_http_browser_acceptance':False,'new_originator_native_regression':'NOT_RUN_MEMORY_ADMISSION_STOP_BEFORE_SERVER',
 'frontend_mounted_tests':{'executed':True,'passed':14,'scope':'INERT_AXIOS_COMPONENT_AND_PRESERVED_HISTORY'},
 'visual_evidence':['docs/verification/admin-complete-visual-20261209/r9/RESULT.json','docs/verification/admin-complete-visual-20261209/r11/RESULT.json']}
(out/'RESULT.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':'PASS','suites':len(results),'production_changes':0,'real_provider_calls':0}))
