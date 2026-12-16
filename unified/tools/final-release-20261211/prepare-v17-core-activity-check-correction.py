"""Seal one manual continuation after the confirmed unsupported smoke-page limit.
Never edits the approved application, previous operator, receipts or live server.
"""
from pathlib import Path
import base64, hashlib, json, subprocess, sys, zlib

B = Path(__file__).resolve().parents[2]
OLD_PACKET = B / 'releases/v17-core-release-20261211-r1'
NEW_PACKET = B / 'releases/v17-core-release-activity-correction-20261212-r1'
OLD_ROOT = '/root/oroconnect-backups/v17-core-release-20261211-r1'
NEW_ROOT = '/root/oroconnect-backups/v17-core-release-activity-correction-20261212-r1'
AUTHORIZATION = '2de7e8a65f4fb6dfcf88722c0140efda058016ea2ba964d4b9954799cef8346c'
OLD_OPERATOR = '2256ee4dab6cead1a2c0772bd2db17c6cc7273f6add2b899fbf5aa3172d99d13'


def digest(raw): return hashlib.sha256(raw).hexdigest()


def prior_state_allows(result, attempt):
    return (result.get('status') == 'CORE_RELEASE_STOP_PRESERVE'
            and result.get('phase') == 'NORMAL_ADMIN_AUTH'
            and result.get('safe_code') == 'SMOKE_ADMIN_ACTIVITY_HTTP_422'
            and result.get('r11_restored_and_reopened') is True
            and result.get('manual_recovery_required') is False
            and result.get('database_restored') is False and result.get('records_deleted') is False
            and result.get('registration_enabled') is False and result.get('sms_sent') == 0
            and result.get('official_download_changed') is False
            and attempt.get('operation') == 'APPROVED_CORE_SOURCE_SWITCH'
            and attempt.get('authorized_review') == AUTHORIZATION)


def corrected_operator(raw):
    assert digest(raw) == OLD_OPERATOR, 'EXACT_ORIGINAL_OPERATOR_REQUIRED'
    text = raw.decode()
    old_root = "ROOT=Path('" + OLD_ROOT + "')"
    assert text.count(old_root) == 1 and text.count('admin/activity-logs?limit=1') == 1
    text = text.replace(old_root, "ROOT=Path('" + NEW_ROOT + "')", 1)
    text = text.replace('admin/activity-logs?limit=1', 'admin/activity-logs?limit=10', 1)
    assert text.replace("ROOT=Path('" + NEW_ROOT + "')", old_root, 1).replace(
        'admin/activity-logs?limit=10', 'admin/activity-logs?limit=1', 1) == raw.decode()
    compile(text, 'corrected-core-operator', 'exec')
    return text.encode()


