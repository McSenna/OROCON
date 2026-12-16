"""Seal the concrete source-only release and its owner-authorized root commands."""
from pathlib import Path
import base64,hashlib,json,subprocess,sys,zlib
T=Path(__file__).resolve().parent;B=T.parents[1]
R=B/'releases/v17-core-release-20261211-r1'
assert not R.exists(),'PRESERVE_CORE_RELEASE_PACKET'
tests=subprocess.run([sys.executable,'-I','-S','-B',str(T/'test-v17-core-release-operator.py')],capture_output=True,timeout=25)
assert tests.returncode==0,'CORE_RELEASE_FAILURE_PATH_TESTS_REQUIRED'
review=json.loads(tests.stdout);assert review['tests']==10 and review['status']=='PASS'
source_review=json.loads((B/'docs/verification/v17-core-source-review-20261211-r3/RESULT.json').read_bytes())
assert source_review['status']=='EXACT_R11_CORE_SOURCE_DIFFERENCES_REVIEWED_PASS'
operator=(T/'v17-core-release-operator.py').read_bytes();compile(operator,'operator.py','exec')
source_receipt=json.loads((B/'docs/verification/v17-core-apache-owner-pass-20261211-r4.json').read_bytes())
assert source_receipt['status']=='V17_NATIVE_CLOSED_APACHE_PASS'
plan=dict(schema='oroconnect.core-source-release.v1',status='REVIEW_READY_AWAITING_EXACT_OWNER_AUTHORIZATION',
 host='srv2145834',origin='https://oroconnect.tech',api='https://oroconnect.tech/api/index.php',database='oro_live_v2',
 source='/opt/oroconnect-official-release-20261211-v17-r1',payload_files=670,
 payload_sha256='d0daa810b94415495da35fbc6a86574213a8aab38c9c3124b6feaa494c4154db',
 backend_review_manifest_sha256='53016819bf931e9121064967537f1b045f9a3a73b198e50642ec7ebe1e316e6c',
 candidate_routes={'oroconnect.conf':'48b9c4cbf025ddea1f7733d55d383a31760f52c44447d7b5e6fe253f8ab6c2a0',
 'oroconnect-ssl.conf':'1ce1897c64b80b3ca1d065bb906056301d074b4af47b67f716077aeda7ae0f37'},
 native_route_preview='OWNER_RETURNED_PASS_CONFIGTEST0_UNIT_CLOSED_R11_UNCHANGED',
 active_core_policy_valid_for_entire_defense_day='OWNER_RETURNED_TRUE',
 runtime_configuration='PRESERVE_EXACT_EXISTING_R11_PRIVATE_CORE_CONFIGURATION_AND_REFERENCES',
 existing_core_policy_approval='RETAIN_EXISTING_SCOPE_NOT_RELABELED_AS_NEW_REGISTRATION_APPROVAL',
 new_source_authority='THIS_SEPARATE_EXACT_OWNER_CORE_RELEASE_AUTHORIZATION_REQUIRED',
 migration_statements=0,fee_database_writes=0,registration_enabled=False,sms_enabled=False,
 service_transactions_created=0,authentication_tests='EXISTING_ADMIN_NORMAL_GMAIL_OTP_AND_EXISTING_VERIFIED_RESIDENT',
 normal_login_otp_and_audit_writes_expected=True,admin_otp_email_requests_at_most=1,
 credentials='PRIVATE_HIDDEN_TTY_ONLY_NEVER_CHAT_ARGV_ENV_OR_DISK',
 public_maintenance='BRIEF_503_DURING_SOURCE_SWITCH_AND_PRIVATE_AUTHENTICATED_SMOKE',
 failure_action='SOURCE_ONLY_R11_ROLLBACK_REOPEN_WHEN_VERIFIED_NO_DATABASE_RESTORE',
 apk='KEEP_VERIFIED_SIGNED_V17_NO_BUILD_NO_PUBLICATION_IN_THIS_OPERATION',
 official_download='PRESERVE_EXISTING_ALIAS_AND_ARTIFACT',
 fee_decision_file='releases/DOCUMENT-FEES-OWNER-CONFIRMED-20261211.json',
 production_execution=False,remaining_after_release=['owner_browser_visual_check','affected_v17_core_phone_check',
 'separately_reviewed_apk_publication_when_applicable_checks_pass'])
