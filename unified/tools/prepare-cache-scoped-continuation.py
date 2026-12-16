"""Finish the diagnosed cache-guard stop using already prepared immutable assets."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];P=B/'releases/production-pressure-ui-20261209-r1';UI=B/'releases/production-operational-ui-20261209-r1'
def sha(b):return hashlib.sha256(b).hexdigest()
def main():
    previous=json.loads((UI/'BASE-SOURCE-INVENTORY.json').read_bytes());final={v['path']:v for v in previous}
    final.update({v['path']:v for v in json.loads((UI/'PATCH-INVENTORY.json').read_bytes())});inventory_pin=sha((json.dumps(list(final.values()),separators=(',',':'))+'\n').encode())
    source=r'''from pathlib import Path
import hashlib,json,os,re,stat,subprocess,sys,time
ROOT=Path('/root/oroconnect-backups/official-pressure-ui-20261209-r1')
UI=Path('/root/oroconnect-backups/official-operational-ui-20261209-r1')
def require(v,c):
 if not v:raise RuntimeError(c)
def sha(b):return hashlib.sha256(b).hexdigest()
require(os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED')
def root_bytes(p,pin=None,mode=0o400):
 s=p.lstat();require(p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==mode and s.st_size<=4194304,'ROOT_FILE_CUSTODY_REQUIRED')
 raw=p.read_bytes()
 if pin:require(sha(raw)==pin,'SOURCE_PIN_REQUIRED')
 return raw
repair={'__name__':'pinned_repair_helpers_only'};exec(compile(root_bytes(ROOT/'operator.py',REPAIR_OPERATOR_SHA),'PINNED_REPAIR_HELPERS','exec'),repair)
ns={'__name__':'pinned_ui_helpers_only'};exec(compile(root_bytes(UI/'operator.py',UI_OPERATOR_SHA),'PINNED_UI_HELPERS','exec'),ns)
trusted=ns['trusted'];command=ns['command'];ns['directory'](ROOT,0o700);ns['directory'](UI,0o700)
for folder,pin in [(ROOT,REPAIR_REVIEW_SHA),(UI,UI_REVIEW_SHA)]:
 for line in root_bytes(folder/'REVIEW-SHA256SUMS.txt',pin).decode().splitlines():
  h,name=line.split('  ',1);trusted(folder/name,h,0o400)
require(not any(os.path.lexists(p)for p in [ROOT/'CACHE-CONTINUATION-ATTEMPT.json',ROOT/'RESULT.json',UI/'RESULT.json']),'CONSUMED_CONTINUATION_PRESERVE_NO_RETRY')
root_bytes(ROOT/'ATTEMPT.json',mode=0o600);root_bytes(UI/'ATTEMPT.json',mode=0o600)
core={k:v for k,v in ns['SERVICES'].items()if k!='oroconnect-orobot.service'};ns['SERVICES']=core;ns['services']()
def q():return dict(x.split('=',1)for x in command(['/usr/bin/systemctl','show','oroconnect-orobot.service','--property=ActiveState,InvocationID,MainPID,Result','--no-pager']).decode().splitlines()if '='in x)
before=q();require(before=={'MainPID':'0','Result':'success','ActiveState':'inactive','InvocationID':'5012c8b8f4684178b7076fda92ac4b13'},'OBSERVED_ROLLED_BACK_CLOSED_UNIT_REQUIRED')
unit=repair['UNIT'];runner=repair['RUNNER'];trusted(unit,repair['UNIT_PIN']);old_runner=trusted(runner,repair['OLD_RUNNER'],0o444);new_runner=trusted(ROOT/'payload/release_orobot.py',repair['RUNNER_PIN'],0o400)
private_before=ns['private_pins']();raw_runtime=trusted(repair['OLD']/'runtime.json',private_before['runtime.json'],0o400,33,33);raw_factory=trusted(repair['OLD']/'orobot-factory.json',private_before['orobot-factory.json'],0o400,33,33)
new_runtime,new_factory=repair['rebind'](raw_runtime,raw_factory)
trusted(repair['NEW']/'runtime.json',sha(new_runtime),0o400,33,33);trusted(repair['NEW']/'orobot-factory.json',sha(new_factory),0o400,33,33)
inventory=json.loads(root_bytes(UI/'SUPPLEMENTAL-SOURCE-INVENTORY.json',PREPARED_INVENTORY_SHA,0o600));ns['verify_tree'](ns['NEXT'],inventory)
block=root_bytes(Path('/root/oroconnect-backups/official-android-publication-20261209-r1/DOWNLOAD-BLOCK.txt'),repair['DOWNLOAD_BLOCK_PIN'])
html_cache=b'<Files "index.html">\nHeader always set Cache-Control "no-cache, must-revalidate"\n</Files>\n'
vhost_pins={'oroconnect.conf':'8eb30770264305b9ea35fbf1bc3d1024a9c15b1528ecf785db40c7bf324f7d69','oroconnect-ssl.conf':'1e065cb141a0a208faab7127e7352985a16dc80d6e1df128a82584361928b7b6'}
saved={}
for name,pin in vhost_pins.items():
 saved[name]=root_bytes(ROOT/(name+'.before'),pin,0o600);require(trusted(Path('/etc/apache2/sites-available')/name,pin)==saved[name],'UNCHANGED_PUBLISHED_VHOST_REQUIRED')
 require(saved[name].count(html_cache)==1 and saved[name].count(block)==1 and saved[name].count(b'Header always set Cache-Control "no-cache, must-revalidate"')==2,'EXACT_HTML_AND_DOWNLOAD_CACHE_BLOCKS_REQUIRED')
 require(Path('/etc/apache2/sites-enabled',name).resolve()==Path('/etc/apache2/sites-available')/name,'ENABLED_VHOST_REQUIRED')
require(not os.path.lexists('/var/lib/oroconnect-release-window-20261209-r1/active'),'OPEN_RELEASE_REQUIRED')
def cpu():return [int(v)for v in Path('/proc/stat').read_text().splitlines()[0].split()[1:9]]
previous=cpu()
for _ in range(6):
 m={k:int(v.strip().split()[0])*1024 for k,v in (x.split(':',1)for x in Path('/proc/meminfo').read_text().splitlines())};require(m['MemAvailable']>=4*1024**3 and m['SwapTotal']==m['SwapFree'],'QUIET_MEMORY_ADMISSION_REQUIRED');time.sleep(2);now=cpu();delta=[b-a for a,b in zip(previous,now)];total=sum(delta)
 require(all(v>=0 for v in delta)and total>0 and sum(delta[i]for i in (0,1,2,5,6))/total<.8 and delta[4]/total<.1 and delta[7]/total<.1,'QUIET_CPU_ADMISSION_REQUIRED');previous=now
repair['put']('CACHE-CONTINUATION-ATTEMPT.json',{'operation':'SCOPED_CACHE_CONTINUATION_PREPARED_SOURCE_REUSED','prior_stop':'EXISTING_CACHE_POLICY_REQUIRED','automatic_retry':False})
changed={};started_id=None;runner_changed=False;phase='REINSTALL_REVIEWED_RUNNER'
try:
 p=runner.with_name('release_orobot.py.cache-continuation.tmp');fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o444)
 with os.fdopen(fd,'wb')as f:os.fchmod(f.fileno(),0o444);f.write(new_runner);f.flush();os.fsync(f.fileno())
 trusted(runner,repair['OLD_RUNNER'],0o444);os.replace(p,runner);runner_changed=True
 phase='ONE_EXPLICIT_START_AND_NATIVE_ADMISSION'
 try:command(['/usr/bin/systemctl','start','oroconnect-orobot.service'],30)
 finally:
  current=q()
  if current.get('InvocationID')!=before['InvocationID']and re.fullmatch('[a-f0-9]{32}',current.get('InvocationID','')):started_id=current['InvocationID']
 require(current.get('ActiveState')=='active'and started_id is not None,'CORRECTED_UNIT_ACTIVE_REQUIRED')
 deadline=time.monotonic()+75
 while True:
  require(time.monotonic()<deadline and q().get('ActiveState')=='active','NATIVE_ADMISSION_DEADLINE')
  h=subprocess.run(['/usr/bin/curl','--noproxy','*','--silent','--show-error','--connect-timeout','1','--max-time','2','http://127.0.0.1:11434/health'],capture_output=True,timeout=3)
  try:ready=h.returncode==0 and json.loads(h.stdout).get('status')=='ok'
  except (ValueError,AttributeError):ready=False
  if ready and Path('/run/oroconnect-orobot-runtime/ADMISSION.json').exists():break
  time.sleep(.5)
 probe="require $argv[1]; (new HostedOroBotAdmission($argv[2],$argv[3],$argv[4]))(); echo 'HOSTED_ADMISSION_PASS';"
 value=command(['/usr/sbin/runuser','-u','www-data','--','/usr/bin/php8.3','-d','auto_prepend_file=','-d','auto_append_file=','-d','display_errors=0','-d','log_errors=0','-r',probe,str(ns['NEXT']/'backend/services/local/HostedOroBotAdmission.php'),repair['RUNNER_PIN'],'cb259c364687b24edf81f4d7ed15700ba402c80f17fba9be859a0e4fd2e795fe','1af2c02c89d4cc5357cc4a55f8c60458bbdc8efdc18efbb31e24652ff675d3d5'],10)
 require(value==b'HOSTED_ADMISSION_PASS','ACTUAL_PHP_ADMISSION_REQUIRED');ns['SERVICES']={**core,'oroconnect-orobot.service':started_id};ns['services']()
 phase='SCOPED_CACHE_ROUTING_CONTINUATION'
 for name,raw in saved.items():
  base=ns['BASE'].as_posix().encode();nxt=ns['NEXT'].as_posix().encode();require(base in raw and nxt not in raw,'PREPARED_SOURCE_ROUTING_REQUIRED')
  updated=raw.replace(base,nxt)
  old_path=b'SetEnv OROCONNECT_UNIFIED_CONFIG '+str(repair['OLD']/'runtime.json').encode();old_pin=b'SetEnv OROCONNECT_UNIFIED_CONFIG_SHA256 '+sha(raw_runtime).encode()
  require(updated.count(old_path)==updated.count(old_pin)==1,'EXACT_ORIGINAL_PRIVATE_BINDING_REQUIRED')
  updated=updated.replace(old_path,b'SetEnv OROCONNECT_UNIFIED_CONFIG '+str(repair['NEW']/'runtime.json').encode()).replace(old_pin,b'SetEnv OROCONNECT_UNIFIED_CONFIG_SHA256 '+sha(new_runtime).encode())
  require(updated.count(html_cache)==1 and updated.count(block)==1,'BOTH_CACHE_BLOCKS_PRESERVED_REQUIRED')
  ns['atomic_vhost'](name,updated,sha(raw));changed[name]=sha(updated)
 command(['/usr/sbin/apache2ctl','configtest']);command(['/usr/bin/systemctl','reload','apache2.service'],30)
 phase='POSTCHECK';ns['smoke']();ns['services']();require(ns['private_pins']()==private_before,'ORIGINAL_PRIVATE_CONFIG_CHANGED');trusted(unit,repair['UNIT_PIN']);trusted(runner,repair['RUNNER_PIN'],0o444)
 answer={'status':'PRESSURE_SAFE_QWEN_AND_OPERATIONAL_UI_DEPLOYED_ACCEPTANCE_PENDING','new_vhost_hashes':changed,'source_root':str(ns['NEXT']),'orobot_invocation_id':started_id,'runtime_configuration_path':str(repair['NEW']/'runtime.json'),'runtime_sha256':sha(new_runtime),'runner_sha256':repair['RUNNER_PIN'],'cpu_memory_swap_isolation_unchanged':True,'private_original_configuration_preserved':True,'database_connections':0,'database_writes':0,'model_generation_requests':0,'prior_genuine_qwen_acceptance_reused':True,'native_php_admission':'PASS','download_alias_and_cache_preserved':True,'previous_attempts_preserved':True,'automatic_retry':False}
 repair['put']('RESULT.json',answer);ns['record']('RESULT.json',answer);print(json.dumps(answer,separators=(',',':')))
except Exception as e:
 rollback='NO_ROUTING_CHANGE'
 try:
  for name,pin in changed.items():ns['atomic_vhost'](name,saved[name],pin)
  if changed:command(['/usr/sbin/apache2ctl','configtest']);command(['/usr/bin/systemctl','reload','apache2.service'],30);rollback='PRIOR_ROUTING_RESTORED'
  if started_id:require(q().get('InvocationID')==started_id,'OWNED_UNIT_REQUIRED');command(['/usr/bin/systemctl','stop','oroconnect-orobot.service'],30)
  if runner_changed:
   require(q().get('MainPID')=='0','CLOSED_UNIT_REQUIRED');trusted(runner,repair['RUNNER_PIN'],0o444);p=runner.with_name('release_orobot.py.cache-rollback.tmp');fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o444)
   with os.fdopen(fd,'wb')as f:os.fchmod(f.fileno(),0o444);f.write(old_runner);f.flush();os.fsync(f.fileno())
   os.replace(p,runner)
 except Exception:rollback='ROLLBACK_UNCONFIRMED_ADMINISTRATOR_REQUIRED'
 print(json.dumps({'status':'SCOPED_CACHE_CONTINUATION_STOP_PRESERVE_NO_RETRY','phase':phase,'code':str(e)if type(e)is RuntimeError else type(e).__name__,'routing_rollback':rollback,'database_restore_executed':False,'automatic_retry':False},separators=(',',':')));raise SystemExit(1)
'''
    values={'REPAIR_OPERATOR_SHA':repr(sha((P/'operator.py').read_bytes())),'UI_OPERATOR_SHA':repr(sha((UI/'operator.py').read_bytes())),'REPAIR_REVIEW_SHA':repr(sha((P/'REVIEW-SHA256SUMS.txt').read_bytes())),'UI_REVIEW_SHA':repr(sha((UI/'REVIEW-SHA256SUMS.txt').read_bytes())),'PREPARED_INVENTORY_SHA':repr(inventory_pin)}
    for k,v in values.items():source=source.replace(k,v)
    compile(source,'scoped_cache_continuation','exec')
    command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 180s /usr/bin/python3 -I -S -B - <<'ORO_SCOPED_CACHE_CONTINUATION'\n"+source+"ORO_SCOPED_CACHE_CONTINUATION\nthen oro_finish_exit=0; else oro_finish_exit=$?; fi\nprintf 'OFFICIAL_PRESSURE_UI_CONTINUATION_EXIT_CODE=%s\\n' \"$oro_finish_exit\"\nexit \"$oro_finish_exit\"\n)\n"
    out=P/'SCOPED-CACHE-CONTINUATION.COMMAND.txt';assert not out.exists();out.write_text(command,encoding='utf-8',newline='\n')
    result={'status':'SCOPED_HTML_AND_DOWNLOAD_CACHE_CONTINUATION_PREPARED_NOT_EXECUTED','command_sha256':sha(command.encode()),'source_review_sha256':sha((P/'REVIEW-SHA256SUMS.txt').read_bytes()),'prepared_r8_inventory_sha256':inventory_pin,'reuses_existing_source_and_private_configuration':True,'database_changes':False,'automatic_retry':False}
    (P/'CACHE-CONTINUATION-REVIEW.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps(result))
if __name__=='__main__':main()
