"""Record scoped owner evidence and registration diagnosis; no remote actions."""
from pathlib import Path
from datetime import datetime,timezone
import hashlib,json
B=Path(__file__).resolve().parents[2];D=B/'docs';V=D/'verification'
out=V/'v16-registration-followup-current-20261211.json'
read=lambda p:json.loads(p.read_bytes())
contract=read(V/'v16-registration-admission-contract-20261211-r3.json')
assert contract['status']=='V16_RELEASE_MODE_REGISTRATION_ADMISSION_CONTRACT_PASS'
public=sorted(V.glob('public-basic-registration-*.json'))[-1]
observation=read(public);assert observation['http_status']==503
prior=read(V/'active-production-policy-owner-read-20261211-r2.json')
assert prior['registration']['scope']=='core-services-kyc-disabled'
assert prior['registration']['public_registration_authorized']is False and prior['registration']['real_id_processing_authorized']is False
flow=read(V/'restored-registration-http-20261211-r1.json')
assert flow['status']=='RESTORED_REGISTRATION_FORM_HTTP_ADMIN_ACCEPTANCE_PASS'and all(x['pass']for x in flow['checks'])
assert len(flow['checks'])==18
local=V/'existing-restored-registration-owner-result-20261211-r1.json'
followup=read(local)if local.exists()else None
if followup:
 assert followup['status']=='CURRENT_EXISTING_FICTIONAL_REGISTRATION_BACKEND_ACCEPTANCE_PASS'and followup['checks_passed']==8
 assert followup['production_changed']is False and followup['genuine_emails_sent']==0 and followup['sms_sent']==0
result={
 'status':'V16_CONTAINS_RESTORED_REGISTRATION_BACKEND_ACTIVATION_HELD',
 'date_manila':'2026-12-11','recorded_at':datetime.now(timezone.utc).isoformat(),
 'owner_physical_evidence':{'registration_screen_opens':True,'restricted_notice_visible':True,
   'full_four_step_registration':'NOT_TESTED_SERVER_RESTRICTED','retained_login':'NOT_CONFIRMED_IN_THIS_REPLY','other_v16_core_checks':'NOT_CONFIRMED_IN_THIS_REPLY'},
 'live_capability':{'evidence':public.relative_to(D).as_posix(),'http_status':observation['http_status'],'admitted':False},
 'last_successful_protected_policy_read':{'evidence':'verification/active-production-policy-owner-read-20261211-r2.json',
   'scope':prior['registration']['scope'],'public_registration_authorized':False,'real_id_processing_authorized':False,'basic_artifacts_present':False},
 'latest_ssh_source_metadata':'UNCONFIRMED_EXIT_1_NO_RETRY_NO_PRIVATE_OUTPUT',
 'release_mode_gate':{'status':'PASS','checks':len(contract['checks']),'evidence':'verification/v16-registration-admission-contract-20261211-r3.json',
   'php_public_projection_executed':True,'capability_response_substituted':True,'native_widgets_substituted':True},
 'apk_rebuild_required_for_existing_four_step_flow':False,
 'backend_requirement':'Reviewed backend/admin deployment plus approved private basic policy/runtime admission; changing a flag in R11 is insufficient.',
 'otp_timing':'Review after evidence-bound details confirmation; genuine Gmail delivery previously accepted locally',
 'facial_comparison_required':False,'automatic_identity_activation':False,
 'preserved_end_to_end_local':{'checks':18,'actual_php_tesseract_mariadb_admin':True,'native_widgets_substituted':True,'captured_local_otp':True,'evidence':'verification/restored-registration-http-20261211-r1.json'},
 'genuine_gmail_previous_acceptance':'PASS_PRESERVED_V15_INTEGRATION_ACCEPTANCE_REPORT_NOT_RESENT',
 'fresh_existing_local_case':followup or{'status':'NOT_EXECUTED_APPROVAL_REVIEW_OUT_OF_WORKSPACE_CREDITS','unsafe_determination':False,'owner_helper':'tools/final-release-20261211/owner-check-existing-registration.py'},
 'new_offline_harness_initial_stops':{'r1':'Missing fixture failure detail; preserved','r2':'React act combined refresh and promise resolution before effect ran; split act phases; no app correction required'},
 'institutional_approval':'NOT_OBTAINED_PREVIOUSLY_REPORTED_UNAVAILABLE',
 'approval_handoff':'docs/REGISTRATION-V16-ACTIVATION-DECISION-20261211.txt',
 'textbee':'POSTPONED_OWNER_INSTRUCTION_NO_KEY_OR_DEVICE_CHANGES',
 'mobile_source_changes':0,'backend_source_changes':0,'new_eas_builds':0,'production_changed':False,'emails_sent':0,'sms_sent':0,
 'sealed_android_manifest_unchanged':hashlib.sha256((B/'releases/android-final-v16-20261211-r2/REVIEW-SHA256SUMS.txt').read_bytes()).hexdigest()=='93a15842ea6bbf247e330f2a42008546aab48d520ae50c5c31e61a306c708b6a',
 'sealed_backend_manifest_unchanged':hashlib.sha256((B/'releases/official-coordinated-deployment-20261211-r3/REVIEW-SHA256SUMS.txt').read_bytes()).hexdigest()=='14ddbe0eea116e160556722204db127e0be1eab6bd944a44a707ab8bca328c18'}