notes='''ONE CORE-ONLY WEBSITE/BACKEND RELEASE FOR THE EXISTING OFFICIAL SYSTEM
REVIEW READY; NOT AUTHORIZED OR EXECUTED

Update the existing official administrator assets and backend/API to the exact
staged670-file candidate. Keep the official domain/API/database/private runtime,
administrator/resident accounts, session paths, Gmail/OroBot configuration,
original signed v17 and existing download alias/artifact. Public registration,
identity/biometric processing, automatic activation and TextBee stay disabled.
There are NO migrations, fee writes, new service records or APK publication.

ACTUAL ACCEPTANCE REUSED
Current encrypted backup and full isolated restore PASS. Native www-data Apache
core composition21 checks PASS with closed unit and unchanged R11. Actual proposed
two-vhost namespace configtest PASS; copied route hashes are in RELEASE-PLAN.json.
Existing core policy covers the entire defense day. Ten of12 critical comparisons
are not claimed identical: the actual owner report has9 identical and3 changed.
The three changed files are reviewed against exact-hash local R11 source:
security and local composition add basic-scope support while the admitted core
branch retains its behavior; AppointmentController adds only display metadata.
AuthController, session, CSRF, database, complaints, booking/concurrency and hosted
OroBot implementation are unchanged. Focused core security/cookie comparison and
eight affected calendar checks PASS. Source differences and test records included.

AUTHORIZED OPERATION TO REVIEW
Before touching live routes the operator verifies the exact review, staged source,
native preview/backup receipts, current runtime pin and gate custody. It privately
prompts for an existing authorized administrator email/password and an existing
verified resident email/password. Nothing is echoed or written to logs/disk.
If hidden input is unavailable, it stops rather than allowing echoed fallback.
No password, OTP, cookie, personal row or raw HTTP response may be returned here.

With staff writes paused, the existing gate temporarily returns503. It confirms
the gate, checks zero remaining application DB connections, installs only the two
exact previewed source-path substitutions, configtests and gracefully reloads
Apache (no restart). R11 stays preserved; private configuration never changes.
Loopback HTTPS tests use the real official certificate, Host, CSRF and normal
authentication. The administrator login requests ONE normal Gmail OTP. Enter it
only at the hidden VPS prompt; there is no automatic resend or login retry.

Private checks cover exact HTML/assets, disabled registration, normal admin OTP,
fresh retained admin/resident sessions, authorized core read endpoints, resident
history/catalogue/notifications, resident denial of admin access and logout of
only these new test sessions. Existing ordinary API/audit/OTP records may be
written; no fictional service transaction is created. Authorized response data
is processed only in memory and is never printed or saved in receipts.

If every required check passes, remove the owned maintenance flags and verify
the new website is open. On failure restore only the exact R11 routes, reload
when needed, and reopen only after verification. Never restore an old live DB,
DROP tables, reset accounts or erase records. Unknown route changes are preserved
and reported for manual recovery. A reviewed manual source rollback command is
included. This is rollback, not an automatic deployment or authentication retry.

LIMITS AND AFTERCARE
Authenticated target-release acceptance has NOT happened yet; the operation
performs it after approval. Browser visuals and affected physical v17 controls
remain separate. No additional APK build is required. The official APK download
stays unchanged until its applicable acceptance/publication authorization.
Fees are confirmed as Certification70, Indigency FREE and BusinessClearance150PHP;
they are not written by this source-only release. Missing document-policy fields
and authorized fee references are not fabricated. Registration activation and
TextBee follow after the defense from the preserved implementation/evidence.
'''
# Correct the comparison count explicitly, rather than propagating old status text.
notes=notes.replace('Ten of12 critical comparisons\nare not claimed identical: the actual owner report has9 identical and3 changed.',
                    'The actual owner report has9 identical and3 changed critical comparisons.')
inputs={'operator.py':operator,'RELEASE-PLAN.json':(json.dumps(plan,indent=2)+'\n').encode(),
 'REVIEW-NOTES.txt':notes.encode(),'OFFLINE-TESTS.json':(json.dumps(review,indent=2)+'\n').encode(),
 'CORE-SOURCE-REVIEW.json':(json.dumps(source_review,indent=2)+'\n').encode()}
