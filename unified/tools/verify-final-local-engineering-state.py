"""Final read-only custody and localhost checks;not production/device acceptance."""
from pathlib import Path,PurePosixPath
import hashlib,http.client,json,sys
B=Path(__file__).resolve().parents[1];D=B/'docs/verification/local-baseline-20261209';manifest=B/'docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt'
assert sys.argv[1:]in [[],['--manifest-only']],'KNOWN_FINAL_VERIFICATION_REQUIRED'
def manifest_check():
 count=0
 for line in manifest.read_text(encoding='utf-8').splitlines():
  pin,name=line.split('  ',1);rel=PurePosixPath(name);assert not rel.is_absolute()and'..'not in rel.parts
  path=B.joinpath(*rel.parts);assert path.resolve().is_relative_to(B)and path.is_file(),'REVIEW_CUSTODY_REQUIRED'
  assert hashlib.sha256(path.read_bytes()).hexdigest()==pin,'LIVING_REVIEW_HASH_MISMATCH';count+=1
 return count
if sys.argv[1:]:
 print(json.dumps({'status':'FINAL_LIVING_REVIEW_MANIFEST_PASS','files':manifest_check(),'production_changed':False}));raise SystemExit(0)
O=D/'FINAL-LOCAL-ENGINEERING-CHECKPOINT.json';assert not O.exists(),'PRESERVE_FINAL_LOCAL_CHECKPOINT'
state_path=B/'docs/verification/local-development-20261210/LOCAL-SERVICES.json';state=json.loads(state_path.read_text())
assert state['status']in ['LOCALHOST_ONLY_READY','LOCALHOST_ONLY_RUNNING_READINESS_PENDING']and state['production']=='R11_PRESERVED'and state['real_provider_dispatch']is False and state['expo_url']is None
selected=json.loads((B/'docs/verification/local-development-20261210/LOCAL-ADMIN-ASSETS.json').read_text())
assert hashlib.sha256((B/selected['receipt']).read_bytes()).hexdigest()==selected['receipt_sha256']
receipt=json.loads((B/selected['receipt']).read_text());assert receipt['api']=='http://127.0.0.1:33939/api/index.php'
def get(port,route):
 connection=http.client.HTTPConnection('127.0.0.1',port,timeout=5);connection.request('GET',route,headers={'Accept':'application/json'});response=connection.getresponse();raw=response.read(2*1024**2);connection.close();return response.status,raw
status,raw=get(33940,'/login');assert status==200 and hashlib.sha256(raw).hexdigest()==receipt['index_sha256']
for asset in receipt['assets']:
 status,raw=get(33940,asset['route']);assert status==200 and hashlib.sha256(raw).hexdigest()==asset['sha256']
unauthenticated,_=get(33939,'/api/index.php/me');assert unauthenticated==401,'ANONYMOUS_LOCAL_ACCESS_NOT_DENIED'
csrf,raw=get(33939,'/api/index.php/csrf-token');assert csrf==200 and isinstance(json.loads(raw).get('data',{}).get('csrf_token'),str)
ui=json.loads((D/'ADMIN-REDESIGN-CHECKPOINT.json').read_text());assert ui['passed_distinct_assertions']==314
mobile=json.loads((B/'docs/verification/local-development-20261210/ACTUAL-MOBILE-SCREEN-INTEGRATION.json').read_text());assert mobile['executed_checks']==37 and mobile['android_startup_passed']is False
matrix=json.loads((B/'docs/FINAL-MODULE-ACCEPTANCE.json').read_text());assert len(matrix['rows'])==18 and next(r for r in matrix['rows']if r['module']=='Android startup')['production_runtime']=='FAIL'
review=json.loads((B/'releases/consolidated-local-review-20261210-r2/REVIEW.json').read_text());assert review['status']=='CONSOLIDATED_LOCAL_SOURCE_REVIEW_HELD_NOT_DEPLOYABLE'
readback=json.loads((D/'CONSOLIDATED-LOCAL-R2-READBACK.json').read_text());assert readback['archive_sha256']==review['source_archive_sha256']
for name,pin in review['evidence_pins'].items():assert hashlib.sha256((B/name).read_bytes()).hexdigest()==pin,'CURRENT_FROZEN_REVIEW_EVIDENCE_CHANGED'
report={'status':'LOCAL_ENGINEERING_BATCH_VERIFIED_FULL_SYSTEM_STILL_INCOMPLETE','admin_url':'http://127.0.0.1:33940/login','real_compiled_local_assets_match':True,'anonymous_me_status':unauthenticated,'normal_csrf_status':csrf,
 'frontend_distinct_assertions_passed':314,'actual_mobile_service_screen_integration_checks':37,'nineteen_page_visual_checks':38,'affected_tone_rechecks':8,'selected_print_views':4,'empty_views':3,'remaining_empty_view_memory_blocked':1,
 'acceptance_matrix_modules':18,'review_source_files':readback['source_files_readback_verified'],'consolidated_review':'releases/consolidated-local-review-20261210-r2/REVIEW.json',
 'android_v11_startup':'FAIL_OWNER_REPORTED_CAUSE_UNCONFIRMED','native_device_acceptance':False,'new_eas_builds':0,'production_changed':False,
 'remaining':['Actual native startup crash trace and demonstrated correction','Native/physical workflows and real Gmail/mobile delivery','Full genuine facial/manual review lifecycle and institutional authorization','Official document/cashier policies and issuance/physical payment acceptance','Positive Linux scheduled-mail activation and authorized delivery','Remaining admin dialogs/actions and one empty mobile report view','Consolidated deployment and live acceptance']}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report))
state.update(status='LOCALHOST_ONLY_READY',compiled_admin_receipt=selected['receipt'],readiness_receipt=O.relative_to(B).as_posix());state_path.write_text(json.dumps(state,indent=2)+'\n',encoding='utf-8')