def main():
    assert not NEW_PACKET.exists(), 'PRESERVE_CORRECTION_PACKET'
    manifest = (OLD_PACKET / 'REVIEW-SHA256SUMS.txt').read_bytes()
    assert digest(manifest) == AUTHORIZATION
    for line in manifest.decode().splitlines():
        pin, name = line.split('  ', 1)
        assert digest((OLD_PACKET / name).read_bytes()) == pin
    operator = corrected_operator((OLD_PACKET / 'operator.py').read_bytes())
    tests = subprocess.run([sys.executable, '-I', '-S', '-B',
                            str(Path(__file__).with_name('test-v17-core-activity-check-correction.py'))],
                           capture_output=True, timeout=35)
    assert tests.returncode == 0, 'AFFECTED_CORRECTION_CHECKS_REQUIRED'
    test_result = json.loads(tests.stdout)
    assert test_result['status'] == 'PASS'
    plan = json.loads((OLD_PACKET / 'RELEASE-PLAN.json').read_bytes())
    plan.update(status='MANUAL_TOOLING_CORRECTION_READY_NOT_EXECUTED',
                existing_owner_authorized_manifest=AUTHORIZATION,
                original_failed_operator_preserved=True,
                production_source_unchanged=True,
                correction='Unsupported activity-log limit1 changed to supported limit10; fresh exclusive receipt root',
                attempt_mode='ONE_MANUALLY_INVOKED_ATTEMPT_NO_AUTOMATIC_RETRY',
                operator_record_review='Corrected tool review; existing owner application release authorization preserved separately')
    notes = '''CORE-ONLY RELEASE: CORRECT THE INVALID ACCEPTANCE REQUEST, KEEP APPLICATION UNCHANGED
The first switch was rolled back successfully after activity-log HTTP422. The
exact staged AdminActivityLogService allows limits10/20/50/100; limit1 is rejected
before listing/database access. This was the acceptance tool's invalid request.
The application/backend/API/privacy policy is not changed to accommodate it.

The corrected operator differs in ONLY TWO places: limit1 -> limit10, and a fresh
exclusive root for new receipts. All original source hashes, authentication,
normal Gmail OTP, CSRF, runtime admission, gate, rollback and no-retry guards stay
unchanged. The original sealed packet and failed receipts remain untouched.
The wrapper first verifies the original approved operator/review, exact saved
422 outcome with R11 reopened, original attempt authorization, old live routes,
open gate, active core services and HTTPS200. Any different state stops.

This is one NEW MANUALLY EXECUTED attempt after a confirmed tool-only correction;
there is no automatic retry, resend or fallback. It needs a brief maintenance
window, existing private admin/resident credentials and ONE fresh normal Gmail
admin OTP. Previous cookies/credentials were memory-only and cannot be reused.
Only ordinary authentication/OTP/access-audit writes are expected; no new service
transaction is created. The previous new admin test session was not confirmed
logged out after rollback; no global session invalidation is performed.

The already authorized application release remains manifest:
2de7e8a65f4fb6dfcf88722c0140efda058016ea2ba964d4b9954799cef8346c
This packet's review hash identifies the corrected TOOL, not a new app candidate.
Exact670-file application payload, vhosts, APK, private config and R11 rollback
are unchanged. Existing verified backup/restore/component/source evidence reused.
No backup, migration, fee write, registration/TextBee activation, APK build or
download publication. Real acceptance and visual/native checks are not claimed.
Return sanitized JSON and V17_CORE_ACTIVITY_CORRECTION_EXIT_CODE. On any stop,
preserve output and do not rerun. Use this packet's rollback only if required.
'''
    inputs = {'operator.py': operator,
              'RELEASE-PLAN.json': (json.dumps(plan, indent=2) + '\n').encode(),
              'REVIEW-NOTES.txt': notes.encode(),
              'OFFLINE-TESTS.json': (json.dumps(test_result, indent=2) + '\n').encode(),
              'CORE-SOURCE-REVIEW.json': (OLD_PACKET / 'CORE-SOURCE-REVIEW.json').read_bytes()}
    review = ''.join(digest(raw) + '  ' + name + '\n' for name, raw in sorted(inputs.items())).encode()
    review_pin = digest(review);inputs['REVIEW-SHA256SUMS.txt'] = review
    # Reuse the same prior-state predicate in the emitted root handoff.
    import inspect
    predicate = inspect.getsource(prior_state_allows)
    wrapper = ('FILES=' + repr({n: base64.b64encode(zlib.compress(v, 9)).decode() for n, v in inputs.items()})
               + '\nPINS=' + repr({n: digest(v) for n, v in inputs.items()})
               + '\nREVIEW_PIN=' + repr(review_pin) + '\nAUTHORIZATION=' + repr(AUTHORIZATION)
               + '\nOLD_OPERATOR=' + repr(OLD_OPERATOR) + '\n' + predicate + '\n')
    wrapper += r'''
from pathlib import Path
import base64,hashlib,json,os,stat,sys,zlib
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
old=Path('/root/oroconnect-backups/v17-core-release-20261211-r1')
root=Path('/root/oroconnect-backups/v17-core-release-activity-correction-20261212-r1')
assert not os.path.lexists(root),'PRESERVE_CORRECTION_ATTEMPT_NO_RETRY'
for p in (old.parent,old):
 s=p.lstat();assert p.resolve()==p and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o700,'PRIVATE_OPERATOR_CUSTODY_REQUIRED'
fd=os.open(old/'operator.py',os.O_RDONLY|os.O_NOFOLLOW)
try:
 s=os.fstat(fd);assert stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o600 and s.st_size<=1048576,'EXACT_PRIOR_OPERATOR_CUSTODY_REQUIRED'
 with os.fdopen(fd,'rb',closefd=False)as f:original=f.read(1048577)
finally:os.close(fd)
assert hashlib.sha256(original).hexdigest()==OLD_OPERATOR,'ORIGINAL_AUTHORIZED_OPERATOR_REQUIRED'
core={'__name__':'read_only_prior_guards','__file__':str(old/'operator.py')}
exec(compile(original,str(old/'operator.py'),'exec'),core)
sys.argv=[str(old/'operator.py'),'--deploy-approved-core',AUTHORIZATION]
core['verify_review']()
saved=json.loads(core['read'](old/'RESULT.json',mode=0o600))
attempt=json.loads(core['read'](old/'ATTEMPT.json',mode=0o600))
assert prior_state_allows(saved,attempt),'EXACT_422_STOP_WITH_R11_REOPENED_REQUIRED'
core['verify_routes'](core['OLD']);core['gate_admission']()
before=core['generations']()
assert before=={'apache2.service':'dcb2131d36594b369ea3dcca321d05c8','mariadb.service':'fc51c290c88f414f83d0c2473b117f3a'},'UNCHANGED_CORE_GENERATIONS_REQUIRED'
assert core['Client']().request('/')[0]==200,'R11_HTTPS_OPEN_REQUIRED'
decoded={}
for name,value in FILES.items():
 assert name in ('operator.py','RELEASE-PLAN.json','REVIEW-NOTES.txt','OFFLINE-TESTS.json','CORE-SOURCE-REVIEW.json','REVIEW-SHA256SUMS.txt'),'FIXED_TOOL_MEMBER_REQUIRED'
 raw=zlib.decompress(base64.b64decode(value));assert len(raw)<=1048576 and hashlib.sha256(raw).hexdigest()==PINS[name],'EXACT_CORRECTED_TOOL_REQUIRED'
 decoded[name]=raw
assert hashlib.sha256(decoded['REVIEW-SHA256SUMS.txt']).hexdigest()==REVIEW_PIN,'CORRECTED_TOOL_REVIEW_REQUIRED'
old_root=b"ROOT=Path('/root/oroconnect-backups/v17-core-release-20261211-r1')"
new_root=b"ROOT=Path('/root/oroconnect-backups/v17-core-release-activity-correction-20261212-r1')"
assert original.count(old_root)==1 and original.count(b'admin/activity-logs?limit=1')==1,'EXACT_TWO_PLACE_TOOL_CORRECTION_REQUIRED'
assert decoded['operator.py']==original.replace(old_root,new_root,1).replace(b'admin/activity-logs?limit=1',b'admin/activity-logs?limit=10',1),'ONLY_REVIEWED_TOOL_CORRECTION_ALLOWED'
root.mkdir(mode=0o700);os.chmod(root,0o700)
for name,raw in decoded.items():core['exclusive'](root/name,raw)
core['exclusive'](root/'EXISTING-AUTHORIZATION.json',(json.dumps(dict(owner_authorized_application_manifest=AUTHORIZATION,corrected_tool_review=REVIEW_PIN,prior_stop='SMOKE_ADMIN_ACTIVITY_HTTP_422',application_source_changed=False,manually_invoked=True,automatic_retry=False))+'\n').encode())
print('CONFIRMED_INVALID_SMOKE_LIMIT_CORRECTED_PRIOR_R11_ROLLBACK_PRESERVED',flush=True)
sys.argv=[str(root/'operator.py'),'--deploy-approved-core',REVIEW_PIN]
exec(compile(decoded['operator.py'],str(root/'operator.py'),'exec'),{'__name__':'__main__','__file__':str(root/'operator.py')})
'''
    compile(wrapper, 'root-correction-handoff', 'exec')
    command = "(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 1200s /usr/bin/python3 -I -S -B - <<'ORO_CORE_ACTIVITY_REQUEST_CORRECTION'\n" + wrapper + "\nORO_CORE_ACTIVITY_REQUEST_CORRECTION\nthen oro_correction_exit=0; else oro_correction_exit=$?; fi\nprintf 'V17_CORE_ACTIVITY_CORRECTION_EXIT_CODE=%s\\n' \"$oro_correction_exit\"\nexit \"$oro_correction_exit\"\n)\n"
    rollback = "(\nset +x\nset +v\nset -eu\nif /usr/bin/timeout --foreground 120s /usr/bin/python3 -I -S -B - <<'ORO_CORE_ACTIVITY_CORRECTION_ROLLBACK'\nfrom pathlib import Path\nimport hashlib,os,sys\np=Path(" + repr(NEW_ROOT + '/operator.py') + ")\nassert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'\nraw=p.read_bytes()\nassert hashlib.sha256(raw).hexdigest()==" + repr(digest(operator)) + ",'EXACT_ROLLBACK_OPERATOR_REQUIRED'\nsys.argv=[str(p),'--rollback-approved-core'," + repr(review_pin) + "]\nexec(compile(raw,str(p),'exec'),{'__name__':'__main__','__file__':str(p)})\nORO_CORE_ACTIVITY_CORRECTION_ROLLBACK\nthen oro_rollback_exit=0; else oro_rollback_exit=$?; fi\nprintf 'V17_CORE_CORRECTION_ROLLBACK_EXIT_CODE=%s\\n' \"$oro_rollback_exit\"\nexit \"$oro_rollback_exit\"\n)\n"
    NEW_PACKET.mkdir()
    for name, raw in inputs.items(): (NEW_PACKET / name).write_bytes(raw)
    (NEW_PACKET / 'CONTINUE-AFTER-422-CORRECTION-ONCE.COMMAND.txt').write_bytes(command.encode())
    (NEW_PACKET / 'ROLLBACK-ONLY-IF-REQUIRED.COMMAND.txt').write_bytes(rollback.encode())
    result = dict(status='CORRECTED_SMOKE_TOOL_READY_NOT_EXECUTED',
                  original_owner_authorized_manifest=AUTHORIZATION, corrected_tool_review_sha256=review_pin,
                  command_sha256=digest(command.encode()), rollback_command_sha256=digest(rollback.encode()),
                  affected_tests=test_result, application_payload_unchanged=True,
                  original_operator_and_receipts_preserved=True, production_changed=False, automatic_retry=False)
    (NEW_PACKET / 'PREPARATION.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
    print(json.dumps(result))


if __name__ == '__main__':
    main()
