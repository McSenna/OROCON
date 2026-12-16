"""Bind genuine local screen→Axios→HTTP results to the exact application source."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'ACTUAL-MOBILE-SCREEN-INTEGRATION.json'
assert not O.exists(),'PRESERVE_ACTUAL_MOBILE_SCREEN_CHECKPOINT'
receipts=['MOBILE-SCREEN-HTTP-r1.json','MOBILE-DOCUMENT-SCREEN-HTTP-r4.json'];results=[]
for name in receipts:
 r=json.loads((D/name).read_text(encoding='utf-8'));assert r['status']=='ACTUAL_MOBILE_SCREENS_AXIOS_PHP_DATABASE_ACCEPTANCE_PASS'and all(v['pass']for v in r['checks'])
 assert r['actual_mobile_screen_logic']and r['actual_mobile_axios_csrf']and r['actual_php_mariadb']and not r['native_android_runtime_tested']
 assert all(hashlib.sha256((B/p).read_bytes()).hexdigest()==pin for p,pin in r['source_pins'].items()),'MOBILE_SOURCE_CHANGED_SINCE_TEST'
 resource=json.loads((D/name.replace('.json','-RESOURCE.json')).read_text());assert resource['status']=='PASS'
 results.append({'receipt':name,'sha256':hashlib.sha256((D/name).read_bytes()).hexdigest(),'checks':len(r['checks']),'scope':r.get('scope','APPOINTMENT_AND_COMPLAINT'if name=='MOBILE-SCREEN-HTTP-r1.json'else'THREE_DOCUMENT_TYPES_FICTIONAL_POLICY'),'lowest_available_host_bytes':resource['lowest_host_available_bytes']})
context=json.loads((D/'DOCUMENT-SCREEN-FIXTURE-CONTEXT.json').read_text());assert context['no_existing_account_activation_or_permission_changes']and context['personal_certification_within_24h']
report={'status':'ACTUAL_MOBILE_SERVICE_SCREEN_INTEGRATION_PASS_NATIVE_ACCEPTANCE_SEPARATE','results':results,'executed_checks':sum(r['checks']for r in results),
 'scope':'Actual current React mobile screen logic and actual Axios/CSRF serializer use a loopback-only HTTP adapter against real PHP/controller/service/MariaDB. Native widgets are inert substitutes;date-picker callback is selected explicitly.',
 'verified':['Resident normal login/session and server-derived capabilities','Eligible appointment directory/capacity,form review,automatic approval and duplicate-click suppression','Actual multipart complaint form,automatic receipt and duplicate-click suppression','Administrator normal captured OTP and appointment/complaint visibility','Test appointment cancellation and resident history','All three document forms,canonical purposes and business fields,current fee/policy acknowledgements,automatic approval and administrator visibility','Valid acknowledged repeat request receives the real24-hour duplicate409','Original personal credentials and private policy configuration unchanged'],
 'earlier_attempts_preserved':{'document_r1':'Harness omitted ReactNative.Platform.select;no document request sent. Offline omission reproduced.',
 'document_r2':'Harness wrongly required an integer fee-version ID;declared application contract correctly uses string;no document request sent.',
 'document_r3':'Business clearance passed;shared personal fixture certification hit409. Existing recent request confirmed;new isolated automation fixture used instead of weakening the duplicate guard.'},
 'fictional_transaction_fixture_is_not_genuine_kyc_approval':True,'production_connections':0,'real_email_model_biometric_calls':0,
 'native_camera_or_attachment_acceptance':False,'android_startup_passed':False,'physical_device_tested':False,'admin_browser_render_acceptance_for_new_records':False,
 'remaining':['Actual standalone Android startup/crash cause','Real native widgets,keyboard,camera,attachment and device networking','Complete native registration/facial and manual-review lifecycle','Official document/cashier approvals and issuance/physical-payment acceptance','Production and physical mobile-to-web acceptance']}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps({k:v for k,v in report.items()if k not in ['verified','earlier_attempts_preserved','remaining']}))
