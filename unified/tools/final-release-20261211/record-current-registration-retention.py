"""Update current pointers; retain earlier evidence and sealed review revisions."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[2];D=B/'docs';V=D/'verification'
receipt=json.loads((V/'registration-retention-release-current-20261211.json').read_bytes());assert receipt['status']=='CURRENT_REGISTRATION_RECOVERY_RELEASE_BINDING_PASS'
pointer={'report':'docs/REGISTRATION-CURRENT-IMPLEMENTATION-20261211.txt','receipt':'docs/verification/registration-retention-release-current-20261211.json','backend_review':receipt['backend_review'],'backend_manifest_sha256':receipt['backend_manifest_sha256'],'activation_review':receipt['activation_review'],'activation_manifest_sha256':receipt['activation_manifest_sha256'],'approval_form':'docs/REGISTRATION-OFFICIAL-DECISION-ONE-PAGE-20261211.txt','actual_http_checks':15,'actual_persistence_checks':8,'native_android_passed':False,'public_registration_enabled':False,'production_changed':False,'signed_v16_unchanged':True,'textbee':'POSTPONED'}
for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']:
 p=D/name;v=json.loads(p.read_bytes());v['current_registration_recovery_retention']=pointer;p.write_text(json.dumps(v,indent=2)+'\n')
p=V/'coordinated-release-readiness-current-20261211.json';v=json.loads(p.read_bytes());v.update(website_backend_review=receipt['backend_review'],website_backend_manifest_sha256=receipt['backend_manifest_sha256'],production_payload_sha256=receipt['backend_payload_sha256'],production_payload_files=668,registration_recovery_retention_current=pointer)
v['confirmed_corrections']+=['Basic availability now checks the external recovery journal before capture instead of failing later during evidence reads.','Metadata retention uses canonical intake_metadata reservations required by immutable SQL triggers; guards preserved.']
v['matrix'].append({'feature':'Basic recovery/retention operator and immutable metadata guards','local':'PASS_15_HTTP_8_COMMITTED_STATE_7_AFFECTED_SUITES','physical':'NOT_TESTED_NO_ANDROID_HARDWARE_AVAILABLE','production':'R5_REVIEWED_NOT_DEPLOYED_NO_OPERATOR_OR_TIMER_ENABLED'})
p.write_text(json.dumps(v,indent=2)+'\n')
print(json.dumps({'status':'CURRENT_REGISTRATION_RELEASE_POINTERS_UPDATED','production_changed':False,'new_builds':0,'native_acceptance_inferred':False}))
