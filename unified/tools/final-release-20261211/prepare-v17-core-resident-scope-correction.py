"""One manually invoked acceptance-tool correction, retaining every prior packet."""
from pathlib import Path
import base64, hashlib, inspect, json, subprocess, sys, zlib

B=Path(__file__).resolve().parents[2]
PRIOR=B/'releases/v17-core-release-activity-correction-20261212-r1'
OUT=B/'releases/v17-core-release-resident-scope-correction-20261212-r1'
OLDROOT='/root/oroconnect-backups/v17-core-release-activity-correction-20261212-r1'
NEWROOT='/root/oroconnect-backups/v17-core-release-resident-scope-correction-20261212-r1'
AUTHORIZATION='2de7e8a65f4fb6dfcf88722c0140efda058016ea2ba964d4b9954799cef8346c'
PRIOR_REVIEW='ae3d24112e7457099841570cce0e24e2ec0b7289fda54a5792b22fe576e0d5ce'


def sha(raw):return hashlib.sha256(raw).hexdigest()


def prior_state_allows(result,attempt):
    return (result.get('status')=='CORE_RELEASE_STOP_PRESERVE'
      and result.get('phase')=='NORMAL_RESIDENT_AUTH'
      and result.get('safe_code')=='SMOKE_RESIDENT_DOCUMENT_HISTORY_HTTP_422'
      and result.get('r11_restored_and_reopened')is True
      and result.get('manual_recovery_required')is False
      and result.get('database_restored')is False and result.get('records_deleted')is False
      and result.get('registration_enabled')is False and result.get('sms_sent')==0
      and result.get('official_download_changed')is False
      and attempt.get('operation')=='APPROVED_CORE_SOURCE_SWITCH'
      and attempt.get('authorized_review')==PRIOR_REVIEW)


def corrected_operator(raw):
    text=raw.decode()
    before="ROOT=Path('"+OLDROOT+"')";after="ROOT=Path('"+NEWROOT+"')"
    old="('documents/my-requests','RESIDENT_DOCUMENT_HISTORY')"
    new="('documents/my-requests/'+str(uid),'RESIDENT_DOCUMENT_HISTORY')"
    assert text.count(before)==1 and text.count(old)==1
    corrected=text.replace(before,after,1).replace(old,new,1)
    assert corrected.replace(after,before,1).replace(new,old,1)==text
    compile(corrected,'corrected-owned-history-operator','exec')
    return corrected.encode()


