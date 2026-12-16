"""Record actual pre-launch admission failures; never infer an app crash."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1]
E=B/'docs/verification/android-runtime-crash-20261209'
assert not (B/'.build-private/offline-v11-x86-runtime-r1').exists()
assert not (E/'OFFLINE-V11-X86-RUNTIME-RESULT.json').exists()
apk=json.loads((E/'VERIFIED-V11-X86-DIAGNOSTIC-APK.json').read_bytes())
assert apk['publishable'] is False and apk['application_started'] is False
record={'status':'LOCAL_RUNTIME_MEMORY_ADMISSION_STOP_NO_EMULATOR_STARTED',
 'source':'Two local command results:LOCAL_RUNTIME_MEMORY_ADMISSION_REQUIRED_NO_EMULATOR_STARTED;second waited at most45seconds.',
 'minimum_available_host_bytes':640*1024**2,'minimum_available_pagefile_bytes':3*1024**3,
 'actual_memory_bytes':'NOT_CAPTURED_BY_FAILED_INVOCATIONS_NO_VALUE_INFERRED',
 'runtime_attempt_directory_created':False,'emulators_started':0,'application_launch_attempts':0,
 'verified_diagnostic_apk_preserved':True,'physical_crash_cause':'UNCONFIRMED',
 'production_changed':False,'eas_builds':0,'automatic_retry':False}
with(E/'OFFLINE-V11-X86-RUNTIME-ADMISSION.json').open('x') as f:json.dump(record,f,indent=2)
print(json.dumps(record))
