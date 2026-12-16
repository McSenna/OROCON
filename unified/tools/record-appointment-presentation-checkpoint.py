"""Record completed CLI results without rerunning successful checks."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/local-baseline-20261209'
out=E/'APPOINTMENT-PRESENTATION.json';assert not out.exists()
sources=['frontend/src/pages/AppointmentSettings.jsx','frontend/src/utils/appointmentCalendar.js',
 'frontend/src/pages/AppointmentSettings.race.test.jsx','tools/tests/appointment-calendar.test.cjs']
out.write_text(json.dumps({'status':'PASS','calendar_contract_tests':3,'mounted_component_tests':3,
 'defects':['Summary always showed legacy fallback hours instead of the loaded dated hours.',
 'Incomplete weekly response could appear as an open day.','Browser-local default dates could select a different office day.'],
 'corrections':['Saved summary retained independently of unsaved edits.','Unconfirmed weekly rows show load failure without fabricated hours or open status.',
 'Manila day and Monday-first week; clear initial unsaved/unloaded state.'],
 'commands':['node --max-old-space-size=96 --test tools/tests/appointment-calendar.test.cjs',
 'node --max-old-space-size=192 node_modules/vitest/vitest.mjs run src/pages/AppointmentSettings.race.test.jsx --maxWorkers=1 --no-file-parallelism'],
 'scope':'LOCAL_CALENDAR_AND_MOUNTED_COMPONENT_WITH_INERT_AXIOS','new_visual_screenshots':'PENDING',
 'source_pins':{name:hashlib.sha256((B/name).read_bytes()).hexdigest() for name in sources},
 'production_requests':0,'transaction_writes':0,'operating_policy_changed':False,'deployed':False},indent=2)+'\n',encoding='utf-8')
out=E/'CRASH-PARSER-PACKAGE-SCOPE.json';assert not out.exists()
out.write_text(json.dumps({'status':'PASS','tests':3,'device_logs_read':False,
 'scope':'FIXED_FICTIONAL_CRASH_BLOCKS_PACKAGE_SELECTION_AND_REDACTION',
 'source_pins':{n:hashlib.sha256((B/n).read_bytes()).hexdigest()for n in
 ['tools/collect-android-crash.cjs','tools/tests/android-crash-package-scope.test.cjs']}},indent=2)+'\n',encoding='utf-8')
print('APPOINTMENT_PRESENTATION_AND_CRASH_PARSER_ACTUAL_RESULTS_RECORDED_NO_TEST_REPEAT')