def main():
    assert not OUT.exists(),'PRESERVE_RESIDENT_SCOPE_PACKET'
    manifest=(PRIOR/'REVIEW-SHA256SUMS.txt').read_bytes();assert sha(manifest)==PRIOR_REVIEW
    for line in manifest.decode().splitlines():
        pin,name=line.split('  ',1);assert sha((PRIOR/name).read_bytes())==pin
    previous=(PRIOR/'operator.py').read_bytes();operator=corrected_operator(previous)
    tests=subprocess.run([sys.executable,'-I','-S','-B',str(Path(__file__).with_name('test-v17-core-resident-scope-correction.py'))],capture_output=True,timeout=35)
    assert tests.returncode==0,'ALL_SMOKE_ROUTER_CONTRACT_CHECKS_REQUIRED'
    tested=json.loads(tests.stdout);assert tested['status']=='PASS'
    plan=json.loads((PRIOR/'RELEASE-PLAN.json').read_bytes())
    plan.update(correction='Resident document history binds authenticated uid in required numeric path; activity limit10 retained; fresh exclusive receipts',
                prior_corrected_tool_review=PRIOR_REVIEW,existing_owner_authorized_manifest=AUTHORIZATION,
                production_execution=False,production_source_unchanged=True)
    notes='''CORE-ONLY RELEASE: CORRECT RESIDENT DOCUMENT HISTORY TEST SCOPE
The previous manual attempt rolled back R11 successfully. The actual router
requires /documents/my-requests/{numeric_user_id}. The bare path fails422 before
controller invocation. This was another acceptance-tool request error; no
application/backend permission or routing rule is relaxed.

The operator changes ONLY TWO places relative to the preserved prior tool:
append str(uid) to resident document history, using the authenticated login's
validated integer ID; and use a new exclusive receipt root. Activity limit10
stays corrected. Application670-file payload/vhosts/config/APK are unchanged.
Every remaining smoke route is checked through the staged PHP numeric resolver,
real route table and actual required-ID guard without executing controllers or
connecting to any database. Prior state guards and cross-scope rejection checked.

The wrapper verifies exact prior tool/review, its specific saved resident-history
422 and successful R11 rollback, original owner authorization provenance, live
R11 routes/service generations, open gate and real-certificate HTTPS200. A
different result/route/flag or existing new receipt root stops without retry.
It then makes ONE manually invoked attempt, not an automatic retry or fallback.
Normal hidden existing admin/resident credentials and one fresh Gmail admin OTP
are necessary because cookies/credentials are never stored. Keep console open;
pause staff writes during the brief maintenance window. New normal auth/audit/
OTP writes occur, but no service transaction is created. Previous test-session
logout was not reached; no global session invalidation is performed.

Existing owner application-release authorization remains:
2de7e8a65f4fb6dfcf88722c0140efda058016ea2ba964d4b9954799cef8346c
The new manifest seals this corrected TOOL and notes, not a new application.
All previous receipts/packets and current encrypted backup/restore are preserved.
No fresh backup, migration, fee write, registration/TextBee activation, APK build
or download publication. Full release acceptance is still pending. Return
sanitized JSON and V17_CORE_RESIDENT_SCOPE_CORRECTION_EXIT_CODE. Preserve any
failure without rerunning. Automatic source-only R11 rollback remains unchanged;
use this packet's manual rollback only if required. No live database restore.
'''
    files={'operator.py':operator,'RELEASE-PLAN.json':(json.dumps(plan,indent=2)+'\n').encode(),
           'REVIEW-NOTES.txt':notes.encode(),'OFFLINE-TESTS.json':(json.dumps(tested,indent=2)+'\n').encode(),
           'CORE-SOURCE-REVIEW.json':(PRIOR/'CORE-SOURCE-REVIEW.json').read_bytes()}
    review=''.join(sha(raw)+'  '+n+'\n'for n,raw in sorted(files.items())).encode();pin=sha(review)
    files['REVIEW-SHA256SUMS.txt']=review
    wrapper=('FILES='+repr({n:base64.b64encode(zlib.compress(raw,9)).decode()for n,raw in files.items()})
      +'\nPINS='+repr({n:sha(raw)for n,raw in files.items()})+'\nREVIEW_PIN='+repr(pin)
      +'\nPRIOR_REVIEW='+repr(PRIOR_REVIEW)+'\nPRIOR_OPERATOR='+repr(sha(previous))
      +'\nAUTHORIZATION='+repr(AUTHORIZATION)+'\n'+inspect.getsource(prior_state_allows)+'\n')
    wrapper+=r'''
from pathlib import Path
import base64,hashlib,json,os,stat,sys,zlib
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
old=Path('/root/oroconnect-backups/v17-core-release-activity-correction-20261212-r1')
root=Path('/root/oroconnect-backups/v17-core-release-resident-scope-correction-20261212-r1')
assert not os.path.lexists(root),'PRESERVE_NEW_ATTEMPT_NO_RETRY'
for p in(old.parent,old):
 s=p.lstat();assert p.resolve()==p and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o700,'PRIVATE_PRIOR_CONTROL_REQUIRED'
fd=os.open(old/'operator.py',os.O_RDONLY|os.O_NOFOLLOW)
try:
 s=os.fstat(fd);assert stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o600 and s.st_size<=1048576,'PRIOR_OPERATOR_CUSTODY_REQUIRED'
 with os.fdopen(fd,'rb',closefd=False)as f:previous=f.read(1048577)
finally:os.close(fd)
assert hashlib.sha256(previous).hexdigest()==PRIOR_OPERATOR,'EXACT_PRIOR_TOOL_REQUIRED'
core={'__name__':'prior_guards_only','__file__':str(old/'operator.py')}
exec(compile(previous,str(old/'operator.py'),'exec'),core)
sys.argv=[str(old/'operator.py'),'--deploy-approved-core',PRIOR_REVIEW];core['verify_review']()
receipt=json.loads(core['read'](old/'RESULT.json',mode=0o600))
attempt=json.loads(core['read'](old/'ATTEMPT.json',mode=0o600))
assert prior_state_allows(receipt,attempt),'EXACT_RESIDENT_HISTORY_422_AND_R11_ROLLBACK_REQUIRED'
authority=json.loads(core['read'](old/'EXISTING-AUTHORIZATION.json',mode=0o600))
assert authority.get('owner_authorized_application_manifest')==AUTHORIZATION and authority.get('corrected_tool_review')==PRIOR_REVIEW,'EXISTING_OWNER_RELEASE_AUTHORIZATION_REQUIRED'
core['verify_routes'](core['OLD']);core['gate_admission']()
assert core['generations']()=={'apache2.service':'dcb2131d36594b369ea3dcca321d05c8','mariadb.service':'fc51c290c88f414f83d0c2473b117f3a'},'PRESERVED_CORE_GENERATIONS_REQUIRED'
assert core['Client']().request('/')[0]==200,'R11_HTTPS_OPEN_REQUIRED'
decoded={}
for name,value in FILES.items():
 assert name in('operator.py','RELEASE-PLAN.json','REVIEW-NOTES.txt','OFFLINE-TESTS.json','CORE-SOURCE-REVIEW.json','REVIEW-SHA256SUMS.txt'),'FIXED_TOOL_MEMBER_REQUIRED'
 raw=zlib.decompress(base64.b64decode(value));assert len(raw)<=1048576 and hashlib.sha256(raw).hexdigest()==PINS[name],'EXACT_CORRECTED_TOOL_REQUIRED'
 decoded[name]=raw
assert hashlib.sha256(decoded['REVIEW-SHA256SUMS.txt']).hexdigest()==REVIEW_PIN,'CORRECTED_TOOL_REVIEW_REQUIRED'
oldroot=b"ROOT=Path('/root/oroconnect-backups/v17-core-release-activity-correction-20261212-r1')"
newroot=b"ROOT=Path('/root/oroconnect-backups/v17-core-release-resident-scope-correction-20261212-r1')"
bad=b"('documents/my-requests','RESIDENT_DOCUMENT_HISTORY')"
good=b"('documents/my-requests/'+str(uid),'RESIDENT_DOCUMENT_HISTORY')"
assert previous.count(oldroot)==1 and previous.count(bad)==1,'FIXED_TWO_PLACE_CORRECTION_REQUIRED'
assert decoded['operator.py']==previous.replace(oldroot,newroot,1).replace(bad,good,1),'ONLY_REVIEWED_RESIDENT_SCOPE_CORRECTION_ALLOWED'
root.mkdir(mode=0o700);os.chmod(root,0o700)
for name,raw in decoded.items():core['exclusive'](root/name,raw)
core['exclusive'](root/'EXISTING-AUTHORIZATION.json',(json.dumps(dict(owner_authorized_application_manifest=AUTHORIZATION,corrected_tool_review=REVIEW_PIN,prior_stop='SMOKE_RESIDENT_DOCUMENT_HISTORY_HTTP_422',application_source_changed=False,manually_invoked=True,automatic_retry=False))+'\n').encode())
print('OWNED_RESIDENT_HISTORY_PATH_CORRECTED_PRIOR_ROLLBACK_AND_APPLICATION_PRESERVED',flush=True)
sys.argv=[str(root/'operator.py'),'--deploy-approved-core',REVIEW_PIN]
exec(compile(decoded['operator.py'],str(root/'operator.py'),'exec'),{'__name__':'__main__','__file__':str(root/'operator.py')})
'''
    compile(wrapper,'resident-scope-root-wrapper','exec')
    command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 1200s /usr/bin/python3 -I -S -B - <<'ORO_CORE_OWNED_RESIDENT_HISTORY_CORRECTION'\n"+wrapper+"\nORO_CORE_OWNED_RESIDENT_HISTORY_CORRECTION\nthen oro_scope_exit=0; else oro_scope_exit=$?; fi\nprintf 'V17_CORE_RESIDENT_SCOPE_CORRECTION_EXIT_CODE=%s\\n' \"$oro_scope_exit\"\nexit \"$oro_scope_exit\"\n)\n"
    rollback="(\nset +x\nset +v\nset -eu\nif /usr/bin/timeout --foreground 120s /usr/bin/python3 -I -S -B - <<'ORO_CORE_SCOPED_HISTORY_ROLLBACK'\nfrom pathlib import Path\nimport hashlib,os,sys\np=Path("+repr(NEWROOT+'/operator.py')+")\nassert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'\nraw=p.read_bytes()\nassert hashlib.sha256(raw).hexdigest()=="+repr(sha(operator))+",'EXACT_ROLLBACK_OPERATOR_REQUIRED'\nsys.argv=[str(p),'--rollback-approved-core',"+repr(pin)+"]\nexec(compile(raw,str(p),'exec'),{'__name__':'__main__','__file__':str(p)})\nORO_CORE_SCOPED_HISTORY_ROLLBACK\nthen oro_rollback_exit=0; else oro_rollback_exit=$?; fi\nprintf 'V17_CORE_RESIDENT_SCOPE_ROLLBACK_EXIT_CODE=%s\\n' \"$oro_rollback_exit\"\nexit \"$oro_rollback_exit\"\n)\n"
    OUT.mkdir()
    for name,raw in files.items():(OUT/name).write_bytes(raw)
    (OUT/'CONTINUE-OWNED-HISTORY-CHECK-ONCE.COMMAND.txt').write_bytes(command.encode())
    (OUT/'ROLLBACK-ONLY-IF-REQUIRED.COMMAND.txt').write_bytes(rollback.encode())
    result=dict(status='OWNED_HISTORY_SMOKE_CORRECTION_READY_NOT_EXECUTED',
       original_owner_authorized_manifest=AUTHORIZATION,corrected_tool_review_sha256=pin,
       command_sha256=sha(command.encode()),rollback_command_sha256=sha(rollback.encode()),
       affected_tests=tested,application_payload_unchanged=True,prior_packets_preserved=True,
       production_changed=False,automatic_retry=False)
    (OUT/'PREPARATION.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
    print(json.dumps(result))


if __name__=='__main__':main()
