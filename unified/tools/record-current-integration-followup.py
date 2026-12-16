"""Record observed checks and seal a held source delta,never a deployment."""
from pathlib import Path
import hashlib,json,os,shutil,subprocess
from datetime import datetime,timezone
B=Path(__file__).resolve().parents[1];D=B/'docs';V=D/'verification/resident-service-history-20261211';A=D/'verification/basic-production-adapter-20261211-r1';T=D/'verification/textbee-current-redmi-20261211-r1';P=B/'releases/resident-history-basic-runtime-review-20261211-r1'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not P.exists() and not(V/'ACCEPTANCE.json').exists();T.mkdir(exist_ok=False)
front=json.loads((V/'r3/RESULT.json').read_bytes());browser=json.loads((V/'compiled-browser-r1/RESULT.json').read_bytes());http=json.loads((V/'HTTP-RESULT.json').read_bytes())
assert front['status']=='PASS' and front['results'][-1]['passed']==11 and browser['status']=='ACTUAL_COMPILED_RESIDENT_USAGE_MARIADB_PASS' and http['status']=='ACTUAL_LOCAL_RESIDENT_USAGE_HTTP_DB_PASS'
for name,pin in front['source_sha256'].items():assert sha(B/name)==pin
assert sha(B/'releases/android-v15-20261210-r1/REVIEW-SHA256SUMS.txt')=='336c0f326fcf35547ebd8f6d769e3e38d6f84e62f3d9b7efa7a9aa7d55e2c13c'
assert sha(B/'releases/document-pdf-review-20261210-r1/REVIEW-SHA256SUMS.txt')=='90255aab08c2c706c24eeb57bd0c6c7cd054471a0d3b95c479c1dbdd1d8834da'
# Correct only the test harness extension omission; preserve its initial receipt.
log=A/'BasicRegistrationPolicyTest-mbstring-followup.log';assert not log.exists()
env={k:v for k,v in os.environ.items() if not k.startswith(('OROCONNECT_','AWS_','EXPO_','EAS_'))}
run=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','allow_url_fopen=0','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec,exec,shell_exec,system,passthru,popen,proc_open',str(B/'backend/tests/BasicRegistrationPolicyTest.php')],env=env,capture_output=True,text=True,timeout=20)
log.write_text(run.stdout+run.stderr,encoding='utf-8');receipt=json.loads(run.stdout);assert run.returncode==0 and receipt['checks']==31
initial=json.loads((A/'RESULT.json').read_bytes());assert len(initial['tests'])==5 and all(r['exit_code']==0 for r in initial['tests'][:4])
basic={'status':'AFFECTED_CHECKS_RECONCILED_PASS_RUNTIME_NOT_WIRED','initial_harness_omission':'BasicRegistrationPolicyTest requires mbstring; initial -n harness omitted it. No application policy change.',
 'pure_runtime_admission_checks':25,'durable_reservation_checks':22,'default_denial_rendering_checks':9,'bound_email_readback_checks':15,'manual_policy_checks':31,
 'actual_local_otp_regression':'docs/verification/local-development-20261210/BASIC-OTP-REGRESSION-20261211-r1.json','native_production_composition_tested':False,'dispatcher_wired':False,'real_email_sent':0,'production_changed':False}
assert json.loads((B/basic['actual_local_otp_regression']).read_bytes())['status']=='ACTUAL_TS_TESSERACT_PHP_MARIADB_CAPTURED_OTP_REGRESSION_PASS'
(A/'RECONCILED-RESULT.json').write_text(json.dumps(basic,indent=2)+'\n')
textbee={'status':'CURRENT_BINDING_UNAVAILABLE_AUTHENTICATION_NOT_ATTEMPTED','legacy_key_prefix_matches_dashboard':False,'legacy_device_matches_current_redmi':False,'unified_notification_file_present':False,'private_previous_binding_present':False,
 'process_user_machine_sms_environment_present':False,'read_only_authentication':'NOT_TESTED','tool_ast_and_pretransport_route_checks':8,'private_store_tested':False,'network_requests':0,'sms_sent':0,'credentials_printed':False,'production_changed':False,
 'inspection_scope':'Fixed local legacy/unified files,known separate private binding location,and named process/User/Machine variables. Protected VPS secrets were not inspected.',
 'sources':['https://textbee.dev/docs/api-reference','https://textbee.dev/docs/pricing'],
 'source_sha256':{name:sha(B/name) for name in ['tools/textbee-current-binding-readonly.php','tools/textbee-current-private.ps1','tools/tests/textbee-current-private.tests.ps1']}}
