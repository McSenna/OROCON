"""Seal the concrete limited-scope production operator for owner review. No network."""
from pathlib import Path
import ast,hashlib,io,json,subprocess,sys,tarfile
BASE=Path(__file__).resolve().parents[1]
ROOT=BASE/'tools/production-cutover-r1'
EVIDENCE=BASE/'docs/verification/official-local-integration-20261208-r1'
REMOTE='/home/oroconnect/oroconnect-official-cutover-20261209-r1.tar'
TARGET='/root/oroconnect-backups/official-cutover-20261209-r1'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def encoded(value):return (json.dumps(value,indent=2)+'\n').encode()
def main():
    if (ROOT/'REVIEW-SHA256SUMS.txt').exists():
        assert sys.argv[1:]==['--supersede-unapproved-initial-review']
        assert sha(ROOT/'REVIEW-SHA256SUMS.txt')=='c7a922f4b68b8fa04ea25866b328c5a6feaf6f8cf329974f61e4ebaf2f71b09d'
        assert (EVIDENCE/'cutover-initial-review-not-approved/REVIEW-SHA256SUMS.txt').read_bytes()==(ROOT/'REVIEW-SHA256SUMS.txt').read_bytes()
        assert not (ROOT/'OWNER-UPLOAD-ATTEMPT.json').exists()and not (ROOT/'OWNER-APPROVAL.json').exists()
        (ROOT/'REVIEW-SHA256SUMS.txt').unlink();(ROOT/'cutover.tar').unlink()
    tests=subprocess.run([sys.executable,'-I','-S','-B',str(ROOT/'offline_review.py')],capture_output=True,text=True,timeout=30)
    if tests.returncode:raise RuntimeError('CUTOVER_OFFLINE_REVIEW_REQUIRED')
    result=json.loads(tests.stdout.strip());assert result['tests']==16
    (ROOT/'OFFLINE-REVIEW.json').write_bytes(encoded(result))
    staff=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=openssl','-d','extension=pdo_sqlite','-d','extension=sqlite3','-d','extension=mbstring',str(BASE/'backend/tests/AppointmentPreservedStaffTest.php')],capture_output=True,text=True,timeout=30)
    assert staff.returncode==0;staff_result=json.loads(staff.stdout);assert staff_result['checks']==14
    (ROOT/'APPOINTMENT-COMPATIBILITY-REVIEW.json').write_bytes(encoded(staff_result))
    r5=EVIDENCE/'RECOVERY-R5-RECONCILED-OWNER-RESULT.json';v=json.loads(r5.read_bytes());assert v['backup_pass']and v['restoration_pass']and v['both_units_closed']
    r3=EVIDENCE/'MIGRATION-R3-OWNER-PASS.json';v=json.loads(r3.read_bytes());assert v['status']=='PASS_OWNER_TERMINAL_RESULT'and v['ddl_statements']==34 and v['old_rows_equal_by_ephemeral_keyed_seal']
    r9=BASE/'docs/verification/linux-native-service-context-20261208-r9/OWNER-SUPPLIED-READBACK-RECONCILIATION.json';v=json.loads(r9.read_bytes());assert v['status']=='PASS'and v['workflow_assertions']==106
    evidence={'schema':'oroconnect.core-release-evidence.v1','r9_synthetic_core_workflows':'PASS','r5_private_recovery':'PASS','r3_exact_migration_rehearsal':'PASS',
        'security_review':'OFFLINE_CONTROLS_REVIEWED_NOT_PRODUCTION_CERTIFICATION','rollback':'PRE_OPEN_ROUTING_ROLLBACK_TESTED_DATABASE_NOT_RESTORED',
        'cutover_offline_tests':16,'appointment_compatibility_checks':14,'cutover_python_flags':['-I','-S','-B'],'genuine_hosted_authenticated_acceptance':'PENDING',
        'evidence_provenance':[{'path':str(p.relative_to(BASE)).replace('\\','/'),'sha256':sha(p)}for p in (r5,r3,r9)],
        'real_biometric_processing_authorized':False,'document_institutional_policy_approved':False,'source_staging_owner_reported_pass':True,
        'owner_must_review_exact_limited_scope_before_execution':True,'admin_verification_status_not_changed':True}
    (ROOT/'RELEASE-EVIDENCE.json').write_bytes(encoded(evidence))
    inventory=BASE/'releases/production-source-20261209-r1/SOURCE-INVENTORY.json'
    baseline=json.loads(inventory.read_bytes());updated=[dict(v)for v in baseline]
    (ROOT/'BASE-SOURCE-INVENTORY.json').write_bytes(inventory.read_bytes())
    raw=(BASE/'backend/services/AppointmentWorkflowService.php').read_bytes()
    (ROOT/'AppointmentWorkflowService.php').write_bytes(raw)
    for item in updated:
        if item['path']=='backend/services/AppointmentWorkflowService.php':item.update(bytes=len(raw),sha256=hashlib.sha256(raw).hexdigest())
    assert sum(a!=b for a,b in zip(baseline,updated))==1
    (ROOT/'SOURCE-INVENTORY.json').write_bytes(encoded(updated))
    files=['control.py','release_ops.py','final_backup_worker.py','migration_worker.py','offline_review.py','OFFLINE-REVIEW.json','RELEASE-EVIDENCE.json','SOURCE-INVENTORY.json','BASE-SOURCE-INVENTORY.json','APPOINTMENT-COMPATIBILITY-REVIEW.json','AppointmentWorkflowService.php','RUN-SHEET.txt']
    for name in files:
        if name.endswith('.py'):ast.parse((ROOT/name).read_bytes())
    manifest=''.join(sha(ROOT/name)+'  '+name+'\n'for name in sorted(files))
    (ROOT/'REVIEW-SHA256SUMS.txt').write_text(manifest,encoding='ascii',newline='\n');review=sha(ROOT/'REVIEW-SHA256SUMS.txt')
    archive=ROOT/'cutover.tar'
    with tarfile.open(archive,'x',format=tarfile.USTAR_FORMAT)as tar:
        for name in sorted(files+['REVIEW-SHA256SUMS.txt']):
            raw=(ROOT/name).read_bytes();member=tarfile.TarInfo(name);member.size=len(raw);member.mode=0o400;member.uid=member.gid=0;member.mtime=0;tar.addfile(member,io.BytesIO(raw))
    archive_pin=sha(archive);size=archive.stat().st_size
    stage='''from pathlib import Path,PurePosixPath
import hashlib,io,json,os,stat,sys,tarfile
def check(v,c):
    if not v:raise RuntimeError(c)
check(os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED')
check(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode,'ISOLATED_FLAGS_REQUIRED')
parent=Path(TARGET).parent;s=parent.lstat()
check(parent.resolve()==parent and s.st_uid==0 and stat.S_ISDIR(s.st_mode)and stat.S_IMODE(s.st_mode)==0o700,'PRIVATE_PARENT_CUSTODY_REQUIRED')
p=Path(REMOTE);s=p.lstat()
check(p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==1000 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o600 and s.st_size==SIZE,'EXCLUSIVE_UPLOAD_CUSTODY_REQUIRED')
raw=p.read_bytes();check(hashlib.sha256(raw).hexdigest()==ARCHIVE_PIN,'CUTOVER_ARCHIVE_HASH_REQUIRED')
tar=tarfile.open(fileobj=io.BytesIO(raw),mode='r:');members=tar.getmembers()
check(len(members)==13 and len({m.name for m in members})==13,'EXACT_PACKET_MEMBERS_REQUIRED')
manifest=tar.extractfile('REVIEW-SHA256SUMS.txt').read();check(hashlib.sha256(manifest).hexdigest()==REVIEW,'OWNER_REVIEW_MANIFEST_REQUIRED')
expected={}
for line in manifest.decode().splitlines():
    pin,name=line.split('  ',1);rel=PurePosixPath(name)
    check(len(rel.parts)==1 and rel.as_posix()==name and name not in expected,'PACKET_MEMBER_NAME_REQUIRED');expected[name]=pin
check(set(m.name for m in members)==set(expected)|{'REVIEW-SHA256SUMS.txt'},'PACKET_SET_REQUIRED')
for m in members:
    check(m.isfile()and m.uid==m.gid==0 and m.mode==0o400 and m.size<=262144,'PACKET_METADATA_REQUIRED')
    if m.name in expected:check(hashlib.sha256(tar.extractfile(m).read()).hexdigest()==expected[m.name],'PACKET_MEMBER_HASH_REQUIRED')
target=Path(TARGET);check(not os.path.lexists(target),'PRESERVE_PREVIOUS_CUTOVER_STATE_NO_RETRY')
target.mkdir(mode=0o700)
for m in members:
    fd=os.open(target/m.name,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o400)
    with os.fdopen(fd,'wb')as f:f.write(tar.extractfile(m).read());f.flush();os.fsync(f.fileno())
    os.chmod(target/m.name,0o400)
print(json.dumps({'status':'OFFICIAL_CUTOVER_OPERATOR_STAGED_NO_DATABASE_NO_SERVICE_NO_SWITCH','review_sha256':REVIEW}))
base=Path('/opt/oroconnect-official-release-20261209-r1');candidate=Path('/opt/oroconnect-official-release-20261209-r2')
check(base.resolve()==base and base.stat().st_uid==0 and stat.S_IMODE(base.stat().st_mode)==0o550,'ORIGINAL_STAGED_SOURCE_REQUIRED')
check(not os.path.lexists(candidate),'PRESERVE_EXISTING_CORRECTED_SOURCE_NO_RETRY')
before=json.loads((target/'BASE-SOURCE-INVENTORY.json').read_bytes());after=json.loads((target/'SOURCE-INVENTORY.json').read_bytes())
check(len(before)==len(after)==629 and sum(a!=b for a,b in zip(before,after))==1,'ONE_REVIEWED_COMPATIBILITY_PATCH_REQUIRED')
for item in before:
 p=base/item['path'];s=p.lstat()
 check(p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_gid==33 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o444 and hashlib.sha256(p.read_bytes()).hexdigest()==item['sha256'],'ORIGINAL_IMMUTABLE_SOURCE_CHANGED')
candidate.mkdir(mode=0o700);os.chown(candidate,0,33)
for item in after:
 p=candidate/item['path'];p.parent.mkdir(parents=True,exist_ok=True)
 source=target/'AppointmentWorkflowService.php'if item['path']=='backend/services/AppointmentWorkflowService.php'else base/item['path']
 body=source.read_bytes();check(len(body)==item['bytes']and hashlib.sha256(body).hexdigest()==item['sha256'],'CORRECTED_SOURCE_HASH_REQUIRED')
 fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o444)
 with os.fdopen(fd,'wb')as f:f.write(body);f.flush();os.fsync(f.fileno())
 os.chown(p,0,33);os.chmod(p,0o444)
for p in sorted((p for p in candidate.rglob('*')if p.is_dir()),key=lambda p:len(p.parts),reverse=True):os.chown(p,0,33);os.chmod(p,0o550)
os.chmod(candidate,0o550)
print('OFFICIAL_COMPATIBLE_SOURCE_READY_ORIGINAL_STAGING_UNCHANGED_NO_DATABASE_NO_SWITCH')
'''
    prefix='REMOTE='+repr(REMOTE)+'\nTARGET='+repr(TARGET)+'\nARCHIVE_PIN='+repr(archive_pin)+'\nSIZE='+str(size)+'\nREVIEW='+repr(review)+'\n'
    ast.parse(prefix+stage)
    command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout 30s /usr/bin/python3 -I -S -B - <<'ORO_REVIEWED_CUTOVER_STAGE'\n"+prefix+stage+"ORO_REVIEWED_CUTOVER_STAGE\nthen oro_cutover_exit=0; else oro_cutover_exit=$?; fi\nprintf 'OFFICIAL_CUTOVER_STAGE_EXIT_CODE=%s\\n' \"$oro_cutover_exit\"\nexit \"$oro_cutover_exit\"\n)\n"
    (ROOT/'00-STAGE.COMMAND.txt').write_text(command,encoding='utf-8',newline='\n')
    for name,mode in [('01-CHECK','--check'),('02-WINDOW-AND-BACKUP','--maintenance-and-backup'),('03-MIGRATE','--migrate'),('04-SWITCH','--switch'),('05-OPEN-AFTER-REVIEW','--open-after-review'),('06-ROLLBACK-BEFORE-OPEN','--rollback-before-open')]:
        command='( set +x; set +v; set -eu; if /usr/bin/timeout --foreground 1400s /usr/bin/python3 -I -S -B '+TARGET+'/control.py '+mode+' --approved-review-sha256 '+review+'; then oro_cutover_exit=0; else oro_cutover_exit=$?; fi; printf "OFFICIAL_CUTOVER_EXIT_CODE=%s\\n" "$oro_cutover_exit"; exit "$oro_cutover_exit" )\n'
        (ROOT/(name+'.COMMAND.txt')).write_text(command,encoding='utf-8',newline='\n')
    uploader=(BASE/'benchmarks/local-ai-vps-20261207-r3/owner_upload.py').read_text(encoding='utf-8')
    uploader=uploader.replace('OWNER-REVIEW-SHA256SUMS.txt','TRANSFER-SHA256SUMS.txt').replace('FINAL-BENCHMARK-BUNDLE.tgz','cutover.tar').replace('/home/oroconnect/oroconnect-local-ai-benchmark-20261207-r3.tgz',REMOTE)
    uploader=uploader.replace('8388609',str(size+1)).replace('EXCLUSIVE_BENCHMARK_UPLOAD_VERIFIED_NOT_EXECUTED','EXCLUSIVE_CUTOVER_OPERATOR_UPLOAD_VERIFIED_NOT_EXECUTED')
    (ROOT/'owner_upload.py').write_text(uploader,encoding='utf-8',newline='\n');ast.parse(uploader)
    transfer=''.join(sha(ROOT/n)+'  '+n+'\n'for n in ('cutover.tar','owner_upload.py','00-STAGE.COMMAND.txt','REVIEW-SHA256SUMS.txt'))
    (ROOT/'TRANSFER-SHA256SUMS.txt').write_text(transfer,encoding='ascii',newline='\n')
    result={'status':'CONCRETE_PRODUCTION_CUTOVER_PREPARED_NOT_AUTHORIZED_OR_EXECUTED','review_manifest_sha256':review,'transfer_manifest_sha256':sha(ROOT/'TRANSFER-SHA256SUMS.txt'),'archive_sha256':archive_pin,'archive_bytes':size,'stage_command_sha256':sha(ROOT/'00-STAGE.COMMAND.txt'),'offline_tests':16,'production_changed':False,'live_maintenance_or_migration_executed':False,'all_runtime_actions_require_owner_exact_review_approval':True}
    (ROOT/'PREPARATION.json').write_bytes(encoded(result));print(json.dumps(result))
if __name__=='__main__':main()
