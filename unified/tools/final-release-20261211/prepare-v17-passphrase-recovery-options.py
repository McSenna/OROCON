"""Prepare explicit alternatives; never run a candidate check or create a backup."""
from pathlib import Path
import ast,base64,contextlib,hashlib,io,json,runpy,types,zlib
B=Path(__file__).resolve().parents[2]
R1=B/'releases/v17-restore-only-20261211-r1'
B5=B/'releases/v17-current-recovery-20261211-r5'
C=B/'releases/v17-restore-only-20261211-r2'
F=B/'releases/v17-current-recovery-20261211-r6'
assert not C.exists()and not F.exists(),'PRESERVE_PASSPHRASE_RECOVERY_OPTIONS'
sha=lambda b:hashlib.sha256(b).hexdigest()
for packet in (R1,B5):
 for line in (packet/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
  pin,name=line.split('  ',1);assert sha((packet/name).read_bytes())==pin
native=json.loads((B/'docs/verification/v17-passphrase-native-20261211-r1.json').read_bytes())
assert native['status']=='NATIVE_FICTIONAL_PASSPHRASE_HANDLING_PASS'and native['checks_passed']==9
source=(B/'tools/production-recovery-r5/00-STAGE.READABLE.COMMAND.txt').read_text()
marker='OROCONNECT_REVIEWED_RECOVERY_SOURCE_END'
library=source.split("<<'"+marker+"'\n",1)[1].split('\n'+marker+'\n',1)[0].encode()+b'\n'
assert sha(library)=='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36'
checks=[]
prompt="prompt='Create NEW backup recovery passphrase (20-256 UTF-8 bytes; SAVE OFFLINE; hidden): 'if confirm else'Reuse the SAME R5 backup recovery passphrase saved offline (20-256 UTF-8 bytes; hidden): '"
confirmation="if confirm and not hmac.compare_digest(value,getpass.getpass('Confirm the SAME NEW backup recovery passphrase (hidden): ').encode('utf-8'))"
def phrase_patch(candidate):
 replacement=("prompt='Enter the EXISTING generation3 backup passphrase candidate (20-256 UTF-8 bytes; hidden): '"if candidate else
  "prompt='Create NEW generation4 backup passphrase; SAVE EXACTLY OFFLINE (20-256 UTF-8 bytes; hidden): 'if confirm else'Reuse the SAME generation4 passphrase JUST SAVED; not any older phrase (hidden): '")
 confirm="if not hmac.compare_digest(value,getpass.getpass('Confirm the IDENTICAL "+('EXISTING candidate'if candidate else'CURRENT generation4 passphrase')+" again (hidden): ').encode('utf-8'))"
 assert library.decode().count(prompt)==library.decode().count(confirmation)==1
 return "    if text.count("+repr(prompt)+")!=1 or text.count("+repr(confirmation)+")!=1:raise RuntimeError('EXACT_PASSPHRASE_PROMPTS_REQUIRED')\n    text=text.replace("+repr(prompt)+','+repr(replacement)+").replace("+repr(confirmation)+','+repr(confirm)+")\n"
def inspect_worker(raw,candidate):
 module={'__name__':'offline_confirmed_phrase','__file__':'OFFLINE_ONLY'}
 exec(compile(raw,'<prepared-worker>','exec'),module)
 def trusted(p,*_,**__):
  if p.name=='recovery-library-r5.py':return library
  if p.name=='BASELINE.json':return b'{"services":{},"tables":[],"archive_paths":[],"schema_sha256":"fictional","database_accounts":[]}'
  if p.name=='SOURCE-BINDINGS.json':return b'{"receipts_sha256":{}}'
  raise AssertionError('UNEXPECTED_FILE_READ')
 module['trusted']=trusted;ns=module['load']()
 for mode in (True,False):
  prompts=[];answers=iter((' Fictional saved value 0123456789 ',)*2)
  ns['sys']=types.SimpleNamespace(stdin=types.SimpleNamespace(isatty=lambda:True))
  ns['getpass']=types.SimpleNamespace(GetPassWarning=UserWarning,getpass=lambda p:(prompts.append(p),next(answers))[1])
  value=ns['phrase'](mode);assert value==b' Fictional saved value 0123456789 'and len(prompts)==2
  if candidate:assert 'EXISTING'in prompts[0]and'NEW'not in prompts[0]
  elif not mode:assert 'generation4'in prompts[0]and'JUST SAVED'in prompts[0]
  checks.append(('candidate'if candidate else'new_backup')+'_both_inputs_confirm_without_trimming_'+str(mode))
  answers=iter(('Fictional value 0123456789 A','Fictional value 0123456789 B'))
  ns['getpass']=types.SimpleNamespace(GetPassWarning=UserWarning,getpass=lambda _:next(answers))
  try:ns['phrase'](mode)
  except ns['Stop'] as e:assert str(e)=='BACKUP_PASSPHRASE_CONFIRMATION_MISMATCH'
  else:raise AssertionError('MISMATCHED_CONFIRMATION_ACCEPTED')
  checks.append(('candidate'if candidate else'new_backup')+'_confirmation_mismatch_denied_'+str(mode))
 return module,ns
original={'__name__':'accepted_engine_offline','__file__':'OFFLINE_ONLY'}
exec(compile(library,'<accepted>','exec'),original)

# A: one confirmed-entry candidate + isolated restore; no public maintenance.
old=(R1/'worker.py').read_bytes();text=old.decode()
text=text.replace('v17-restore-only-20261211-r1','v17-restore-only-20261211-r2')
anchor="    ns={'__name__':'accepted_restore_only_library','__file__':str(ROOT/'worker.py')}"
assert text.count(anchor)==1;text=text.replace(anchor,phrase_patch(True)+anchor)
candidate=text.encode();compile(candidate,'candidate-worker','exec')
assert text.replace(phrase_patch(True),'').replace('v17-restore-only-20261211-r2','v17-restore-only-20261211-r1')==old.decode()
checks.append('candidate_only_generation_prompts_and_confirmation_change_crypto_fd_paths_unchanged')
cmodule,cns=inspect_worker(candidate,True)
command=(R1/'RESTORE-ONLY-SAVED-BACKUP.COMMAND.txt').read_text()
oldblob=base64.b64encode(zlib.compress(old,9)).decode()
assert command.count(oldblob)==1 and command.count(sha(old))==1
command=command.replace(oldblob,base64.b64encode(zlib.compress(candidate,9)).decode()).replace(sha(old),sha(candidate))
command=command.replace('v17-restore-only-20261211-r1','v17-restore-only-20261211-r2')
command=command.replace('V17_RESTORE_ONLY_EXIT_CODE','V17_CONFIRMED_CANDIDATE_RESTORE_EXIT_CODE')
candidate_guard=r'''
# Prove the previous attempted restore is closed and preserve its failure.
previous=Path('/root/oroconnect-backups/v17-restore-only-20261211-r1')
directory(previous)
trusted(previous/'worker.py',0o400,'b578014802adc583102f4b68d63d2ef0714cd17f7a3fa1a2b96e3465e4d7e4fc')
pf=json.loads(trusted(previous/'RESTORE-PIPELINE-FAILURE.json'))
pc=json.loads(trusted(previous/'RESTORE-CLOSURE.json'))
assert pf.get('stage')=='DATABASE_DECRYPTION_AND_GZIP_INTEGRITY'and set(('GPG_BAD_SESSION_KEY','GPG_DECRYPTION_FAILED')).issubset(pf.get('signals',[])),'PRESERVED_PREVIOUS_DECRYPTION_FAILURE_REQUIRED'
assert pc.get('unit_closed')is True and pc.get('production_generations_unchanged')is True and pc.get('private_restore_runtime_empty_after_unit')is True,'PREVIOUS_CANDIDATE_UNIT_CLOSURE_REQUIRED'
directory(previous/'restore-runtime');assert not any((previous/'restore-runtime').iterdir()),'PREVIOUS_PRIVATE_RUNTIME_NOT_EMPTY'
p=subprocess.run(['/usr/bin/systemctl','show','oroconnect-official-recovery-restore-v17-restore-only-20261211-r1.service','--property=LoadState','--no-pager'],stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=5)
v=dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)
assert p.returncode in (0,1,4)and v.get('LoadState')=='not-found','PREVIOUS_RESTORE_UNIT_STILL_PRESENT'
'''
assert command.count('root.mkdir(mode=0o700)')==1
command=command.replace('root.mkdir(mode=0o700)',candidate_guard+'\nroot.mkdir(mode=0o700)')
candidate_program=command.split("<<'ORO_V17_RESTORE_ONLY_SAVED_BACKUP'\n",1)[1].split('\nORO_V17_RESTORE_ONLY_SAVED_BACKUP\n',1)[0]
compile(candidate_program,'candidate-root-command','exec')
checks.append('candidate_prior_failure_and_closed_unit_checked_before_new_root')

# B: fresh current backup/restore ONLY on explicit owner choice that recovery
# of the old phrase is abandoned. Old successful ciphertext is never removed.
old_worker=(B5/'worker.py').read_bytes();old_control=(B5/'control.py').read_bytes()
worker=old_worker.decode().replace('v17-current-recovery-20261211-r3','v17-current-recovery-20261211-r4').replace('-v17-20261211-r3.service','-v17-20261211-r4.service')
anchor="    ns={'__name__':'accepted_recovery_library','__file__':str(ROOT/'worker.py')}"
assert worker.count(anchor)==1;worker=worker.replace(anchor,phrase_patch(False)+anchor)
fresh_worker=worker.encode();compile(fresh_worker,'new-backup-worker','exec');inspect_worker(fresh_worker,False)
assert worker.replace(phrase_patch(False),'').replace('v17-current-recovery-20261211-r4','v17-current-recovery-20261211-r3').replace('-v17-20261211-r4.service','-v17-20261211-r3.service')==old_worker.decode()
checks.append('new_backup_only_generation_prompts_and_confirmation_change_crypto_fd_paths_unchanged')
control=old_control.replace(b'v17-current-recovery-20261211-r3',b'v17-current-recovery-20261211-r4').replace(b'oroconnect-v17-backup-window-20261211-r3',b'oroconnect-v17-backup-window-20261211-r4').replace(b'-v17-20261211-r3.service',b'-v17-20261211-r4.service')
assert control.replace(b'v17-current-recovery-20261211-r4',b'v17-current-recovery-20261211-r3').replace(b'oroconnect-v17-backup-window-20261211-r4',b'oroconnect-v17-backup-window-20261211-r3').replace(b'-v17-20261211-r4.service',b'-v17-20261211-r3.service')==old_control
compile(control,'new-backup-control','exec');checks.append('fresh_controller_only_exclusive_generation_changed')
files={'worker.py':fresh_worker,'control.py':control};pins={n:sha(v)for n,v in files.items()}
oldpins=json.loads((B5/'OFFLINE-REVIEW.json').read_bytes())['source_sha256']
program='FILES='+repr({n:base64.b64encode(zlib.compress(v,9)).decode()for n,v in files.items()})+'\nPINS='+repr(pins)+'\nOLD_PINS='+repr(oldpins)+'\n'+r'''
from pathlib import Path
import base64,hashlib,json,os,stat,subprocess,zlib
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
old=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r3')
root=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r4')
def directory(p):
 s=p.lstat();assert p.resolve()==p and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o700,'PRIVATE_RECOVERY_DIRECTORY_REQUIRED'
def trusted(p,mode=0o600,pin=None):
 s=p.lstat();assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==mode and s.st_size<=1048576,'PRESERVED_RECOVERY_FILE_CUSTODY_REQUIRED'
 raw=p.read_bytes()
 if pin:assert hashlib.sha256(raw).hexdigest()==pin,'PRESERVED_RECOVERY_SOURCE_CHANGED'
 return raw
directory(old)
for name,pin in OLD_PINS.items():trusted(old/name,0o400,pin)
library=trusted(old/'recovery-library-r5.py',0o400,'e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36')
run=json.loads(trusted(old/'RUN-RESULT.json'));backup=json.loads(trusted(old/'BACKUP-RESULT.json'));bc=json.loads(trusted(old/'BACKUP-CLOSURE.json'))
assert run.get('current_encrypted_backup_verified')is True and run.get('current_isolated_restore_verified')is False and run.get('r11_original_routes_restored')is True and run.get('manual_reopen_required')is False,'PRIOR_BACKUP_PASS_AND_R11_REOPEN_REQUIRED'
assert backup.get('status')=='PASS'and bc.get('unit_closed')is True,'PRESERVED_PRIOR_BACKUP_REQUIRED'
previous=Path('/root/oroconnect-backups/v17-restore-only-20261211-r1');directory(previous)
trusted(previous/'worker.py',0o400,'b578014802adc583102f4b68d63d2ef0714cd17f7a3fa1a2b96e3465e4d7e4fc')
pf=json.loads(trusted(previous/'RESTORE-PIPELINE-FAILURE.json'));pc=json.loads(trusted(previous/'RESTORE-CLOSURE.json'))
assert pf.get('stage')=='DATABASE_DECRYPTION_AND_GZIP_INTEGRITY'and set(('GPG_BAD_SESSION_KEY','GPG_DECRYPTION_FAILED')).issubset(pf.get('signals',[])),'PRESERVED_DECRYPTION_FAILURE_REQUIRED'
assert pc.get('unit_closed')is True and pc.get('private_restore_runtime_empty_after_unit')is True,'PREVIOUS_UNIT_CLOSURE_REQUIRED'
for parent in (old,previous):
 directory(parent/'restore-runtime');assert not any((parent/'restore-runtime').iterdir()),'PRESERVE_PRIVATE_RUNTIME'
for suffix in ('-v17-20261211-r3.service','-v17-restore-only-20261211-r1.service','-v17-restore-only-20261211-r2.service','-v17-20261211-r4.service'):
 for mode in ('backup','restore'):
  p=subprocess.run(['/usr/bin/systemctl','show','oroconnect-official-recovery-'+mode+suffix,'--property=LoadState','--no-pager'],stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=5)
  v=dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)
  assert p.returncode in (0,1,4)and v.get('LoadState')=='not-found','EXCLUSIVE_CLOSED_UNITS_REQUIRED'
if Path('/root/oroconnect-backups/v17-restore-only-20261211-r2').exists():
 latest=Path('/root/oroconnect-backups/v17-restore-only-20261211-r2');directory(latest)
 result=json.loads(trusted(latest/'RESTORE-RESULT.json'))
 assert result.get('status')=='FAIL_PRESERVE_NO_RETRY','PRESERVE_SUCCESSFUL_OR_INCOMPLETE_CANDIDATE_CHECK'
assert not os.path.lexists(root)and not os.path.lexists('/var/lib/oroconnect-v17-backup-window-20261211-r4'),'FRESH_BACKUP_GENERATION_REQUIRED'
bodies={}
for name,body in FILES.items():
 assert name in ('worker.py','control.py')
 raw=zlib.decompress(base64.b64decode(body));assert len(raw)<=65536 and hashlib.sha256(raw).hexdigest()==PINS[name],'EXACT_REVIEWED_SOURCE_REQUIRED'
 compile(raw,name,'exec');bodies[name]=raw
parent=root.parent;s=parent.lstat();assert parent.resolve()==parent and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022,'BACKUP_PARENT_CUSTODY_REQUIRED'
root.mkdir(mode=0o700)
for name in ('gnupg','restore-runtime','configuration-before'):(root/name).mkdir(mode=0o700)
for name,body in dict(bodies,**{'recovery-library-r5.py':library}).items():
 p=root/name
 with p.open('xb')as f:f.write(body);f.flush();os.fsync(f.fileno())
 os.chmod(p,0o400)
with (root/'OWNER-NEW-PASSPHRASE-RECOVERY.json').open('x')as f:
 os.chmod(root/'OWNER-NEW-PASSPHRASE-RECOVERY.json',0o600)
 json.dump(dict(prior_backup_preserved=True,prior_root=str(old),owner_selected_new_backup_instead_of_further_passphrase_recovery=True,
  old_passphrase_not_read_or_guessed=True,new_generation=4,automatic_retry=False),f);f.flush();os.fsync(f.fileno())
print('OWNER_SELECTED_NEW_SAVED_PASSPHRASE_BACKUP_OLD_CIPHERTEXT_PRESERVED',flush=True)
os.execv('/usr/bin/python3',['/usr/bin/python3','-I','-S','-B',str(root/'control.py'),'--current-backup-and-restore'])
'''
compile(program,'fresh-backup-owner-choice','exec')
fresh_command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 2400s /usr/bin/python3 -I -S -B - <<'ORO_V17_NEW_SAVED_PASSPHRASE_BACKUP'\n"+program+"\nORO_V17_NEW_SAVED_PASSPHRASE_BACKUP\nthen oro_recovery_exit=0; else oro_recovery_exit=$?; fi\nprintf 'V17_NEW_PASSPHRASE_RECOVERY_EXIT_CODE=%s\\n' \"$oro_recovery_exit\"\nexit \"$oro_recovery_exit\"\n)\n"
reopen=(B5/'REOPEN-ONLY-IF-NEEDED.COMMAND.txt').read_text()
reopen=reopen.replace(oldpins['control.py'],pins['control.py']).replace('/root/oroconnect-backups/v17-current-recovery-20261211-r3/control.py','/root/oroconnect-backups/v17-current-recovery-20261211-r4/control.py')
for packet,fileset,kind in ((C,{'worker.py':candidate,'CHECK-CANDIDATE-AND-RESTORE.COMMAND.txt':command.encode()},'ONE_CONFIRMED_EXISTING_CANDIDATE_NO_MAINTENANCE'),
 (F,dict(files,**{'NEW-SAVED-PASSPHRASE-BACKUP.COMMAND.txt':fresh_command.encode(),'REOPEN-ONLY-IF-NEEDED.COMMAND.txt':reopen.encode()}),'OWNER_CHOSEN_NEW_BACKUP_WITH_MAINTENANCE')):
 packet.mkdir()
 for name,body in fileset.items():(packet/name).write_bytes(body)
 review=dict(status='PASSPHRASE_RECOVERY_OPTION_OFFLINE_REVIEW_PASS',option=kind,affected_checks_passed=len(checks),checks=checks,
  native_fictional_gpg_checks_preserved=9,source_and_command_sha256={name:sha(body)for name,body in fileset.items()},
  original_passphrase_known=False,passphrase_handling_defect_reproduced=False,
  actual_operation_executed=False,automatic_retry=False,production_changed=False)
 (packet/'OFFLINE-REVIEW.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8',newline='\n')
 (packet/'README.txt').write_text(('''OPTION A - ONE EXPLICIT CANDIDATE CHECK AND ISOLATED RESTORE
Use only if you choose to try your possible EXISTING generation3 phrase once.
No new backup or maintenance. Enter that candidate privately and confirm it
identically a second time. No trimming, case folding or normalization is done.
If decryption succeeds, the SAME in-memory bytes are used for the full bounded
private RAM-only restore. If it fails, stop and preserve output. No retries or
guesses are automated. Old backup and all failed records remain untouched.
'''if packet==C else'''OPTION B - ONE EXPLICIT NEW BACKUP WHEN OLD PHRASE RECOVERY IS ABANDONED
Run only after the owner chooses a new backup because the original exact phrase
cannot be recovered confidently. This is not an automatic retry. Preserve the
old ciphertext and all receipts. Prepare a NEW strong printable ASCII phrase
of20-256 characters and SAVE IT EXACTLY OFFLINE with generation4 label before
starting. Keep that saved value available throughout the maintenance window.
At Create enter it; at Confirm enter it identically. At restore REUSE THAT SAME
generation4 saved value, then confirm it again. Nothing appears while typing.
Never put it in chat, shell arguments or environment variables.
This operation temporarily pauses web/API writes, takes a current encrypted
snapshot and verifies a bounded isolated RAM-only restore, then restores exact
R11 routing. No live database restore, migration, app switch, registration
activation, SMS, website publication or APK build. If manual_reopen_required:true,
use this packet's REOPEN-ONLY command after test units close. Preserve any stop.
''')+'''Neither option recovers or brute-forces an unknown passphrase. No passphrase
is requested by this preparation. The native fictional tests reproduce correct
decryption with identical bytes and the reported error with different bytes.
Actual private-phrase correctness and acceptance are not claimed.
''',encoding='utf-8',newline='\n')
 (packet/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p.read_bytes())+'  '+p.name+'\n'for p in sorted(packet.iterdir())if p.is_file()),encoding='ascii',newline='\n')
 print(json.dumps({k:v for k,v in review.items()if k not in ('checks','source_and_command_sha256')},ensure_ascii=True))