assert result['sealed_android_manifest_unchanged']and result['sealed_backend_manifest_unchanged']
out.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
text='''OROCONNECT V16 - REGISTRATION ACTIVATION FOLLOW-UP - 2026-12-11
The owner confirmed that v16 Registration opens and shows the current server
restriction. Full native registration and the other v16 core upgrade checks are
not inferred from that reply. Prior physical v14/v15 evidence remains preserved.

DIAGNOSIS
The live public basic-capability endpoint returns HTTP503. Last successful
protected-policy read: core-services-kyc-disabled, public registration and real
ID processing both false, no approved basic artifact references. The newest SSH
source-metadata probe failed without private output; it does not replace that
protected policy receipt or prove source freshness. No blind retry was performed.

V16 ALREADY CONTAINS THE ORIGINAL FOUR-STEP FORM
Eight new offline release-mode checks pass against source identical to signed
v16: denied/fictional capabilities do not mount the form; the actual PHP public
capability projection, when admitted in the test, reveals original Account Setup
and four-stage progress. OTP is in Review and facial processing stays optional.
The test substitutes the server response and native widgets. It does not prove
actual Apache admission or Android capture. No new APK is indicated for exposing
this existing workflow. A confirmed future mobile defect would be assessed then.

REQUIRED BACKEND WORK
Deploy the already reviewed independent basic router/runtime and administrator
changes, with an actually approved private policy/source/database/runtime binding.
Merely changing the old core-release flag is insufficient and would fail its
validator. Basic runtime validates protected source, five policy artifacts, actual
HTTPS Apache binding, private encrypted storage, genuine Tesseract, Gmail OTP
quotas, assigned reviewers, Masterlist/duplicate safety and manual activation.
Do not mark pending native/physical acceptance as passed to open the route.

TEST EVIDENCE
The previous18 actual restored-form/client/PHP/Tesseract/MariaDB/admin checks
remain PASS: OCR, Review-bound local OTP, pending persistence, private evidence,
Masterlist match, manual staff activation and fresh authenticated login. Native
widgets were substituted and this test captured OTP locally. Earlier genuine
Gmail delivery and full local activation acceptance are retained separately.
A fresh check of that existing fictional case is prepared, without creating a
new registration or sending mail/SMS. Automatic approval review ran out of
workspace credits before execution; it did not determine the action unsafe.
Owner-run helper output remains pending unless recorded in the JSON companion.

ONE APPROVAL HANDOFF
REGISTRATION-V16-ACTIVATION-DECISION-20261211.txt assigns the exact decision set to
the responsible barangay/controller, Masterlist custodian, privacy/evidence/key
custodians, reviewers and Gmail operator. No actual approval has been obtained.
The operator must bind their approved artifacts and actual native acceptance,
then obtain coordinated production deployment authorization after current backup
and restore checks. Development/build approval cannot substitute for that record.

TextBee is postponed. Existing keys/device/delivery evidence remain unchanged.
SMS is not a prerequisite for basic Gmail/manual-review registration. Existing
accounts, sessions, records, R11, signed v16 and both sealed manifests are intact.
No new app/backend source changes, cloud build, production activation, real email
or SMS occurred during this diagnosis. This work updates tests and evidence only.
'''
if followup:
 text=text.replace('A fresh check of that existing fictional case is prepared, without creating a\nnew registration or sending mail/SMS. Automatic approval review ran out of\nworkspace credits before execution; it did not determine the action unsafe.\nOwner-run helper output remains pending unless recorded in the JSON companion.',
  'The owner completed the prepared current-localhost check:8 checks PASS, exit0.\nThe existing sealed intake/Masterlist link remains persisted, protected admin\naccess and normal captured administrator OTP work, and fresh resident login/\ncookie session work. No new account, Masterlist record or decision was created.\nNo real email/SMS or production change occurred. Initial automatic approval\nreview had stopped before execution because workspace credits were exhausted;\nthe successful normal-owner execution resolves that local test handoff.')
