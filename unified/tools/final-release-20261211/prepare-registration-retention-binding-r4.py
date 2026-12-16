"""Inactive private changeset for reviewed R5; no approvals/secrets/deployment."""
from pathlib import Path
import hashlib,json,shutil
B=Path(__file__).resolve().parents[2];P=B/'releases/registration-activation-v16-20261211-r3';R=B/'releases/registration-activation-v16-20261211-r4';W=B/'releases/official-coordinated-deployment-20261211-r5'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest();assert not R.exists(),'PRESERVE_ACTIVATION_REVIEW'
assert sha(P/'REVIEW-SHA256SUMS.txt')=='fd535808a1e6fda517c94ab279404e9f189a104eb2146b79115540bff141c552'
assert sha(W/'REVIEW-SHA256SUMS.txt')=='f954374d93325c076292ba2de4cbf0f7b2a61022206d85e50e80c4592dc6e0cd'
assert json.loads((B/'docs/verification/coordinated-production-payload-20261211-r6/RESULT.json').read_bytes())['status']=='PASS'
shutil.copytree(P,R);rows=json.loads((W/'PAYLOAD-INVENTORY.json').read_bytes())['inventory'];source={v['path']:v['sha256']for v in rows if not v['path'].endswith('.sql')};assert len(source)==667
manifest=R/'BASIC-RUNTIME-SOURCE-SHA256SUMS.txt';manifest.write_text(''.join(source[n]+'  '+n+'\n'for n in sorted(source)),encoding='utf-8',newline='\n');digest=sha(manifest)
p=R/'drafts/release.DRAFT.json';v=json.loads(p.read_bytes());v['source_manifest_sha256']=digest;p.write_text(json.dumps(v,indent=2)+'\n')
p=R/'drafts/retention.DRAFT.json';v=json.loads(p.read_bytes());v.update(execution_authorized=False,expires_at=0);p.write_text(json.dumps(v,indent=2)+'\n')
p=R/'PRIVATE-CONFIGURATION-CHANGESET.DRAFT.json';v=json.loads(p.read_bytes());a=v['intended_after_approval'];a['source_manifest']['sha256']=digest
a['retention_operator_user_id']=None
a['registration_recovery']={'execution_authorized':False,'backup_directory':None,'journal':{'execution_authorized':False,'dataset_id':None,'directory':None,'key_file':None,'minimum_sequence':0,'checkpoint_sha256':None,'expires_at':0,'approval_reference':None}}
v['preserve_existing_values']+=['staff_capabilities: merge only explicitly approved basic-retention grants for the assigned existing reviewer;no replacement map','existing recovery journal/key/checkpoint if already present;never initialize over it']
v['conditional_private_operator_authorization']={'assigned_actor':None,'controller_and_custodian_approval_reference':None,'capabilities':[],'process_environment_enable_flag':'OROCONNECT_BASIC_RETENTION_EXECUTION_ENABLED=1','no_http_route_or_timer':True}
p.write_text(json.dumps(v,indent=2)+'\n')
p=R/'RELEASE-COMPONENTS.json';v=json.loads(p.read_bytes());v['backend_admin'].update(directory=W.relative_to(B).as_posix(),manifest_sha256=sha(W/'REVIEW-SHA256SUMS.txt'),payload_sha256=sha(W/'PRODUCTION-PAYLOAD.tar'),files=668);p.write_text(json.dumps(v,indent=2)+'\n')
p=R/'RUNTIME-BINDING-REVIEW.json';v=json.loads(p.read_bytes());v.update(source_manifest_sha256=digest,source_members=667,previous_review=P.relative_to(B).as_posix(),previous_manifest_sha256=sha(P/'REVIEW-SHA256SUMS.txt'),backend_review=W.relative_to(B).as_posix(),backend_changed_runtime_members=json.loads((W/'DEPLOYMENT-PLAN.json').read_bytes())['changed_runtime_members'],policy_artifacts_changed=['retention: inactive execution=false/expiry=0 only; no approved schedule'],new_native_acceptance_claimed=False);p.write_text(json.dumps(v,indent=2)+'\n')
shutil.copyfile(B/'docs/REGISTRATION-OFFICIAL-DECISION-ONE-PAGE-20261211.txt',R/'OFFICIAL-DECISION-ONE-PAGE.txt')
(R/'BASIC-RETENTION-OPERATOR-REVIEW.txt').write_text('''REVIEW ONLY - NO PRODUCTION OR ERASURE AUTHORIZATION
The same existing backend now has a private basic-registration retention operator.
No HTTP route, timer or default deletion schedule is installed. Public registration
and TextBee stay held. Preserve existing account permissions, upload/key roots,
Gmail secrets, sessions, R11 and all completed acceptance evidence.

Before capture admission, approve/bind and initialize the external recovery journal
outside DB/backup restoration roots. Reuse an existing approved journal/checkpoint
and key where present; NEVER initialize over an existing/partial journal. If no
approved key exists, key provisioning/custody requires the responsible custodian;
this packet generates none. This journal is operational recovery protection,
not a facial-verification prerequisite. Do not set native acceptance true to test it.

The private operator needs the exact approved basic config/source/release pins,
OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED=1 in its OWN process environment,
and OROCONNECT_BASIC_RETENTION_EXECUTION_ENABLED=1 separately. Operator-only
environment changes do not switch the existing Apache routing/configuration.
An explicitly assigned existing verified basic reviewer must have ONLY the
approved basic_registration.retention.initialize / erase / retention_hold /
retention_release / consent_withdrawn capabilities. Never replace the staff map
or grant identity review, financial or retention powers to all administrators.

After privileged staging and actual custodian authorization, the CLI entry is:
backend/jobs/basic-registration-retention.php
Arguments: initialize identity_documents
OR: <action> <category> <intake-public-id> <evidence-public-id> <operation-id>
For retention_release append the original hold ID. IDs are fixed32-hex existing
locators; a fresh operation ID does not authorize retry of an uncertain erasure.
Do not execute these placeholders or place credentials/key bytes in arguments.

Supported approved categories: identity_documents; ocr_results/revisions jointly.
OCR/revision rules must be identical before joint metadata minimization. Canonical
SQL reservation category is intake_metadata; do not change immutable triggers.
Supported triggers: created / submitted / processed / manual_decision. The latter
uses the immutable successful final manual decision for that SAME revision.
No active case expiry, account/Masterlist deletion, external provider deletion,
decision/consent/audit deletion or automatic backup purge is conferred. Those
categories need their actual approved custodian procedures. Existing backup and
restore controls remain; private evidence deletion leaves an external tombstone.

The new local acceptance used ONE new synthetic rejection and captured local OTP.
Real MariaDB metadata/file/tombstone/hold checks passed after preserving a schema
category mismatch and test-helper failures. Prior accepted registrations were not
altered. This is not native Android, current production Apache or new Gmail proof.
''',encoding='utf-8')
p=R/'README.txt';p.write_text(p.read_text()+'''\nCURRENT R4 INACTIVE REGISTRATION REVIEW
Uses reviewed R5 backend with667 exact source bindings. Four original policy
drafts are unchanged. Retention adds only disabled execution/zero expiry fields;
all institutional references, reviewers and native acceptance remain unapproved.
Private changeset now identifies recovery checkpoint/operator fields that were
missing before. They remain null/false, so this is not loadable or activatable.
Use OFFICIAL-DECISION-ONE-PAGE.txt for the consolidated actual official decision.
No new APK is required by these backend/private-operator corrections.
''')
(R/'REVIEW-SHA256SUMS.txt').unlink();(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in sorted(R.rglob('*'))if p.is_file()))
out=dict(status='INACTIVE_BASIC_RECOVERY_RETENTION_ACTIVATION_REVIEW_PREPARED',packet=R.relative_to(B).as_posix(),manifest_sha256=sha(R/'REVIEW-SHA256SUMS.txt'),backend_manifest_sha256=sha(W/'REVIEW-SHA256SUMS.txt'),source_manifest_sha256=digest,source_members=667,institutional_approvals_added=False,native_acceptance_added=False,public_registration_enabled=False,operator_enabled=False,production_changed=False,new_builds=0)
(B/'docs/verification/registration-retention-binding-20261211-r4.json').write_text(json.dumps(out,indent=2)+'\n');print(json.dumps(out))
