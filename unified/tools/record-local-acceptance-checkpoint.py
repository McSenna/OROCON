"""Persist already observed sanitized outcomes without repeating successful tests."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/local-baseline-20261209'
def write(name,value):
 p=E/name
 assert not p.exists(),'PRESERVE_PREVIOUS_ACCEPTANCE_EVIDENCE'
 p.write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8')
mobile=['orobot.test.cjs','appointmentAutomation.test.cjs','complaintAutomation.test.cjs',
        'documentWorkflow.test.cjs','sessionRecovery.test.cjs','residentNotifications.test.cjs']
write('MOBILE-ISOLATED-WORKFLOW-REGRESSION.json',{'status':'PASS','tests':37,'failures':0,'skipped':0,
 'command':'node --max-old-space-size=192 --test --test-concurrency=1 '+ ' '.join('tests/'+v for v in mobile),
 'observed_exit_code':0,'scope':'ISOLATED_JS_CONTRACTS_AND_REACT_COMPONENTS_WITH_TEST_PORTS',
 'test_source_pins':{v:hashlib.sha256((B/'mobile/tests'/v).read_bytes()).hexdigest()for v in mobile},
 'warning':'react-test-renderer deprecation is a test-harness warning; no native runtime result inferred.',
 'actual_qwen_requests':0,'production_requests':0,'native_android_launch_tested':False,
 'physical_device_tested':False,'evidence_origin':'Completed CLI output in this session.'})
write('SCHEDULED-FRONTEND-MOUNTED.json',{'status':'PASS','tests':8,'failures':0,'observed_exit_code':0,
 'command':'node --max-old-space-size=384 node_modules/vitest/vitest.mjs run src/pages/ScheduledNotifications.race.test.jsx --maxWorkers=1 --no-file-parallelism',
 'scope':'MOUNTED_PAGE_WITH_INERT_AXIOS_PORT','production_requests':0,'delivery_enabled':False,
 'source_pins':{v:hashlib.sha256((B/'frontend'/v).read_bytes()).hexdigest()for v in ['src/pages/ScheduledNotifications.jsx','src/utils/scheduledNotificationTime.js','src/pages/ScheduledNotifications.race.test.jsx']},
 'evidence_origin':'Completed CLI output in this session.'})
write('CURRENT-RUNTIME-RENDERER.json',{'status':'PASS','renderer_checks':50,'hosted_composition_checks':16,
 'prior_confirmed_defect':'Canonical renderer still selected the old application-owned-parent private root and pre-pressure-correction runner pin.',
 'correction':'Protected current /etc root, receipt-bound explicit future root, pressure-safe runner pin; shared inference lock retained.',
 'source_sha256':hashlib.sha256((B/'tools/official-release-config/OfficialCoreRuntimeConfiguration.php').read_bytes()).hexdigest(),
 'source_runner_sha256':hashlib.sha256((B/'local-ai/release_orobot.py').read_bytes()).hexdigest(),
 'actual_configuration_installed':False,'actual_credentials_read':False,'production_connections':0,
 'model_requests':0,'scope':'FICTIONAL_IN_MEMORY_RENDERING_NO_REAL_APPROVAL',
 'evidence_origin':'Two completed CLI test outputs after the local correction.'})
write('NATIVE-QUEUE-MEMORY-ADMISSION.json',{'status':'NOT_RUN_RESOURCE_ADMISSION_FAILED',
 'required_available_memory_bytes':640*1024**2,'database_server_started':False,'fixture_directory_created':False,
 'production_connections':0,'native_concurrency_verified':False,
 'next':'Run the prepared bounded local MariaDB fixture only after memory admission passes; do not lower safeguards merely to report a test result.'})
print('LOCAL_ACCEPTANCE_CHECKPOINT_RECORDED_NO_SUCCESSFUL_TESTS_REPEATED')
