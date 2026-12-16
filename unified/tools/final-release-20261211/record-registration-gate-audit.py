"""Publish exact gate diagnosis and reviewed backend correction; local evidence only."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[2];D=B/'docs';V=D/'verification';W=B/'releases/official-coordinated-deployment-20261211-r4';R=B/'releases/registration-activation-v16-20261211-r3'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
staff=read(V/'basic-staff-scope-correction-20261211-r1/RESULT.json');payload=read(V/'coordinated-production-payload-20261211-r5/RESULT.json');binding=read(V/'registration-runtime-binding-check-20261211-r3.json')
assert staff['status']==payload['status']=='PASS'and binding['status']=='INACTIVE_REGISTRATION_RUNTIME_BINDING_CHECK_PASS'
old=B/'releases/official-coordinated-deployment-20261211-r3';inventory=read(old/'PAYLOAD-INVENTORY.json')['inventory'];source_delta=[];reused_backend_members=0
for row in inventory:
 name=row['path']
 if name.startswith('backend/')and'/vendor/'not in name and name.endswith('.php'):
  assert(B/name).is_file()
  if sha(B/name)!=row['sha256']:source_delta.append(name)
  else:reused_backend_members+=1
assert sorted(source_delta)==sorted(['backend/services/OfficialStaffCompatibility.php','backend/services/BasicRegistrationProductionPolicy.php'])
mobile=read(V/'v16-registration-admission-contract-20261211-r3.json')
assert all(sha(B/'mobile'/name)==pin for name,pin in mobile['source_sha256'].items())
gates=[
 {'id':'R11-CORE-ROUTE-FENCE','class':'RELEASE_SCOPE_POLICY','evidence':'Last protected config read:core-services-kyc-disabled;public/real-ID flags false;basic artifacts absent. Public GET503.','source':'backend/unified-router.php:20','action':'Deploy reviewed basic-capable backend and approved basic scope/config;do not flip identity flags while retaining core scope.'},
 {'id':'V16-CAPABILITY-CONTRACT','class':'CLIENT_PRESENTATION_AND_CONTRACT','source':'mobile/src/features/module01aIntegration/BasicRegistrationEntry.tsx:14','action':'Return valid basic capability response after actual server admission;no mobile rebuild indicated.'},
 {'id':'BASIC-SERVER-ENABLEMENT','class':'OPERATOR_RUNTIME_BINDING','required_variables':['OROCONNECT_UNIFIED_CONFIG','OROCONNECT_UNIFIED_CONFIG_SHA256','OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED','OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256','OROCONNECT_BASIC_VHOST'],'exact_current_production_values':'NOT_SEPARATELY_READ','source':'backend/services/BasicRegistrationPrivatePolicy.php:44','action':'Populate only with approved private artifacts/source/native bindings under deployment authority.'},
 {'id':'POLICY-RECORDS','class':'ADMINISTRATIVE_RELEASE_APPROVAL','institutional_keys':11,'artifacts':['basic','notices','profiles','retention','masterlist'],'source':'backend/services/BasicRegistrationProductionPolicy.php:33','action':'Actual controller/custodian/reviewer decisions or existing approved sources;no fictional approvals.'},
 {'id':'NATIVE-TECHNICAL-BOUNDARY','class':'SECURITY_AND_CORRECTNESS','source':'backend/services/BasicRegistrationProductionRuntime.php:35','action':'Actual HTTPS/SAPI/vhost/origin/source,private evidence/key/upload,Tesseract,Gmail quota and DB checks;preserve ownership/CSRF/manual review.'},
 {'id':'NATIVE-PREACCEPTANCE-SEQUENCE','class':'PROJECT_RELEASE_PROCESS_PREREQUISITE','source':'backend/services/BasicRegistrationProductionPolicy.php:34','action':'Complete a genuine approved controlled native acceptance execution path before public admission;do not mark physical_basic_registration true solely to unlock a first test.'},
 {'id':'EXISTING-ADMIN-COMPATIBILITY','class':'CONFIRMED_DEFECT_LOCAL_FIXED_NOT_DEPLOYED','source':'backend/services/OfficialStaffCompatibility.php:18','action':'Use corrected backend revision preserving the same exact legacy staff map after private verification;assign actual verified reviewers independently.'},
 {'id':'CUTOVER','class':'DEPLOYMENT_AUTHORIZATION_AND_RECOVERY','action':'Current protected backup/isolated restore,writer closure,schema/runtime checks and exact coordinated authorization;keep SMS and unapproved issuance disabled.'}]
record={'status':'EXACT_REGISTRATION_GATES_AUDITED_STAFF_SCOPE_DEFECT_FIXED_RELEASE_HELD','date_manila':'2026-12-11','human_report':'docs/REGISTRATION-GATE-MAP-20261211.txt','gates':gates,
 'apk_rebuild_required_for_existing_flow':False,'signed_v16_unchanged':True,'backend_review':W.relative_to(B).as_posix(),'backend_manifest_sha256':sha(W/'REVIEW-SHA256SUMS.txt'),'payload_sha256':sha(W/'PRODUCTION-PAYLOAD.tar'),
 'activation_packet':R.relative_to(B).as_posix(),'activation_manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'source_manifest_sha256':binding['source_manifest_sha256'],
 'local_scope_correction':'PASS_5_AFFECTED_SUITES','backend_source_delta':source_delta,'other_backend_php_members_identical_to_prior_review':reused_backend_members,'mobile_gate_and_flow_source_members_identical':len(mobile['source_sha256']),
 'isolated_actual_registration_form_api_tesseract_mariadb_admin':'PASS_18_PRESERVED_NO_UNCHANGED_WORKFLOW_RERUN','current_existing_local_account_admin_otp_and_login':'PASS_8_OWNER_RUN','genuine_gmail_inbox_acceptance':'PRIOR_PASS_REUSED_NO_EMAIL_RESENT',
 'actual_android_full_registration':'NOT_TESTED_SERVER_ADMISSION_PENDING','actual_private_apache_basic_runtime':'NOT_ACCEPTED','institutional_approval_obtained':False,'private_configuration_loaded':False,
 'policy_vs_security_explanation':'Formal named records/digests and release receipt bits are project governance;they are not inherent Android/Expo/Gmail requirements or asserted universal legal requirements. Security and actual processing authorization remain required.',
 'otp':'Review,evidence-bound,existing600second expiry/5attempts/60second resend;preserve approved sender and admin email grant','facial':'OPTIONAL_NOT_REQUIRED_BY_BASIC_MANUAL_PATH','textbee':'POSTPONED',
 'production_changed':False,'account_statuses_changed':False,'existing_sessions_revoked':False,'new_builds':0,'emails_sent':0,'sms_sent':0}
(V/'registration-gate-audit-current-20261211.json').write_text(json.dumps(record,indent=2)+'\n',encoding='utf-8')
for name in ['coordinated-release-readiness-current-20261211.json','official-coordinated-release-current-20261211.json']:
 p=V/name;v=read(p);v['registration_gate_audit']=record
 if name=='coordinated-release-readiness-current-20261211.json':
  v.update(website_backend_review=record['backend_review'],website_backend_manifest_sha256=record['backend_manifest_sha256'],production_payload_sha256=record['payload_sha256'])
  v['confirmed_corrections'].append('Basic release scope dropped exact preserved staff compatibility;corrected without granting reviewer/financial authority.')if'Basic release scope dropped exact preserved staff compatibility;corrected without granting reviewer/financial authority.'not in v['confirmed_corrections']else None
 p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']:
 p=D/name;v=read(p);v['registration_gate_audit']=record
 if name=='PRODUCTION-ISSUE-TRACKER.json':
  item={'id':'BASIC-PRESERVED-STAFF-SCOPE','status':'LOCAL_FIXED_5_SUITES_PASS_REVIEWED_NOT_DEPLOYED','root_cause':staff['defect'],'correction':staff['correction'],'evidence':'docs/verification/basic-staff-scope-correction-20261211-r1/RESULT.json','next':'Use latest backend/activation manifests;retain independent verified-reviewer assignment;complete approval/native acceptance and authorized cutover.','production_changed':False}
  match=next((i for i,vv in enumerate(v['issues'])if vv.get('id')==item['id']),None)
  if match is None:v['issues'].append(item)
  else:v['issues'][match]=item
 p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
update='''
CURRENT EXACT-GATE AUDIT AND STAFF COMPATIBILITY CORRECTION - 2026-12-11
Read REGISTRATION-GATE-MAP-20261211.txt for exact fields,5 trusted basic variables,
capability contract,error checks,security/admin/process distinction and actions.
Current backend review: releases/official-coordinated-deployment-20261211-r4
Backend manifest459bff8209f81c9465250cb685d125a675f3b6d4a68c290b61fb5b4d3de6a1d4
Payload5a63c53863a5a97d30220b2d995253c9e8e1f68023cc762d63969d3d639eaf12
Current inactive activation: releases/registration-activation-v16-20261211-r3
Activation manifestfd535808a1e6fda517c94ab279404e9f189a104eb2146b79115540bff141c552
Only2 runtime files differ from prior held backend;664 payload members and signed
v16 remain unchanged. Existing narrow administrator compatibility would have
been discarded when switching to basic scope;the affected correction now retains
it behind actual private-release verification. It does not grant identity-review
or financial authority or modify an account.5 affected suites PASS;the revised
payload integrity/closure/bootstrap and inactive source binding pass. Existing
18-form/API/database/admin and fresh8-check local evidence remain valid at their
documented scopes;actual native/private registration acceptance remains pending.
Do not use earlier copied component references inside historical packets to
authorize a newer release. Use the current manifest references in this update.
Formal approval records are project release-governance requirements,distinct
from security checks and not asserted to be inherent Android/Expo/Gmail rules.
Keep genuine processing permission,OTP/ownership/private evidence/manual review.
Existing Gmail/admin email grant must be preserved when merging release metadata.
The physical-preacceptance prerequisite needs actual approved native test evidence;
signing a policy document cannot substitute for it. No gate was bypassed.
No APK rebuild,production change,real email or SMS occurred.TextBee is postponed.
'''
marker='\nCURRENT EXACT-GATE AUDIT AND STAFF COMPATIBILITY CORRECTION - 2026-12-11\n'
for name in ['V16-REGISTRATION-ACTIVATION-STATUS-20261211.txt','COORDINATED-RELEASE-READINESS-20261211-r2.txt','BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt']:
 p=D/name;t=p.read_text(encoding='utf-8');p.write_text(t.split(marker)[0]+update,encoding='utf-8')
print(json.dumps({'status':record['status'],'changed_runtime_files':2,'other_backend_php_members_unchanged':reused_backend_members,'mobile_gate_flow_members_unchanged':len(mobile['source_sha256']),'new_builds':0,'production_changed':False}))
