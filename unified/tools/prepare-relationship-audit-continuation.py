"""Continue the unstarted read-only audit after verified package maintenance."""
from pathlib import Path
import hashlib
B=Path(__file__).resolve().parents[1];p=B/'tools/PRODUCTION-RELATIONSHIP-AUDIT.READONLY.COMMAND.txt';raw=p.read_bytes()
assert hashlib.sha256(raw).hexdigest()=='7b5a4710f5dd779ccd9b370a1938d42f369b5e5dff8b549d8b12e06d3027e48f'
s=raw.decode().replace('a7a00f0da0a447f0a5d4ed5f02bc6663','9a8ba4d61d39412f9012d25aec7a5036').replace('7c8c6540be9f48a3a8b59f347c1eceb6','fc51c290c88f414f83d0c2473b117f3a')
pre=r'''from pathlib import Path
import hashlib,json,os,stat,subprocess
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
for name,pin in {'/opt/oroconnect-release-runtime-20261208-r1/release_orobot.py':'40de63ca60c7548f62d67c04c814ed2a7b0a6dd2bc42e4584414c8399dd756c7','/etc/systemd/system/oroconnect-orobot.service':'1a7bb8214c13cfd6218c2e323f6c8a78027a79890d07bf1ac36a97c79ac0ea32'}.items():
 p=Path(name);v=p.lstat();assert p.resolve()==p and stat.S_ISREG(v.st_mode)and v.st_uid==0 and v.st_nlink==1 and not v.st_mode&0o022 and hashlib.sha256(p.read_bytes()).hexdigest()==pin,'PUBLIC_RUNTIME_CUSTODY_STOP'
for name,pin in {'oroconnect.conf':'89032c27132335dffbf033df170f0ee886aa5d363ac778b7abed7bfd06405e76','oroconnect-ssl.conf':'b11a35b3378be1dcbabf240ae63b9bfe0c833e26353a12a569c44dd6387dfc8b'}.items():
 p=Path('/etc/apache2/sites-available')/name;v=p.lstat();assert p.resolve()==p and stat.S_ISREG(v.st_mode)and v.st_uid==0 and not v.st_mode&0o022,'VHOST_CUSTODY_STOP';raw=p.read_bytes();assert hashlib.sha256(raw.replace(b'/opt/oroconnect-official-release-20261209-r9',b'/opt/oroconnect-official-release-20261209-r8')).hexdigest()==pin,'EXACT_R9_ROUTING_REQUIRED'
q=subprocess.run(['/usr/bin/systemctl','show','oroconnect-orobot.service','--property=ActiveState,InvocationID,CPUQuotaPerSecUSec,MemoryMax,MemorySwapMax,TasksMax,Restart','--no-pager'],capture_output=True,text=True,timeout=3,check=True);v=dict(x.split('=',1)for x in q.stdout.splitlines()if '='in x)
assert all(v.get(k)==x for k,x in {'ActiveState':'active','InvocationID':'dc84deba1aac4215b7781d92be6029b5','CPUQuotaPerSecUSec':'1s','MemoryMax':'2147483648','MemorySwapMax':'0','TasksMax':'64','Restart':'no'}.items()),'UNCHANGED_NATIVE_QWEN_CAPS_REQUIRED'
q=subprocess.run(['/usr/bin/journalctl','--since','2026-12-09 06:10:00 UTC','--until','2026-12-09 06:14:00 UTC','-t','needrestart','-o','json','--no-pager'],capture_output=True,text=True,timeout=4)
records=[]
for line in q.stdout.splitlines():
 try:records.append(json.loads(line))
 except ValueError:pass
messages=[str(v.get('MESSAGE',''))for v in records]
print(json.dumps({'status':'POST_MAINTENANCE_CUSTODY_AND_CURRENT_GENERATIONS_RECONCILED','exact_r9_vhost_reversal_matches':True,'runner_and_unit_hashes_unchanged':True,'resource_caps_unchanged':True,'needrestart_entries':len(records),'services_mentioned_by_needrestart':[n for n in ('apache2.service','mariadb.service','oroconnect-orobot.service')if any(n in m for m in messages)],'journal_exit_code':q.returncode,'raw_messages_printed':False,'database_connections':0,'files_changed':0},separators=(',',':')))
'''
compile(pre,'post_maintenance_read_only_admission','exec')
marker='for oro_core in apache2.service mariadb.service;'
at=s.index(marker);s=s[:at]+"/usr/bin/timeout 15s /usr/bin/python3 -I -S -B - <<'ORO_POST_MAINTENANCE_READ_ONLY_ADMISSION'\n"+pre+"ORO_POST_MAINTENANCE_READ_ONLY_ADMISSION\n"+s[at:]
s=s.replace(' = "$oro_pin"; done',' = "$oro_pin" || { printf \'%s\\n\' \'AUDIT_SERVICE_GENERATION_CHANGED_STOP\'; exit 1; }; done')
s=s.replace('PRODUCTION_RELATIONSHIP_AUDIT_EXIT_CODE','PRODUCTION_RELATIONSHIP_CONTINUATION_EXIT_CODE')
out=B/'tools/PRODUCTION-RELATIONSHIP-AUDIT.POST-MAINTENANCE.COMMAND.txt';assert not out.exists();out.write_text(s,encoding='utf-8',newline='\n');print(hashlib.sha256(out.read_bytes()).hexdigest())
