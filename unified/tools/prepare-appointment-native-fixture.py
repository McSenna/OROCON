"""Reuse the bounded owned MariaDB harness for actual appointment lock testing."""
from pathlib import Path
B=Path(__file__).resolve().parents[1]
source=(B/'tools/check-scheduled-email-native.py').read_text()
source=source.replace("cancel_race=sys.argv[1:]==['--cancel-race']\nassert not sys.argv[1:] or cancel_race,'UNRECOGNIZED_FIXTURE_MODE'",
 "cancel_race=False\nassert not sys.argv[1:],'UNRECOGNIZED_FIXTURE_MODE'")
source=source.replace('scheduled-email-native','appointment-native').replace('oc_scheduled_local','oc_appointment_local').replace('13317','13318')
source=source.replace('ScheduledEmailNativeFixture.php','AppointmentNativeFixture.php')
source=source.replace("'-d','extension=pdo_mysql',","'-d','extension=pdo_mysql','-d','extension=mbstring',")
source=source.replace("'queue_source_sha256'","'appointment_source_sha256'").replace('backend/services/scheduled/ScheduledEmailQueue.php','backend/services/AppointmentWorkflowService.php')
target=B/'tools/check-appointment-native.py';assert not target.exists()
target.write_text(source,encoding='utf-8')
print('BOUNDED_APPOINTMENT_CONCURRENCY_FIXTURE_PREPARED_NOT_STARTED_DURING_ANDROID_BUILD')