(T/'RESULT.json').write_text(json.dumps(textbee,indent=2)+'\n')
acceptance={'status':'LOCAL_RESIDENT_HISTORY_PASS_PRODUCTION_AND_RELEASE_HELD','backend_new_checks':46,'existing_record_suite_total_checks':306,'mounted_frontend_tests':11,'mariadb_independent_count_checks':14,'actual_compiled_browser':'PASS_1440_AND_390','transaction_detail_scope':'Individual saved summary opens;direct deep-link/full processing detail in existing service modules remains to be added.',
 'native_android_changed':False,'mobile_changed':False,'production_tested':False,'production_changed':False,'new_eas_builds':0,'new_service_records':0,'regression_note':'r1 counted only the old suite;new suite was excluded by filename. r2 correctly detected a test-fixture parse failure. r3 executed both selected files/all11. No omitted test is claimed passed.',
 'compile_note':'First two native compiles failed in chunk rendering; second log confirms allocator exhaustion. Owned localhost services were paused,heap/native worker bounds reduced,and native job headroom increased to1GiB with128MiB host pressure stop retained. Third compilation passed;all prior failures preserved.'}
(V/'ACCEPTANCE.json').write_text(json.dumps(acceptance,indent=2)+'\n')
report='''OROCONNECT CURRENT INTEGRATION ACCEPTANCE — 2026-12-11

RESIDENT MANAGEMENT — LOCAL PASS, PRODUCTION NOT DEPLOYED
The existing activity timeline/document finance history was retained. Added a
combined resident service usage view to the existing selected-resident dialog:
lifetime current-status totals for appointments/documents/complaints,overall
total,latest transaction,actual account registration date,verification state,
reference/type/status/submission and audited completion dates. History supports
service/status/search/date/sort filters and stable pagination;counts remain
explicitly lifetime. No names are used to link service records. Conflicting
owner links and ambiguous account-only history are excluded. One row is returned
per service transaction,not one row per status audit. No audit/identity payload,
OTP or complaint attachment is exported by this read model.

Evidence:46 new domain checks;existing306-check record suite;11 mounted React
tests;14 independent actual isolated MariaDB count checks;normal admin captured
OTP and resident-denial HTTP checks;actual compiled browser1440/390,zero render
exceptions,zero browser writes,external requests blocked. Screenshots visually
inspected. An individual saved summary opens directly. Full service-processing
detail deep links remain an implementation item;the summary is not the complete
existing appointment/complaint/document processing dialog.

TEXTBEE — CURRENT PRIVATE BINDING REQUIRED
The locally preserved key prefix/device do not match the newly supplied Redmi
dashboard. No matching process/User/Machine environment or separate private
binding was found. Unified SMS configuration is absent. This does not prove what
protected VPS secrets contain. No stale credential was sent to TextBee.
The official GET device and usage contracts were rechecked. Prepared owner-only
hidden-key storage and separately pinned two-GET verification;8 syntax/AST and
pretransport denial checks pass. Actual private input/authentication/quota/phone
readiness remain NOT TESTED. No SMS,device registration,billing change,webhook,
key revocation or production configuration change occurred. The legacy sender's
old route and missing committed delivery identity remain held implementation
gaps. See TEXTBEE-CURRENT-REDMI-READINESS.txt for exact secure owner steps and
remaining sender/queue reconciliation work. A live recipient/send still needs
separate explicit authorization. Gmail/in-app notifications stay independent.

BASIC REGISTRATION — ADAPTER IMPLEMENTED AS HELD SOURCE, NOT ROUTED
Added an independent production runtime adapter for native HTTPS/vhost admission,
private policy/source/key/SMTP/Tesseract/storage pins,approved document profiles,
consent,image-quality checks,encrypted retained evidence,assigned verified staff
review and the existing manual Masterlist/activation service. It contains no face
provider or automatic identity approval. The native factory cannot be enabled by
client headers/session values. Added an independent durable email reservation
ledger:fixed UTC windows,per-recipient/release caps,stable challenge delivery
identity,exclusive lock,persist-before-dispatch,no release/retry of uncertain
sends,and no retained code/email. Existing OTP issuer now supports an optional
bound-delivery interface;existing local/enhanced two-argument mail paths remain.

25 inert HTTP/factory checks,22 actual private-ledger checks,9 default-denial/
rendering checks,15 bound-email readback checks and31 manual policy checks pass.
The unchanged local path was retested through actual TypeScript client,genuine
Tesseract,PHP/MariaDB,one captured local OTP,wrong-code denial and correct bound
verification. No new account or service transaction was created;one fictional
draft/challenge remains in the isolated audit trail. No additional genuine Gmail
message was sent. Reuse the previously accepted real Gmail/manual activation
workflow;do not claim this new production adapter has passed that full path.

Still required:review/wire the independent scope through configuration,HTTP/
security admission,intake authorization factory,approved parser/quality selection,
admin evidence/correction routes,operator Gmail delivery and normal status/login
composition;test that composition with isolated/native controls;bind institutional
items1–9 and physically accept signed basic-registration APK. Current core R11
and existing fictional local adapter remain active. The new adapter is never
installed merely because its source exists. No public registration was enabled.

DOCUMENTS — PRESERVED LOCAL PASS, PRODUCTION POLICY/PRINT HOLDS
Retained three-template PDF generation/review/manual-content approval/download/
print-viewer/immutable-reprint/pickup-notification acceptance. No repetition of
successful generation or paper-print claims. Current templates still require
authorized year/control-number/signatory/wording clarification,including fixed
control strings and footwear wording. Actual fees/requirements/eligibility and
authorized staff/policy bindings remain needed. Physical paper printing and
physical Android document-request acceptance remain pending. See the detailed
DOCUMENT-PDF-INTEGRATION-ACCEPTANCE-REPORT.txt;no official values were invented.

ANDROID/PRODUCTION/RELEASE
Accepted signed/physical v14 remains the baseline. Original signer/package,
official HTTPS API,production R11,attachments/accounts and71FK/77unique audit are
preserved. Frozen240-file v15 manifest and separately sealed document PDF packet
remain byte-identical. No EAS submission,production migration/deployment,public
registration enablement or official download replacement occurred.
No new signed APK is available. v15 requires separate build authorization and
physical basic-registration acceptance. New resident history is backend/web only;
it requires no APK change. This source delta is held review material,not a final
deployable release. Official-origin frontend recompilation,complete runtime
composition/security review,approved configs,migration/rollback and separate
deployment/publication authorization still gate the final consolidated package.

OWNER INPUT STILL NEEDED
Current TextBee account/key entered privately;later one authorized test recipient.
One institutional registration decision covering the existing activation checklist.
Actual approved three-document policies,fees/free rules and template/control
semantics. Physical paper printing and later signed basic-registration testing.
No credentials,OTP,resident evidence or production records should be pasted here.
'''
(D/'CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt').write_text(report,encoding='utf-8')
path=D/'FINAL-RELEASE-COMPOSITION.json';composition=json.loads(path.read_bytes());composition.update(status='V15_FROZEN_LOCAL_RESIDENT_USAGE_PASS_BASIC_RUNTIME_SOURCE_HELD',textbee='CURRENT_BINDING_REQUIRED_READONLY_PREPARED_NO_SMS',resident_service_usage='ACTUAL_COMPILED_LOCAL_UI_HTTP_MARIADB_PASS',basic_production_adapter_source_implemented=True,basic_production_runtime_adapter_wired=False,basic_production_adapter_end_to_end_tested=False,current_report='docs/CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt');path.write_text(json.dumps(composition,indent=2)+'\n')
path=D/'BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt';s=path.read_text(encoding='utf-8');s='CURRENT ENGINEERING UPDATE 2026-12-11\nIndependent basic runtime/evidence/manual-review and durable mail-reservation source added;native HTTPS boundary/reservation checks pass,but dispatcher wiring and complete native production-composition acceptance remain unfinished. Prior genuine Gmail/local manual-activation results are preserved. TextBee read-only verification is reopened;current private key/device binding is unavailable locally. No SMS or public registration activated. See CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt.\n\n'+s;path.write_text(s,encoding='utf-8')
path=D/'PRODUCTION-ISSUE-TRACKER.json';issues=json.loads(path.read_bytes());issues['updated_date_manila']='2026-12-11';issues['overall']=composition['status']
for issue in issues['issues']:
 if issue['id']=='BASIC-MANUAL-REGISTRATION':issue.update(production_adapter_source='HELD_IMPLEMENTED_NOT_ROUTED_OR_NATIVE_END_TO_END_ACCEPTED',durable_mail_reservation='22_CHECKS_PASS_NO_REAL_MAIL',current_evidence='docs/verification/basic-production-adapter-20261211-r1/RECONCILED-RESULT.json')