sha=lambda raw:hashlib.sha256(raw).hexdigest()
manifest=''.join(sha(raw)+'  '+name+'\n'for name,raw in sorted(inputs.items()))
pin=sha(manifest.encode());inputs['REVIEW-SHA256SUMS.txt']=manifest.encode()
wrapper='FILES='+repr({name:base64.b64encode(zlib.compress(raw,9)).decode()for name,raw in inputs.items()})+'\nPINS='+repr({name:sha(raw)for name,raw in inputs.items()})+'\nREVIEW_PIN='+repr(pin)+'\n'+r'''
from pathlib import Path
import base64,hashlib,os,stat,sys,zlib
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
root=Path('/root/oroconnect-backups/v17-core-release-20261211-r1')
assert not os.path.lexists(root),'PRESERVE_EXISTING_CORE_RELEASE_NO_RETRY'
parent=root.parent;s=parent.lstat()
assert parent.resolve()==parent and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o700,'PRIVATE_OPERATOR_PARENT_REQUIRED'
decoded={}
for name,text in FILES.items():
 assert name in ('operator.py','RELEASE-PLAN.json','REVIEW-NOTES.txt','OFFLINE-TESTS.json','CORE-SOURCE-REVIEW.json','REVIEW-SHA256SUMS.txt')
 raw=zlib.decompress(base64.b64decode(text));assert len(raw)<=1048576 and hashlib.sha256(raw).hexdigest()==PINS[name],'EXACT_REVIEWED_CORE_OPERATOR_REQUIRED'
 decoded[name]=raw
assert hashlib.sha256(decoded['REVIEW-SHA256SUMS.txt']).hexdigest()==REVIEW_PIN,'EXACT_AUTHORIZED_REVIEW_REQUIRED'
root.mkdir(mode=0o700);os.chmod(root,0o700)
for name,raw in decoded.items():
 fd=os.open(root/name,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
 with os.fdopen(fd,'wb')as f:f.write(raw);f.flush();os.fsync(f.fileno())
 os.chmod(root/name,0o600)
sys.argv=[str(root/'operator.py'),'--deploy-approved-core',REVIEW_PIN]
exec(compile(decoded['operator.py'],str(root/'operator.py'),'exec'),{'__name__':'__main__','__file__':str(root/'operator.py')})
'''
compile(wrapper,'sealed-root-handoff','exec')
command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 1200s /usr/bin/python3 -I -S -B - <<'ORO_AUTHORIZED_V17_CORE_SOURCE_RELEASE'\n"+wrapper+"\nORO_AUTHORIZED_V17_CORE_SOURCE_RELEASE\nthen oro_release_exit=0; else oro_release_exit=$?; fi\nprintf 'V17_CORE_RELEASE_EXIT_CODE=%s\\n' \"$oro_release_exit\"\nexit \"$oro_release_exit\"\n)\n"
op_sha=sha(operator)
rollback="(\nset +x\nset +v\nset -eu\nif /usr/bin/timeout --foreground 120s /usr/bin/python3 -I -S -B - <<'ORO_REVIEWED_V17_CORE_SOURCE_ROLLBACK'\nfrom pathlib import Path\nimport hashlib,os,sys\np=Path('/root/oroconnect-backups/v17-core-release-20261211-r1/operator.py')\nassert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'\nraw=p.read_bytes()\nassert hashlib.sha256(raw).hexdigest()=="+repr(op_sha)+",'EXACT_ROLLBACK_OPERATOR_REQUIRED'\nsys.argv=[str(p),'--rollback-approved-core',"+repr(pin)+"]\nexec(compile(raw,str(p),'exec'),{'__name__':'__main__','__file__':str(p)})\nORO_REVIEWED_V17_CORE_SOURCE_ROLLBACK\nthen oro_rollback_exit=0; else oro_rollback_exit=$?; fi\nprintf 'V17_CORE_ROLLBACK_EXIT_CODE=%s\\n' \"$oro_rollback_exit\"\nexit \"$oro_rollback_exit\"\n)\n"
R.mkdir()
for name,raw in inputs.items():(R/name).write_bytes(raw)
(R/'DEPLOY-ONLY-AFTER-AUTHORIZATION.COMMAND.txt').write_bytes(command.encode())
(R/'ROLLBACK-ONLY-IF-REQUIRED.COMMAND.txt').write_bytes(rollback.encode())
result=dict(status='CORE_RELEASE_REVIEW_READY_NOT_AUTHORIZED_OR_EXECUTED',review_manifest_sha256=pin,
 deploy_command_sha256=sha(command.encode()),rollback_command_sha256=sha(rollback.encode()),
 offline_failure_path_tests=10,native_component='PASS_OWNER_ROOT_RESULT',native_vhost_preview='PASS_OWNER_ROOT_RESULT',
 source_differences='EXACT_HASH_REVIEW_AND_AFFECTED_CHECKS_PASS',production_changed=False,
 authentication_smoke='PENDING_AUTHORIZED_OPERATION',apk_publication=False)
(R/'PREPARATION.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
print(json.dumps(result))
