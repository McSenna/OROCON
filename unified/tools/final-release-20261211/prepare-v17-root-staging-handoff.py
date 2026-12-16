"""Seal an inactive source transfer and root preflight; never deploys or sends."""
from pathlib import Path
import hashlib,io,json,runpy,tarfile
B=Path(__file__).resolve().parents[2];W=B/'releases/official-coordinated-deployment-20261211-r6'
R=B/'releases/v17-vps-inactive-staging-20261211-r1'
T=B/'tools/final-release-20261211/stage-v17-inactive-root.py'
sha=lambda raw:hashlib.sha256(raw).hexdigest()
assert not R.exists(),'PRESERVE_STAGING_HANDOFF'
assert sha((W/'REVIEW-SHA256SUMS.txt').read_bytes())=='53016819bf931e9121064967537f1b045f9a3a73b198e50642ec7ebe1e316e6c'
for line in (W/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
    pin,name=line.split('  ',1);assert sha((W/name).read_bytes())==pin
source=T.read_bytes();compile(source,str(T),'exec')
validator=runpy.run_path(str(T),run_name='offline_review')['validate_payload']
raw=(W/'PRODUCTION-PAYLOAD.tar').read_bytes();inventory=json.loads((W/'PAYLOAD-INVENTORY.json').read_bytes())
assert len(validator(raw,inventory['inventory']))==670
def archive(items):
    stream=io.BytesIO()
    with tarfile.open(fileobj=stream,mode='w',format=tarfile.USTAR_FORMAT)as tar:
        for name,body,kind in items:
            i=tarfile.TarInfo(name);i.type=kind;i.size=len(body)if kind==tarfile.REGTYPE else 0
            if kind in (tarfile.SYMTYPE,tarfile.LNKTYPE):i.linkname='/etc/passwd'
            tar.addfile(i,io.BytesIO(body)if kind==tarfile.REGTYPE else None)
    return stream.getvalue()
body=b'<?php echo "fixture";';name='backend/fixture.php'
rows=[dict(path=name,bytes=len(body),sha256=sha(body))]
assert validator(archive([(name,body,tarfile.REGTYPE)]),rows)=={name:body}
cases=[]
for bad in ('../escape.php','/etc/passwd','backend/../../escape.php','backend/./fixture.php','backend//fixture.php','backend\\fixture.php','private/key.php','backend/fixture.php/../x'):
    cases.append((archive([(bad,body,tarfile.REGTYPE)]),rows))
for kind in (tarfile.SYMTYPE,tarfile.LNKTYPE,tarfile.DIRTYPE,tarfile.CHRTYPE):
    cases.append((archive([(name,b'',kind)]),rows))
cases.extend([
    (archive([(name,body,tarfile.REGTYPE),(name,body,tarfile.REGTYPE)]),rows),
    (archive([(name,b'wrong',tarfile.REGTYPE)]),rows),
    (archive([]),rows),
    (archive([(name,b'x'*len(body),tarfile.REGTYPE)]),rows),
    (archive([(name,body,tarfile.REGTYPE)]),rows+rows),
])
for payload,expected in cases:
    try:validator(payload,expected)
    except (RuntimeError,tarfile.TarError):pass
    else:raise AssertionError('UNSAFE_ARCHIVE_ACCEPTED')
R.mkdir()
files={'operator.py':source,'PRODUCTION-PAYLOAD.tar':raw,'PAYLOAD-INVENTORY.json':(W/'PAYLOAD-INVENTORY.json').read_bytes(),
       'OFFICIAL-DECISION-ONE-PAGE.txt':(B/'docs/REGISTRATION-OFFICIAL-DECISION-ONE-PAGE-20261211.txt').read_bytes()}
stream=io.BytesIO()
with tarfile.open(fileobj=stream,mode='w',format=tarfile.USTAR_FORMAT)as tar:
    for n,b in sorted(files.items()):
        item=tarfile.TarInfo(n);item.size=len(b);item.mode=0o400;item.uid=item.gid=item.mtime=0;tar.addfile(item,io.BytesIO(b))
transfer=stream.getvalue();(R/'INACTIVE-STAGING.tar').write_bytes(transfer)
pins={n:sha(b)for n,b in files.items()}
remote='/home/oroconnect/oroconnect-v17-inactive-staging-20261211-r1.tar'
root='/root/oroconnect-backups/registration-v17-stage-20261211-r1'
program='SIZE='+repr(len(transfer))+'\nPIN='+repr(sha(transfer))+'\nFILES='+repr(pins)+'\nREMOTE='+repr(remote)+'\nROOT='+repr(root)+'\n'+r'''
from pathlib import Path,PurePosixPath
import hashlib,io,json,os,stat,tarfile
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
p=Path(REMOTE);s=p.lstat()
assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==1000 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o600 and s.st_size==SIZE,'PRIVATE_OWNER_TRANSFER_REQUIRED'
raw=p.read_bytes();assert hashlib.sha256(raw).hexdigest()==PIN,'STAGING_TRANSFER_MISMATCH'
bodies={}
with tarfile.open(fileobj=io.BytesIO(raw),mode='r:')as a:
 for m in a:
  assert m.isfile()and m.name in FILES and m.name not in bodies and len(PurePosixPath(m.name).parts)==1 and 0<=m.size<=64*1024**2,'EXACT_STAGE_MEMBER_REQUIRED'
  body=a.extractfile(m).read(m.size+1);assert len(body)==m.size and hashlib.sha256(body).hexdigest()==FILES[m.name],'STAGE_MEMBER_DIGEST_REQUIRED'
  bodies[m.name]=body
assert set(bodies)==set(FILES),'COMPLETE_STAGE_MEMBERS_REQUIRED'
root=Path(ROOT);assert not os.path.lexists(root),'PRESERVE_PRIOR_ROOT_STAGE_NO_RETRY'
parent=root.parent;s=parent.lstat();assert parent.resolve()==parent and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022,'ROOT_BACKUP_PARENT_REQUIRED'
root.mkdir(mode=0o700)
for name,body in bodies.items():
 target=root/name
 with target.open('xb')as f:f.write(body)
 os.chmod(target,0o400)
print('EXACT_V17_SOURCE_STAGED_TO_PRIVATE_CONTROL_NO_LIVE_CHANGE')
exec(compile(bodies['operator.py'],str(root/'operator.py'),'exec'),{'__name__':'__main__','__file__':str(root/'operator.py')})
'''
compile(program,'<root-stage-wrapper>','exec')
command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 120s /usr/bin/python3 -I -S -B - <<'ORO_V17_INACTIVE_STAGE'\n"+program+"\nORO_V17_INACTIVE_STAGE\nthen oro_stage_exit=0; else oro_stage_exit=$?; fi\nprintf 'V17_INACTIVE_STAGE_EXIT_CODE=%s\\n' \"$oro_stage_exit\"\nexit \"$oro_stage_exit\"\n)\n"
(R/'STAGE-AND-PREFLIGHT.COMMAND.txt').write_text(command,encoding='utf-8',newline='\n')
review=dict(status='INACTIVE_STAGING_TRANSFER_REVIEW_PASS',runtime_files_verified=670,
    negative_archive_cases_denied=len(cases),positive_fixture=True,root_program_syntax=True,
    source_manifest_sha256='53016819bf931e9121064967537f1b045f9a3a73b198e50642ec7ebe1e316e6c',
    transfer_sha256=sha(transfer),transfer_bytes=len(transfer),files_sha256=pins,
    remote_archive=remote,root_control=root,staged_runtime='/opt/oroconnect-official-release-20261211-v17-r1',
    stage_command_sha256=sha(command.encode()),live_routes_changed=False,database_writes=0,
    backup_created=False,sms_sent=0,public_registration_enabled=False)
(R/'OFFLINE-REVIEW.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8',newline='\n')
(R/'README.txt').write_text('''V17 INACTIVE VPS STAGING AND CURRENT BACKUP PREFLIGHT
Existing official application/API/database and immutable reviewed R6 source.
Owner upload only writes one private archive under the existing SSH account.
Root command validates exact bytes, stages 670 files outside current routing,
reads selected schema/writer metadata and prior backup-file custody metadata.
It does not read private credentials, run app code, change routing/config/grants,
execute migrations, create a backup, send messages or activate registration.
No public endpoint, system service, parallel database or alternate app is created.
The installed v17 and existing official APK download remain unchanged.

Return sanitized root JSON plus V17_INACTIVE_STAGE_EXIT_CODE; preserve a failure
without retry. Root is necessary because SSH uid1000 has no sudo and cannot read
the protected backup/release/config or access the root MariaDB socket.
After this metadata result, bind the current backup/restore and native acceptance
operator to the actual current generation. Do not run historical R5/R11 backup
operators with old schema/service pins or overwrite prior backup directories.
The one signed controller decision is still required for real ID/photo intake.
''',encoding='utf-8',newline='\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p.read_bytes())+'  '+p.name+'\n'for p in sorted(R.iterdir())if p.is_file()),encoding='ascii',newline='\n')
print(json.dumps({k:v for k,v in review.items()if k!='files_sha256'}))
