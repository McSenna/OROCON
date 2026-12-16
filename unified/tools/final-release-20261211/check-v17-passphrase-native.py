"""Small genuine GPG regression with fictional phrases/data under SSH uid1000."""
from pathlib import Path
import base64,hashlib,json,subprocess
B=Path(__file__).resolve().parents[2]
O=B/'docs/verification/v17-passphrase-native-20261211-r1.json'
assert not O.exists(),'PRESERVE_PASSPHRASE_NATIVE_RESULT'
source=(B/'tools/production-recovery-r5/00-STAGE.READABLE.COMMAND.txt').read_text()
marker='OROCONNECT_REVIEWED_RECOVERY_SOURCE_END'
library=source.split("<<'"+marker+"'\n",1)[1].split('\n'+marker+'\n',1)[0].encode()+b'\n'
assert hashlib.sha256(library).hexdigest()=='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36'
worker=(B/'releases/v17-restore-only-20261211-r1/worker.py').read_bytes()
assert hashlib.sha256(worker).hexdigest()=='b578014802adc583102f4b68d63d2ef0714cd17f7a3fa1a2b96e3465e4d7e4fc'
program='LIBRARY='+repr(base64.b64encode(library).decode())+'\nWORKER='+repr(base64.b64encode(worker).decode())+'\n'+r'''
from pathlib import Path
import base64,contextlib,io,json,os,stat,subprocess,tempfile,types
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_EXISTING_HOST_ACCOUNT_REQUIRED'
root=Path(tempfile.mkdtemp(prefix='oroconnect-fictional-passphrase-',dir='/home/oroconnect'))
os.chmod(root,0o700);library=base64.b64decode(LIBRARY);worker=base64.b64decode(WORKER)
checks=[];homes=[];result=None
try:
 for index,text in enumerate((' Fictional test 0123456789 ! $ \\ quotes\" ', 'Fictional Unicode café ñ ₱ 0123456789')):
  case=root/('case-'+str(index));case.mkdir(mode=0o700)
  backup=case/'backup';restore=case/'restore';backup.mkdir(mode=0o700);restore.mkdir(mode=0o700)
  for home in (backup/'gnupg',restore/'gnupg'):home.mkdir(mode=0o700);homes.append(home)
  original={'__name__':'accepted_fictional_only','__file__':str(case/'fictional.py')}
  exec(compile(library,'ACCEPTED_ENGINE_FICTIONAL_ONLY','exec'),original);original['ROOT']=backup
  original['sys']=types.SimpleNamespace(stdin=types.SimpleNamespace(isatty=lambda:True))
  answers=iter((text,text));original['getpass']=types.SimpleNamespace(GetPassWarning=UserWarning,getpass=lambda _:next(answers))
  password=original['phrase'](True)
  assert password==text.encode('utf-8');checks.append('exact_utf8_no_trim_backup_'+str(index))
  cipher=backup/'database.sql.gz.gpg'
  original['pipeline']([['/usr/bin/gzip','-1'],original['gpg'](password)],cipher,input_bytes=b'FICTIONAL ONLY; no resident data, keys or real passphrases.\n')
  original['pipeline']([original['gpg'](password,True,cipher),['/usr/bin/gzip','-t']]);checks.append('real_backup_encrypt_decrypt_integrity_'+str(index))
  module={'__name__':'restore_adapter_fictional_only','__file__':str(case/'adapter.py')}
  exec(compile(worker,'RESTORE_ADAPTER_FICTIONAL_ONLY','exec'),module);module['ROOT']=restore;module['SOURCE']=backup
  def fake_trusted(p,mode=0o600,limit=1048576):
   if p.name=='recovery-library-r5.py':return library
   if p.name=='SOURCE-BINDINGS.json':return b'{"receipts_sha256":{}}'
   if p.name=='BASELINE.json':return b'{"services":{},"tables":[]}'
   raise AssertionError('UNEXPECTED_NONFICTIONAL_READ')
  module['trusted']=fake_trusted;adapted=module['load']()
  adapted['sys']=types.SimpleNamespace(stdin=types.SimpleNamespace(isatty=lambda:True))
  adapted['getpass']=types.SimpleNamespace(GetPassWarning=UserWarning,getpass=lambda _:text)
  reentered=adapted['phrase'](False)
  assert reentered==password;checks.append('exact_utf8_no_trim_restore_'+str(index))
  with contextlib.redirect_stdout(io.StringIO()):
   adapted['pipeline']([adapted['gpg'](reentered,True,restore/'database.sql.gz.gpg'),['/usr/bin/gzip','-t']])
  checks.append('real_restore_adapter_cross_home_decryption_'+str(index))
  if index==0:
   with contextlib.redirect_stdout(io.StringIO()):
    try:adapted['pipeline']([adapted['gpg'](bytearray(b'Wrong fictional value 0123456789'),True,restore/'database.sql.gz.gpg'),['/usr/bin/gzip','-t']])
    except adapted['Stop'] as e:assert str(e)=='PIPELINE_EXIT_0_2'
    else:raise AssertionError('INCORRECT_FICTIONAL_PHRASE_ACCEPTED')
   saved=json.loads((restore/'RESTORE-PIPELINE-FAILURE.json').read_bytes())
   assert saved['stage']=='DATABASE_DECRYPTION_AND_GZIP_INTEGRITY'and'GPG_BAD_SESSION_KEY'in saved['signals']and'GPG_DECRYPTION_FAILED'in saved['signals']
   checks.append('wrong_fictional_phrase_reproduces_exact_reported_signals')
  for value in (password,reentered):
   for i in range(len(value)):value[i]=0
 result=dict(status='NATIVE_FICTIONAL_PASSPHRASE_HANDLING_PASS',checks_passed=len(checks),checks=checks,
  actual_linux_gpg=True,exact_backup_and_restore_helpers=True,ascii_special_whitespace_and_unicode=True,
  handling_defect_reproduced=False,wrong_phrase_reproduces_reported_failure=True,
  actual_operator_input_not_observed=True,real_backup_or_private_config_read=False,
  production_paths_modified=0,database_connections=0,maintenance_used=False,sms_sent=0,production_changed=False)
finally:
 for home in homes:
  p=subprocess.run(['/usr/bin/gpgconf','--homedir',str(home),'--kill','gpg-agent'],stdin=subprocess.DEVNULL,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=5)
  assert p.returncode==0,'FICTIONAL_PRIVATE_AGENT_CLOSURE_REQUIRED'
assert result is not None
print(json.dumps(result))
'''
compile(program,'<fictional-native-passphrase-test>','exec')
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519',
 '-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes',
 '-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1',
 '-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204',
 '/usr/bin/timeout --foreground 55s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=program.encode(),capture_output=True,timeout=70,creationflags=subprocess.CREATE_NO_WINDOW)
try:
 result=json.loads(p.stdout);assert p.returncode==0 and result['status']=='NATIVE_FICTIONAL_PASSPHRASE_HANDLING_PASS'
except (ValueError,AssertionError,KeyError):
 result=dict(status='NATIVE_PASSPHRASE_FIXTURE_STOP_PRESERVE',exit_code=p.returncode,
  diagnostics_not_printed=True,production_changed=False,automatic_retry=False)
O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n')
print(json.dumps(result));raise SystemExit(0 if result['status']=='NATIVE_FICTIONAL_PASSPHRASE_HANDLING_PASS'else 1)
