"""Preserve the signed v13 baseline and record owner evidence without service writes."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1]
R=B/'releases/android-v13-20261210-r2'
D=B/'docs/verification/mobile-v14-20261210'
D.mkdir(parents=True,exist_ok=True)
apk=R/'OroConnect-1.0.0-v13-arm64.apk'
digest=hashlib.sha256(apk.read_bytes()).hexdigest()
assert digest=='c57bd870453bc4a05cf5a857c64e05b03c6b7dc90bf39f0a4832ddf97846b07a'
out=D/'OWNER-V13-WORKFLOW-BASELINE.json'
assert not out.exists(),'PRESERVE_EXISTING_OWNER_EVIDENCE'
report={'status':'OWNER_PHYSICAL_V13_APPOINTMENT_COMPLAINT_AND_OROBOT_ACCEPTANCE',
 'build_id':'bc1ff2ce-1aff-4194-9fe3-70449a6fc263','verified_candidate_sha256':digest,
 'evidence_kind':'Owner reports from physical phone; not independent phone telemetry',
 'appointment':{'submission':'PASS','automatic_approval':'PASS','confirmation':'PASS',
  'reference':'APT-00000011','date':'2026-12-11','start':'08:00','end':'08:30',
  'status':'approved','official_displayed':True,'administrator_sync':'NOT TESTED',
  'production_record_read_in_this_check':False},
 'complaint':{'submission':'PASS','reference_received':True,'resident_history_entry':True,
  'reference_value_not_requested':True,'attachment_presence':'NOT CONFIRMED',
  'camera':'NOT VERIFIED','gallery':'NOT VERIFIED','attachment_upload':'NOT VERIFIED',
  'administrator_sync':'NOT TESTED'},
 'orobot':{'owner_reports_working':True,'provider_mode_independently_inspected':False,
  'prior_genuine_web_provider_acceptance_preserved':True,'new_model_requests':0},
 'confirmed_visual_issues':['Bottom navigation labels clipped and uneven',
  'Appointment date list oversized','OroBot overlaps content','Restricted registration lacks finished presentation'],
 'document_requests':'POLICY CONFIGURATION REQUIRED; approved requirements/current fees absent in owner report',
 'registration_and_real_kyc':'POLICY RESTRICTED',
 'production_changed':False,'website_publication_authorized':False,'new_eas_builds':0,
 'baseline_source':str((R/'source').relative_to(B)).replace('\\','/'),
 'frozen_v13_source_modified':False,'physical_v14_acceptance':'NOT TESTED'}
out.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
files=['mobile/src/navigation/ResidentTabNavigator.tsx','mobile/src/navigation/AppNavigator.tsx',
 'mobile/src/components/services/DatePickerModal.tsx','mobile/src/screens/ComplaintScreen.tsx',
 'mobile/src/screens/CameraScreen.tsx','mobile/src/screens/AppointmentScreen.tsx',
 'mobile/src/screens/RequestDocumentScreen.tsx','mobile/src/features/orobot/OroBotFloatingButton.tsx']
saved=D/'before-local-repairs';saved.mkdir()
pins={}
for name in files:
 raw=(B/name).read_bytes();p=saved/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
 pins[name]=hashlib.sha256(raw).hexdigest()
(saved/'SOURCE-PINS.json').write_text(json.dumps(pins,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':report['status'],'preserved_files':len(pins),'apk_digest_matches':True,'production_changed':False,'new_eas_builds':0}))