(D/'V16-REGISTRATION-ACTIVATION-STATUS-20261211.txt').write_text(text,encoding='utf-8')
for name in ['BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt','OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt']:
 p=D/name;old=p.read_text(encoding='utf-8');marker='CURRENT V16 REGISTRATION FOLLOW-UP - 2026-12-11\n'
 if not old.startswith(marker):
  p.write_text(marker+'Signed v16 includes the restored four-step form. Backend admission remains held.\nLatest status: V16-REGISTRATION-ACTIVATION-STATUS-20261211.txt.\nActionable decision record: REGISTRATION-V16-ACTIVATION-DECISION-20261211.txt.\nTextBee is postponed by the latest owner instruction; it does not block basic\nGmail/manual registration. Existing accepted SMS evidence and configuration stay.\nEarlier dated details below are historical; they do not authorize another build.\n\n'+old,encoding='utf-8')
for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']:
 p=D/name;v=read(p);v['current_v16_registration_followup']=result
 if name=='PRODUCTION-ISSUE-TRACKER.json':
  for issue in v['issues']:
   if issue.get('id')=='FINAL-NATIVE-PRIVATE-RUNTIME':issue['next']='Registration native/runtime acceptance remains pending actual approval. TextBee work is postponed by the latest owner instruction.'
 p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
p=V/'coordinated-release-readiness-current-20261211.json';v=read(p);v['current_v16_registration_followup']=result
for row in v['matrix']:
 if row['feature']=='TextBee SMS':row['current_work']='POSTPONED_OWNER_INSTRUCTION_PRESERVE_PRIOR_ACCEPTANCE'
v['current_official_v16_build']['physical_code16_acceptance']='PARTIAL_REGISTRATION_RESTRICTED_SCREEN_OWNER_CONFIRMED_OTHER_CHECKS_UNCONFIRMED'
p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
p=D/'COORDINATED-RELEASE-READINESS-20261211-r2.txt';t=p.read_text();marker='\nLATEST REGISTRATION FOLLOW-UP AND TEXTBEE POSTPONEMENT\n';t=t.split(marker)[0]+marker+'See V16-REGISTRATION-ACTIVATION-STATUS-20261211.txt and its JSON evidence.\nOnly v16 restricted Registration screen operation is physically confirmed in\nthe latest reply. Full native registration is not accepted. TextBee is postponed\nand is not a basic-registration release prerequisite; earlier SMS participation\nitems above remain historical until separately resumed. No new build indicated.\n';p.write_text(t,encoding='utf-8')
print(json.dumps({'status':result['status'],'release_mode_contract_checks':len(contract['checks']),'new_apk_required_for_existing_flow':False,'textbee':'POSTPONED','production_changed':False,'institutional_approval_obtained':False}))