issues['issues'].append({'id':'RESIDENT-SERVICE-USAGE','status':'LOCAL_COMPILED_HTTP_DATABASE_PASS_PRODUCTION_NOT_DEPLOYED','checks':'46new/306existing/11React/14MariaDB;browser1440/390','remaining':'Full processing detail deep links;production assets/review/deployment acceptance.'})
issues['issues'].append({'id':'TEXTBEE-CURRENT-REDMI','status':'LOCAL_CREDENTIAL_DEVICE_MISMATCH_READONLY_PREPARED','remaining':'Owner private current binding;read-only API/plan verification;complete queued sender and separate live SMS approval.'})
path.write_text(json.dumps(issues,indent=2)+'\n')
path=D/'FINAL-MODULE-ACCEPTANCE.json';matrix=json.loads(path.read_bytes());matrix['current_integration_followup']='docs/CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt';matrix['current_textbee']='PRIVATE_BINDING_REQUIRED_NO_SMS';matrix['resident_usage_followup']=acceptance;matrix['basic_production_adapter_followup']=basic;path.write_text(json.dumps(matrix,indent=2)+'\n')
source=list(front['source_sha256'])+list(initial['source_sha256'])+list(textbee['source_sha256'])+['tools/tests/textbee-current-private.tests.ps1','tools/run-resident-history-checks.py','tools/run-resident-history-http.py','tools/run-resident-history-browser.py','tools/visual-resident-service-history.cjs','tools/local-development/resident-history-storage-readonly.php','tools/run-basic-runtime-followup.py']
P.mkdir()
for name in sorted(set(source)):
 out=P/'review-source'/name;out.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/name,out)
