"""Bind the current inactive activation packet into existing release evidence."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[2];D=B/'docs';V=D/'verification'
proof=json.loads((V/'registration-runtime-binding-check-20261211-r2.json').read_bytes())
assert proof['status']=='INACTIVE_REGISTRATION_RUNTIME_BINDING_CHECK_PASS'
packet=proof['packet'];record={
 'status':'REVIEWED_INACTIVE_REGISTRATION_ACTIVATION_PACKET_READY_FOR_INSTITUTIONAL_INPUT',
 'date_manila':'2026-12-11','packet':packet,'manifest_sha256':proof['manifest_sha256'],
 'source_manifest_sha256':proof['source_manifest_sha256'],'policy_drafts':5,'packet_files_verified':15,'runtime_source_entries':665,
 'new_checks':'39 actual PHP refusal checks for incomplete drafts;665 source bindings match sealed payload inventory;no completed app regression repeated',
 'owner_action':'Have authorized controller complete DECISIONS-TO-COMPLETE.json/human decision handoff or identify existing approved sources;include role/authority,reference,version,effective/expiry dates.',
 'institutional_approval_obtained':False,'private_configuration_preparation':'Inactive preserve-existing-values changeset;actual paths/secrets/approved policy/receipts remain protected-server work',
 'native_acceptance_precondition':'Do not assert accepted.physical_basic_registration before actual native acceptance. Agree a permitted controlled acceptance execution path before public admission;no fabricated pass or automatic fallback.',
 'apk':'Retain signed code16;no new mobile defect or rebuild indicated','gmail_otp':'Review,evidence-bound','facial':'Optional;basic manual staff approval retained','textbee':'POSTPONED_NO_SEND_OR_WORKER_ACTIVATION',
 'production_changed':False,'apk_rebuilt':False,'credentials_copied':False,'public_registration_enabled':False,'deployment_authorized':False}
(V/'registration-activation-preparation-current-20261211.json').write_text(json.dumps(record,indent=2)+'\n',encoding='utf-8')
for name in ['coordinated-release-readiness-current-20261211.json','official-coordinated-release-current-20261211.json']:
 p=V/name;value=json.loads(p.read_bytes());value['current_registration_activation_preparation']=record;p.write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8')
for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']:
 p=D/name;value=json.loads(p.read_bytes());value['current_registration_activation_preparation']=record
 if name=='PRODUCTION-ISSUE-TRACKER.json':
  issue={'id':'REGISTRATION-V16-ACTIVATION-INPUTS','status':'INACTIVE_CONFIG_AND_SOURCE_BINDING_PREPARED_APPROVAL_AND_NATIVE_ACCEPTANCE_PENDING','root_cause':'R11 core scope and absent approved basic artifacts prevent registration;native acceptance prerequisite remains unperformed.',
   'correction':'Prepared five inactive policy drafts, exact source-manifest binding, preserve-existing private changeset, approver decision record and ordered acceptance/cutover procedure.',
   'evidence':'docs/verification/registration-runtime-binding-check-20261211-r2.json','next':'Actual responsible-official decision,approved private config/runtime acceptance and coordinated production authorization. Keep SMS postponed.','production_changed':False}
  found=next((i for i,v in enumerate(value['issues'])if v.get('id')==issue['id']),None)
  if found is None:value['issues'].append(issue)
  else:value['issues'][found]=issue
 p.write_text(json.dumps(value,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
update='''
CURRENT ACTIVATION PREPARATION - 2026-12-11
Reviewed inactive packet: releases/registration-activation-v16-20261211-r2.
Manifest SHA256: 1cb83cbebf096435d068dd8b22f735cf8bf94a5452671c77f52273bcdfafb36a
The packet15 members and665 source bindings match the existing sealed production
payload inventory. Five policy drafts remain unapproved;39 actual PHP checks
confirmed their refusal. All completed app checks are reused rather than rerun.
Private configuration is prepared as a preserve-existing-values changeset, not a
replacement secrets file. Actual approval references/paths/receipts remain blank.
Do not load the drafts or enable a server flag to bypass missing acceptance.
The owner supplies the actual controller decision or approved document locations
using DECISIONS-TO-COMPLETE.json and the human approval handoff. No institutional
approval has been obtained. Native/private runtime and full Android registration
acceptance remain pending;the existing policy requires actual physical acceptance
before public admission. Agree a controlled authorized acceptance execution path;
never mark that gate passed simply to perform its first test.
Signed v16/backend payload remain unchanged. OTP stays in Review, facial remains
optional,manual staff activation remains required,and TextBee remains postponed.
No real email/SMS,build,deployment,public registration or credential copying occurred.
'''
marker='\nCURRENT ACTIVATION PREPARATION - 2026-12-11\n'
for name in ['V16-REGISTRATION-ACTIVATION-STATUS-20261211.txt','COORDINATED-RELEASE-READINESS-20261211-r2.txt','BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt']:
 p=D/name;text=p.read_text(encoding='utf-8');text=text.split(marker)[0]+update;p.write_text(text,encoding='utf-8')
print(json.dumps({'status':record['status'],'packet':packet,'manifest_sha256':proof['manifest_sha256'],'production_changed':False,'new_builds':0,'sms_sent':0}))
