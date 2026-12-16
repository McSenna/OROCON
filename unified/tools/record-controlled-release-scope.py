"""Reconcile owner receipts and explicit feature deferrals. No live operations."""
from pathlib import Path
from datetime import datetime,timezone
import hashlib,json,shutil
BASE=Path(__file__).resolve().parents[1]
EVIDENCE=BASE/'docs/verification/official-local-integration-20261208-r1'
def save(name,value):
    p=EVIDENCE/name
    with p.open('x',encoding='utf-8',newline='\n')as f:json.dump(value,f,indent=2);f.write('\n')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def main():
    now=datetime.now(timezone.utc).isoformat()
    document={'status':'OWNER_REPORTED_DOCUMENT_CODE_COMPARISON_PASS_READ_ONLY','exit_code':0,
        'source_sha256':'b82058600d5acd163df89cb51d6079f46d0ad5ba3931dec71cd4b91dab7d9cec',
        'normalized_tokens_sha256':'dd8bfcf242c6e8cd1ce1106885681e4799ec201a957522296735b4e2aa4aee3c',
        'comparison_to_preserved_root':{'same_named_functions':31,'changed_named_functions':['certificationPdf','clearancePdf','clearancePreview','indigencyPdf'],'installed_only_functions':[],'local_only_functions':[]},
        'institutional_fee_requirements_or_staff_approval_established':False,'database_connections':0,
        'source_executed':False,'literal_values_printed':False,'files_changed':0,'production_generations_unchanged':True,
        'evidence_source':'Owner supplied complete sanitized JSON and exit marker; not a new remote query'}
    save('DOCUMENT-FINGERPRINT-OWNER-PASS.json',document)
    decision={'status':'OWNER_AUTHORIZED_DOCUMENT_POLICY_DEFERRAL_NOT_POLICY_APPROVAL','recorded_at':now,
        'preserved_types':['Barangay Business Clearance','Barangay Certification','Certificate of Indigency'],
        'fees_requirements_assignments_approval_references_available':False,'unknown_fee_is_zero':False,
        'document_submissions_restricted_until_policy_available':True,'blocks_independent_module_release':False,
        'later_policy_configuration_requires_android_rebuild':False,
        'existing_configuration':{'fees':'Existing permission-gated admin Document pricing panel and versioned backend fees',
            'requirements':'Private versioned document_service_policy; controlled server configuration update',
            'staff':'Private staff_capabilities, approved_service_policies and cashier contract; default deny'},
        'web_requirements_and_staff_assignment_editor_implemented':False,
        'authority_created':False,'fees_seeded':False,'staff_accounts_modified':False,
        'real_biometric_processing_authorized':False,'production_changed':False}
    save('DOCUMENT-POLICY-OWNER-DEFERRAL.json',decision)
    policy='''DOCUMENT POLICY MANAGEMENT -- CONTROLLED ACTIVATION HANDOFF
Status: prepared; no institutional approval, fee, requirement or staff grant supplied.

Deploy other admitted modules without activating document submissions, decisions,
generation or financial actions that require missing policy. Preserve the three
existing document IDs/names and all historical requests. Unknown fee means unknown,
never free. The version11 app already consumes policy/fee data from the backend;
legitimate later settings do not require another APK build.

Existing controls to reuse
- Document pricing panel: authenticated /services/fees; can_configure controls
  editing. /admin/services/fees validates verified administrator, fees.configure,
  an allowlisted approved reference, integer centavos and operation idempotency.
  Existing requests retain their saved fee versions. Saving a fee records no payment.
- DocumentServicePolicy: exactly the three services, version/reference/hash/expiry,
  supporting requirements, resident fields, proof codes, pickup/processing rules,
  template digest and approved signatory. Missing/expired/invalid policy denies use.
- UnifiedServerAuthority: explicit staff_capabilities and approved_service_policies.
  Cashier authority needs its separately approved contract and valid expiry. An
  existing administrator role alone never grants financial/document capabilities.
- The catalogue returns configured:false and null fee when policy is unavailable.
  Mobile submission requires configured policy, real policy digest and saved fee.

Later controlled update, after authorized barangay officials provide real settings
1. Record actual approval reference, approved version, expiry, each actual amount
   (explicit approval required for zero), supporting requirements and staff IDs.
   Confirm each selected account legitimately meets existing authorization rules;
   do not alter its verification state just to make assignment work.
2. Prepare a private server policy matching DocumentServicePolicy and specific
   UnifiedServerAuthority capabilities. Keep automatic approval disabled unless
   separately requested/approved. Preserve old version and runtime pins for rollback.
3. Validate policy and account assignments in the isolated environment, including
   absent/expired policy, unassigned staff, tampered requirements and unknown fee.
4. Administrator reviews the exact private runtime/policy diff and hashes. Install
   under the existing private configuration protections and repin the runtime.
   Do not place private grants or approval artifacts in public assets or the APK.
5. Authorized fee administrator saves genuine fees with the existing pricing UI.
   Test catalogue and submission using an authorized test account. Check denied
   actors remain denied and historical requests retain their captured terms.

Requirements/staff editing currently uses reviewed private server configuration;
there is no web editor for those two settings in this release. A future web editor
must retain these same validation/permission/audit controls. This limitation does
not require another Android build and does not block unrelated release modules.
'''
    (BASE/'docs/DOCUMENT-POLICY-CONTROLLED-ACTIVATION.txt').write_text(policy,encoding='utf-8',newline='\n')
    plan=BASE/'docs/PRODUCTION-DEPLOYMENT-PLAN.txt'
    shutil.copyfile(plan,EVIDENCE/'PRODUCTION-DEPLOYMENT-PLAN.before-controlled-scope-20261209.txt')
    plan.write_text('''OFFICIAL PRODUCTION RELEASE -- CURRENT ADMINISTRATOR HANDOFF -- 2026-12-09
Target: https://oroconnect.tech; API /api/index.php; existing oro_live_v2.
No permanent alternate environment, new production database or Expo project.
Status: source prepared; final migration and live release switch NOT EXECUTED.

Completed evidence -- reuse, do not repeat
R9 synthetic native/HTTP acceptance PASS. Gmail, genuine local vision and Qwen
engine tests PASS. R5 encrypted backup/private restoration PASS with28 table checks.
R3 exact34-DDL rehearsal PASS:28 old tables/rows preserved,16 new empty tables,
44 integrity checks. Authentication versions/accounts were not rewritten.
Existing HTTPS/database/account/storage/mail/model bindings reconciled read-only.
Local website compile and27 public navigation/component tests PASS. Hosted runtime
composition tested offline; actual hosted application acceptance remains pending.

Owner-approved feature boundaries
Retain KYC implementation; real registration/ID/OCR/biometric intake remains disabled
pending legitimate institutional approvals. Manual staff review is intended;
genuine comparison is advisory, gestures are not validated anti-spoofing.
Preserve three document types/history. Missing approved fees/requirements/staff
means restricted submissions and document/financial actions, not invented defaults.
This no longer blocks other independently admitted modules. Existing pricing UI
and private policy/authority configuration allow later activation without an APK
rebuild. Requirements/staff web editing is not implemented in this release.
TextBee postponed; never represent SMS as delivered.

Remaining execution, in order
1. Exclusively upload verified36,024,320-byte source archive and stage629 pinned
   leaves under /opt/oroconnect-official-release-20261209-r1. This is INACTIVE:
   no DB connection, routing/configuration change, service start or live switch.
2. Complete and review exact private runtime, loopback Qwen unit, vhost diff,
   maintenance/write-drain, final backup, migration, switch and rollback commands.
   Source review archive alone is not a cutover approval. Reuse existing Gmail
   credentials privately and existing least-privileged DB account. No account grants
   or policy approvals may be fabricated. KYC/financial configuration stays absent.
3. Obtain one consolidated administrator release authorization for the concrete
   write window and exact changes. Pause all app writers, drain requests, verify
   closed write paths and take final encrypted database+configuration+file backup.
   Include /var/lib/oroconnect/uploads and all referenced original key/tombstone
   custody. R5 did not include that uploads path and was taken with writes active;
   do not misstate it as an atomic final backup or repeat its recovery experiments.
4. Apply only the rehearsed34 statements using root/migrator under the write gate,
   never schema.sql, seeds, auth resets or replacement DB. Reconcile pre/post schema,
   old-row seals and constraints. DDL implicitly commits: failure preserves state,
   leaves writes closed and requires reconciliation, never automatic retry/restore.
5. Install pinned private runtime and isolated existing Qwen service; validate
   Apache config and exact HTTPS router/docroot diff. Switch official root/API,
   retaining prior code/configs. Then perform focused authenticated checks for
   login/admin OTP, appointments, complaints, notifications/reports/activity,
   genuine OroBot provider use, and missing-document/KYC denials. No repeated
   model benchmark or invented successful result. Reopen writes only after acceptance.
6. Corrected version11 build1a8ea5e0-35be-43d2-ad7a-bec72a06a575 submitted once
   under owner-approved manifest70186c1e0516e73aa0720140ce5e02641505daee6f636b4e2c90c36b39213c93.
   R2 failed missing Android Build Tools36.0.0; consumed source/logs preserved.
   Wait for completed artifact, verify original signer/package/version11/ABI,
   checksum and active official endpoint. Publish stable /downloads/OroConnect.apk
   plus metadata/checksum only after verification; preserve existing download until
   then. Test anonymous Android download, update/install and official backend use.

Rollback
Retain original app/configs, source hashes, encrypted backups and all receipts.
Before reopening writes, compatible old-code routing can be restored under the
write gate after checking additive-schema compatibility. After writes reopen,
preserve new records/attachments/events; never restore an older DB over them or
drop populated new tables. Data restore requires explicit reconciliation approval.
Keep valid TLS, authentication, CSRF, role/ownership, encryption and privacy controls.
No paid services, new keys replacing originals or fabricated approvals/results.
''',encoding='utf-8',newline='\n')
    status_path=BASE/'docs/PRODUCTION-DEPLOYMENT-STATUS.json'
    shutil.copyfile(status_path,EVIDENCE/'PRODUCTION-DEPLOYMENT-STATUS.before-controlled-scope-20261209.json')
    s=json.loads(status_path.read_bytes());s['plan_sha256']=sha(plan)
    s['next_administrator_action']='Stage the exclusively uploaded frozen source in an inactive immutable directory. No live switch, DB operation or service change. Concrete cutover commands/review still pending.'
    s['document_policy_status']='OWNER_ACCEPTED_RESTRICTED_DOCUMENT_MODULE; no invented fees/requirements/grants. Does not block independent modules. Later controlled backend configuration does not require APK rebuild.'
    s['document_fingerprint_owner_readback']=document;s['document_policy_owner_deferral']=decision
    s['android_previous_r2_failure']={'build_id':'8f00640c-5ee8-406f-9e9c-46201f44b835','status':'ERRORED','cause':'Failed to find Build Tools revision 36.0.0','failure_logs_saved':True,'retried':False}
    apk=json.loads((BASE/'releases/android-20261209-r3/BUILD-SUBMISSION.json').read_bytes())
    s['android_candidate']['status']='OWNER_APPROVED_SDK_CORRECTED_R3_SUBMITTED_NOT_COMPLETED'
    s['android_candidate'].update(build_id=apk['builds'][0]['id'],build_status=apk['builds'][0]['status'],artifact_verified=False,corrected_review_manifest_sha256='70186c1e0516e73aa0720140ce5e02641505daee6f636b4e2c90c36b39213c93',corrected_source_inventory_sha256=apk['source_inventory_sha256'])
    s['website_apk_download_integration']['latest_existing_build']={'build_id':apk['builds'][0]['id'],'build_status':apk['builds'][0]['status'],'artifact_available':False,'owner_authorized_submission':True,'automatic_retry':False}
    s['engineering_blockers']=[v.replace('Remote status IN_QUEUE','SDK-corrected R3 submitted, not completed')for v in s['engineering_blockers']]
    s['release_scope_recorded_at']=now;s['production_execution_authorized']=False
    status_path.write_text(json.dumps(s,indent=2)+'\n',encoding='utf-8',newline='\n')
    renderer=EVIDENCE/'RUNTIME-RENDERER-AND-DOCUMENT-COMPARISON.json'
    v=json.loads(renderer.read_bytes());v['current_document_rules_comparison_pending']=False;v['document_comparison_evidence']='DOCUMENT-FINGERPRINT-OWNER-PASS.json';v['institutional_document_policy_approved']=False
    renderer.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8',newline='\n')
    review=BASE/'docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt'
    names=[line.split('  ',1)[1]for line in review.read_text().splitlines()if line.strip()]
    names+=['docs/DOCUMENT-POLICY-CONTROLLED-ACTIVATION.txt','tools/ensure-android-sdk.cjs','tools/test-ensure-android-sdk.cjs','tools/prepare-apk-sdk-correction.py','tools/review-apk-sdk-correction.cjs','tools/read-failed-apk-logs.cjs','tools/prepare-production-staging.py']
    review.write_text(''.join(sha(BASE/name)+'  '+name+'\n'for name in dict.fromkeys(names)),encoding='utf-8',newline='\n')
    print(json.dumps({'status':'CONTROLLED_RELEASE_SCOPE_AND_ACTUAL_APK_OUTCOMES_RECONCILED','document_policy_approved':False,'document_policy_blocks_other_modules':False,'production_changed':False,'apk_build_id':apk['builds'][0]['id']}))
if __name__=='__main__':main()
