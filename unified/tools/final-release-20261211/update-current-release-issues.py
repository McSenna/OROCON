"""Add current confirmed defects and acceptance gates to the existing tracker."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[2];p=B/'docs/PRODUCTION-ISSUE-TRACKER.json'
value=json.loads(p.read_bytes());issues=value['issues'];assert isinstance(issues,list)
rows=[
 ('FINAL-REGISTRATION-CLEANUP','LOCAL_FIXED_SIGNED_V16_BUILD_IN_PROGRESS',
  'Successful OCR temporary-image cleanup unmounted Review before the applicant could finish.',
  'Retain the live evidence-bound Review controller after deliberate native temporary-file cleanup; privacy retirement remains enforced.',
  'docs/verification/original-registration-restoration-current-20261211.json',
  'Verify signed code16 and perform affected physical acceptance under approved backend admission.'),
 ('FINAL-BASIC-ADMIN-OTP','LOCAL_FIXED_NOT_DEPLOYED',
  'The integration AuthController override sent an admitted basic-scope administrator OTP through a fictional-only inbox adapter.',
  'Use the inherited protected Gmail mail service only for admitted basic scope; no inbox fallback on transport failure.',
  'docs/verification/basic-admin-mail-correction-20261211-r1/RESULT.json',
  'Approved native Apache/private mail composition acceptance and consolidated deployment.'),
 ('FINAL-PRODUCTION-FIXTURE-DEPENDENCY','LOCAL_FIXED_PACKAGED_BOOTSTRAP_PASS',
  'Integration authorization unconditionally loaded a test fixture before selecting the official runtime.',
  'Load the fixture lazily only in isolated-development; omit the test directory from the production payload.',
  'docs/verification/coordinated-production-payload-20261211-r4/RESULT.json',
  'Retain native production admission and existing isolated local fixture behavior.'),
 ('FINAL-SCHEDULED-MAIL-BASIC-SCOPE','LOCAL_FIXED_NOT_DEPLOYED',
  'Scheduled-email policy accepted core release only and would reject a correctly admitted basic-registration release.',
  'Recognize the admitted basic scope while retaining separate email/private policy/source/expiry/unit/schedule safeguards.',
  'docs/verification/basic-scheduled-mail-regression-20261211-r1/RESULT.json',
  'Verify compatible scheduled-mail schema and actual private unit/runtime before activation.'),
 ('FINAL-PRODUCTION-PAYLOAD-METADATA','LOCAL_FIXED_REVIEW_SEALED',
  'Initial production-only package omitted the review SQL file hashed by the scheduled-email policy validator.',
  'Package that exact source metadata outside DocumentRoot; no DDL execution or worker authority is inferred.',
  'docs/verification/COORDINATED-CANDIDATES-SEALED-20261211-r2.json',
  'Use latest coordinated manifest and preserve previous packet revisions.'),
 ('FINAL-NATIVE-PRIVATE-RUNTIME','ACCEPTANCE_PENDING_NOT_ACTIVATED',
  'CLI inventory, local fixtures and generic physical SMS do not prove full private Apache registration/SMS dispatch.',
  'Require actual approved private source/configuration/HTTPS/evidence/SMTP/database/recipient/quota/runtime acceptance.',
  'docs/verification/coordinated-release-readiness-current-20261211.json',
  'Complete privileged runtime checks once actual activation authority/configuration is available; no extra SMS without distinct need and approval.'),
 ('FINAL-PRODUCTION-POLICIES-AND-CUTOVER','POLICY_AND_RELEASE_AUTHORITY_PENDING',
  'Actual registration/document policy approvals were reported unavailable; current-window backup/restore and final deployment authority are not complete.',
  'Use one consolidated institutional checklist; keep unapproved capabilities disabled and preserve all production data.',
  'docs/OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt',
  'Resolve listed decisions and current backup/restore, then request one exact coordinated production release authorization.'),
]
for identifier,status,root,corr,evidence,next_step in rows:
    row={'id':identifier,'status':status,'root_cause':root,'correction':corr,'evidence':evidence,
         'next':next_step,'production_changed':False,'accepted_baselines_preserved':True}
    index=next((i for i,v in enumerate(issues)if v.get('id')==identifier),None)
    if index is None:issues.append(row)
    else:issues[index]=row
value.setdefault('historical_overall_before_current_release',value.get('overall'))
value['overall']='ONE_AUTHORIZED_V16_BUILD_IN_PROGRESS_COORDINATED_PRODUCTION_RELEASE_HELD'
p.write_text(json.dumps(value,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
print(json.dumps({'status':'CURRENT_RELEASE_ISSUES_RECORDED','current_items':len(rows),'old_acceptance_preserved':True,'production_changed':False}))
