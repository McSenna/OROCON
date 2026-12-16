"""Bind completed checks to one v14 candidate. Never executes the build operator."""
from pathlib import Path
import hashlib,json,sys
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v14-20261210-r1';S=R/'source';D=B/'docs';E=D/'verification/mobile-v14-20261210'
assert sys.argv[1:]in [['--prepare-acceptance'],['--seal']]
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest();enc=lambda v:(json.dumps(v,indent=2)+'\n').encode()
def put(name,value):
 with(R/name).open('xb')as f:f.write(value if isinstance(value,bytes)else enc(value))
inventory=read(R/'SOURCE-INVENTORY.json');scope=read(R/'BUILD-SCOPE.json')
assert inventory['files']==237 and scope['version_code']==14
for row in inventory['inventory']:assert sha(S/row['path'])==row['sha256']
assert sha(R/'BUILD-SCOPE.json')==inventory['public_build_binding_sha256']
assert read(R/'PREBUILD-SOURCE-CHECKS.json')['status']=='PASS'and read(R/'PREFLIGHT-RESOURCE.json')['status']=='PASS'
assert read(R/'EXPORT-R2-RESOURCE.json')['status']=='PASS'
if sys.argv[1:]==['--prepare-acceptance']:
 out=S/'.build-private/v14-release-export-r2';files=[{'path':p.relative_to(out).as_posix(),'bytes':p.stat().st_size,'sha256':sha(p)}for p in sorted(out.rglob('*'))if p.is_file()]
 bundles=[r for r in files if r['path'].endswith('.hbc')];assert len(bundles)==1
 body=(out/bundles[0]['path']).read_bytes();assert body[:8].hex()=='c61fbc03c103191f'and b'https://oroconnect.tech/api/index.php'in body and inventory['public_build_binding_sha256'].encode()in body
 for name,p in scope['evidence'].items():assert sha(B/p['path'])==p['sha256']
 for name,p in scope['local_evidence'].items():assert sha(B/name)==p['sha256']
 mobile=read(D/'verification/local-baseline-20261209/mobile-v14-final-local-r6/RESULT.json');types=read(D/'verification/local-baseline-20261209/mobile-types-v14-final-local-r6/RESULT.json')
 assert mobile['status']=='PASS'and mobile['pass']==525 and types['status']=='PASS'
 for n,pin in mobile['source_pins'].items():assert sha(B/n)==pin and sha(S/Path(n).relative_to('mobile'))==pin
 document=read(D/'verification/local-development-20261210/MOBILE-DOCUMENT-SCREEN-HTTP-r6.json');assert len(document['checks'])==20 and all(c['pass']for c in document['checks'])
 put('RELEASE-EXPORT-INTEGRITY.json',{'status':'PASS','files':files,'hermes_header_verified':True,'official_api_and_binding_embedded':True,'android_runtime_execution':False})
 acceptance={'status':'AVAILABLE_V14_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING','tested_candidate_inventory_sha256':sha(R/'SOURCE-INVENTORY.json'),'mobile_tests':525,'typescript':'PASS','actual_mobile_document_checks':20,'actual_photo_upload_http':True,'source_config_archive_checks':len(read(R/'PREBUILD-SOURCE-CHECKS.json')['checks']),'native_cookie_negative_control':True,'resolved_release_graph_checked':True,'actual_php_session_checks':10,'network_dex_no_legacy_util':True,'actual_agp_resource_merge_negative_and_positive':True,'native_proofs_reused_only_for_unchanged_dependencies_and_native_source':True,'v13_physical_login_session_and_appointment_evidence_preserved':True,'v14_native_camera_gallery_or_device_acceptance':False,'real_gmail_delivery_tested_locally':False,'genuine_positive_facial_lifecycle_tested':False,'production_changed':False,'build_submitted':False}
 put('AVAILABLE-PREBUILD-ACCEPTANCE.json',acceptance)
 put('EXPO-DOCTOR-REVIEW.json',{'status':'INTENTIONAL_MAINTAINED_NATIVE_WARNING_REUSED_WITH_CURRENT_CONFIG_CHECKS','prior_review':'releases/android-v12-20261210-r1/EXPO-DOCTOR-REVIEW.json','prior_result':'17/18','intentional_warning':'Maintained native Android folders with explicit native configuration;custom CameraX/MLKit preserved','dependency_versions_unchanged':True,'current_full_plugin_eas_native_parser_autolink_icon_and_splash_checks':'PASS','warning_suppressed':False,'native_folder_deleted':False})
 # Sanitized observations from the completed read-only Expo query in this turn.
 # The operator queries the account again before any authorized upload/submission.
 put('ACCOUNT-SIGNER-ALLOWANCE.json',{'status':'OBSERVED_READONLY_EXPO_METADATA_NO_BUILD','evidence_origin':'Completed remote-metadata.cjs tool output,2026-12-10;not a simulated operator test','project_id':scope['project_id'],'signer_matches_preserved_apk':True,'default_signer_sha256':scope['signer_sha256'],'subscription':'Free','android_builds_used':7,'android_builds_limit':15,'active_android_builds':0,'existing_v14_builds':0,'build_started':False,'fresh_recheck_required_before_submission':True})
 livepins={r['path']:r['sha256']for r in scope['current_source_inputs']if r['path']not in ['.easignore','eas-ensure-android-sdk.cjs']}
 proof={'status':'V14_FROZEN_CANDIDATE_HERMES_EXPORT_PASS','source_pins':livepins,'frozen_source_inventory_sha256':sha(R/'SOURCE-INVENTORY.json'),'source_transforms':'Literal official package/code14,post-install hook,exact upload allowlist and public EAS binding;application TS/JS byte-identical to tested local source','actual_export_receipt':'releases/android-v14-20261210-r1/EXPORT-R2-RESOURCE.json','export_integrity':'releases/android-v14-20261210-r1/RELEASE-EXPORT-INTEGRITY.json','new_eas_builds':0,'android_runtime_tested':False,'production_changed':False}
 assert all(sha(B/'mobile'/n)==pin for n,pin in livepins.items());target=E/'HERMES-EXPORT-CONSOLIDATED.json';assert not target.exists();target.write_bytes(enc(proof))
 print(json.dumps({'status':'V14_ACTUAL_PREBUILD_ACCEPTANCE_BOUND_OPERATOR_GUARDS_AND_FINAL_SEAL_PENDING','files':237,'tests':525,'builds':0}))