for name in ['CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt','TEXTBEE-CURRENT-REDMI-READINESS.txt'] :shutil.copyfile(D/name,P/name)
for folder in [V,A,T]:
 for file in folder.rglob('*'):
  if file.is_file() and file.suffix in ['.json','.png']:
   out=P/'evidence'/file.relative_to(D/'verification');out.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(file,out)
(P/'DO-NOT-DEPLOY.txt').write_text('HELD SOURCE REVIEW ONLY. No production assets/operator/migration or APK/build command. Native basic adapter is not wired or fully accepted. Existing frozenv15/document packets are preserved. Institutional/credential/physical/release holds remain.\n',encoding='utf-8')
(P/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(P).as_posix()+'\n'for p in sorted(P.rglob('*')) if p.is_file()),encoding='utf-8')
composition.update(current_followup_review=P.relative_to(B).as_posix(),current_followup_manifest_sha256=sha(P/'REVIEW-SHA256SUMS.txt'),current_followup_deployable=False);(D/'FINAL-RELEASE-COMPOSITION.json').write_text(json.dumps(composition,indent=2)+'\n')
manifest=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';names={line.split('  ',1)[1] for line in manifest.read_text().splitlines()};names.update(source);names.add('tools/record-current-integration-followup.py');names.add('docs/CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt');names.add('docs/TEXTBEE-CURRENT-REDMI-READINESS.txt')
for folder in [V,A,T,P]:names.update(p.relative_to(B).as_posix()for p in folder.rglob('*')if p.is_file())
names.update(['backend/tests/ResidentServiceUsageTest.php','backend/services/BasicRegistrationProductionRuntime.php','backend/services/BasicRegistrationMailQuota.php','tools/local-development/check-basic-otp-regression.cjs','docs/verification/local-development-20261210/BASIC-OTP-REGRESSION-20261211-r1.json'])
manifest.write_text(''.join(sha(B/name)+'  '+name+'\n'for name in sorted(names)),encoding='utf-8')
for line in manifest.read_text().splitlines():pin,name=line.split('  ',1);assert sha(B/name)==pin
print(json.dumps({'status':'CURRENT_LOCAL_INTEGRATION_REVIEW_RECORDED_PRODUCTION_HELD','resident_ui_http_database':'PASS','basic_adapter':'SOURCE_HELD_NOT_ROUTED_OR_END_TO_END_ACCEPTED','textbee':'CURRENT_PRIVATE_BINDING_REQUIRED','review_manifest_sha256':sha(P/'REVIEW-SHA256SUMS.txt'),'living_manifest_entries':len(names),'production_changed':False,'new_eas_builds':0,'sms_sent':0}))