else:
 assert not(R/'REVIEW-SHA256SUMS.txt').exists()
 guard=read(R/'OPERATOR-GUARD-TEST.json');assert guard['status']=='PASS'and len(guard['checks'])==15 and guard['actual_eas_builds']==0
 assert read(R/'AVAILABLE-PREBUILD-ACCEPTANCE.json')['status']=='AVAILABLE_V14_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING'
 put('PHYSICAL-ACCEPTANCE.txt',(D/'V14-CONFIGURATION-AND-DEVICE-GATES.txt').read_bytes())
 notes='''CONSOLIDATED OROCONNECT V14 — ONE FREE-PLAN BUILD REVIEW, NOT AUTHORIZATION

Preserve the accepted original-signed v13 APK,login/session/networking,automatic
appointments and APT-00000011 phone/database/admin evidence. Production R11 and
the official website download remain unchanged.

This237-file candidate combines ordinary complaint camera admission,system gallery
selection,existing-form camera return,preview/upload validation,four operational
tabs,in-flow OroBot access,compact calendar/slot presentation,formatted appointment
confirmation,early document configuration gating and branded restricted registration.
Native CameraX/MLKit/Guava,OkHttp5 alignment,exact OSGi packaging exclusion,
original project/package/signing identity and official HTTPS API are preserved.

Available checks:525/525 mobile cases across74files,final TypeScript,647 exact
configuration/dependency/native-parser/autolink/archive checks,and fresh frozen
candidate Hermes export pass. Twenty actual mobile document-form/Axios/CSRF/PHP/
MariaDB/admin checks pass with fictional policies. Actual local JPEG upload,
protected owner/admin reads,replay,rejection and notification pass. Compiled admin
intake1440/390browser checks pass. These are distinct layers,not physical camera
or Android layout acceptance. Existing native linkage/Gradle resource proofs are
reused only for unchanged source/dependencies. Fifteen inert submission guards pass.

Expo metadata observed the original signer,Free plan,7/15 Android allowance used,
no active build and no v14 build. The operator rechecks those conditions,frozen
source and this review;records ONE attempt before submission;freezes credentials;
rejects any existing v14 attempt/build,paid plan,changed signer or exhausted quota.
No paid fallback,automatic retry,website deployment or APK publication is allowed.

Real document requirements/fees and registration/KYC activation remain policy gated.
Captured local OTP is not genuine Gmail delivery acceptance;positive genuine facial
comparison and full authorized evidence/review lifecycle remain pending. No fake
AI scores count as proof. Physical v14 startup/login/session,camera/gallery/file-URI
upload,responsive layout and available service workflows must be accepted after
signed APK verification. TextBee remains deferred until physical acceptance.

Approve this exact manifest for ONE build only when ready. Do not run start-build
without the owner's separate explicit approval. Official publication follows
physical acceptance and the final guarded consolidated website/backend deployment.
'''
 put('APPROVAL-NOTES.txt',notes.encode())
 names=['BUILD-SCOPE.json','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','PUBLIC-SOURCE.tar','PUBLIC-ARCHIVE-INTEGRITY.json','V13-TO-V14-DELTA.json','ARCHIVE-INSPECTION.json','PREBUILD-SOURCE-CHECKS.json','PREFLIGHT-RESOURCE.json','EXPORT-R2-RESOURCE.json','RELEASE-EXPORT-INTEGRITY.json','AVAILABLE-PREBUILD-ACCEPTANCE.json','EXPO-DOCTOR-REVIEW.json','ACCOUNT-SIGNER-ALLOWANCE.json','OPERATOR-GUARD-TEST.json','APPROVAL-NOTES.txt','PHYSICAL-ACCEPTANCE.txt','start-build.cjs','remote-metadata.cjs']
 manifest=''.join(sha(R/n)+'  '+n+'\n'for n in sorted(names));put('REVIEW-SHA256SUMS.txt',manifest.encode());pin=sha(R/'REVIEW-SHA256SUMS.txt')
 for line in manifest.splitlines():h,n=line.split('  ',1);assert sha(R/n)==h
 put('FINAL-REVIEW-READBACK.json',{'status':'V14_CONSOLIDATED_REVIEW_SEALED_BUILD_APPROVAL_PENDING','review_sha256':pin,'files':237,'build_submitted':False,'new_eas_builds':0,'production_changed':False,'physical_v14_tested':False})
 print(json.dumps({'status':'V14_CONSOLIDATED_REVIEW_SEALED_BUILD_APPROVAL_PENDING','review_sha256':pin,'files':237,'new_builds':0,'production_changed':False}))
