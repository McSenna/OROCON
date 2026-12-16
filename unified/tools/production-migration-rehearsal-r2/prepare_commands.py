"""Prepare readable, pinned administrator commands locally. Never runs VPS work."""
from pathlib import Path
import ast,hashlib,json

root=Path(__file__).resolve().parent
remote='/root/oroconnect-backups/official-migration-rehearsal-20261208-r2'
worker=(root/'worker.py').read_bytes();packet=(root/'MIGRATIONS.json').read_bytes()
pin=hashlib.sha256(worker).hexdigest();packet_pin=hashlib.sha256(packet).hexdigest()
assert b'\r'not in worker and b'\r'not in packet and worker.endswith(b'\n')and packet.endswith(b'\n')
assert ("PACKET_PIN='"+packet_pin+"'").encode()in worker
ast.parse(worker)
stage='''(
set +x
set +v
set -euo pipefail
umask 077
oro_source=$(/usr/bin/cat <<'ORO_REVIEWED_MIGRATION_SOURCE'
'''+worker.decode()+'''ORO_REVIEWED_MIGRATION_SOURCE
)
oro_packet=$(/usr/bin/cat <<'ORO_REVIEWED_EXACT_MIGRATIONS'
'''+packet.decode()+'''ORO_REVIEWED_EXACT_MIGRATIONS
)
if printf '%s\\n%s\\n%s\\n' "$oro_source" 'ORO_PACKET_BOUNDARY' "$oro_packet" | /usr/bin/timeout 30s /usr/bin/python3 -I -S -B -c '
from pathlib import Path
import hashlib,json,os,sys
payload=sys.stdin.buffer.read(262145)
if len(payload)>262144:raise SystemExit("STOP: STAGING_PAYLOAD_BOUND")
source,packet=payload.split(b"\\nORO_PACKET_BOUNDARY\\n")
source+=b"\\n"
if hashlib.sha256(source).hexdigest()!='''+json.dumps(pin)+''' or hashlib.sha256(packet).hexdigest()!='''+json.dumps(packet_pin)+''':raise SystemExit("STOP: STAGING_INTEGRITY_MISMATCH_NO_CHANGES")
ns={"__name__":"reviewed_migration_staging","__file__":"PINNED_STDIN_SOURCE"}
exec(compile(source,"PINNED_STDIN_SOURCE","exec"),ns)
ns["prepare"]()["preflight"]()
os.umask(0o077);r=ns["ROOT"]
r.mkdir(mode=0o700)
for name,raw in (("worker.py",source),("MIGRATIONS.json",packet)):
 with (r/name).open("xb")as f:f.write(raw);f.flush();os.fsync(f.fileno())
 os.chmod(r/name,0o400)
(r/"gnupg").mkdir(mode=0o700);(r/"restore-runtime").mkdir(mode=0o700)
with (r/"STAGED.json").open("x")as f:
 os.chmod(r/"STAGED.json",0o600);json.dump({"status":"STAGED_NOT_EXECUTED","source_sha256":hashlib.sha256(source).hexdigest(),"packet_sha256":hashlib.sha256(packet).hexdigest(),"production_changes":False,"database_connections":0},f);f.flush();os.fsync(f.fileno())
print("MIGRATION_REHEARSAL_STAGED_R5_BACKUP_UNCHANGED_NO_DATABASE")
'
then oro_migration_exit=0; else oro_migration_exit=$?; fi
printf 'MIGRATION_REHEARSAL_STAGE_EXIT_CODE=%s\\n' "$oro_migration_exit"
exit "$oro_migration_exit"
)
'''

def operation(flag,deadline,marker):
    return f'''(
set +x
set +v
set -eu
test "$(/usr/bin/id -u):$(/usr/bin/hostname -s)" = '0:srv2145834'
test "$(/usr/bin/sha256sum {remote}/worker.py | /usr/bin/cut -d ' ' -f 1)" = '{pin}'
test "$(/usr/bin/sha256sum {remote}/MIGRATIONS.json | /usr/bin/cut -d ' ' -f 1)" = '{packet_pin}'
if /usr/bin/timeout --foreground {deadline}s /usr/bin/python3 -I -S -B {remote}/worker.py {flag}
then oro_migration_exit=0; else oro_migration_exit=$?; fi
printf '{marker}_EXIT_CODE=%s\\n' "$oro_migration_exit"
exit "$oro_migration_exit"
)
'''

outputs={'00-STAGE.READABLE.COMMAND.txt':stage,
    '01-CHECK-ONLY.COMMAND.txt':operation('--check-only',30,'MIGRATION_REHEARSAL_PREFLIGHT'),
    '02-REHEARSAL.COMMAND.txt':operation('--launch-restore',1150,'MIGRATION_REHEARSAL')}
outputs['03-READBACK.COMMAND.txt']=f'''(
if /usr/bin/timeout 10s /usr/bin/python3 -I -S -B - <<'ORO_MIGRATION_READBACK'
from pathlib import Path
import hashlib,json,os,stat
r=Path('{remote}')
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834'
s=r.lstat();assert r.resolve()==r and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o700
for name,pin in(('worker.py','{pin}'),('MIGRATIONS.json','{packet_pin}')):
 p=r/name;s=p.lstat();assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o400
 assert hashlib.sha256(p.read_bytes()).hexdigest()==pin
for name in('STAGED.json','RESTORE-LAUNCH.json','RESTORE-ATTEMPT.json','RESTORE-RESULT.json','RESTORE-CLOSURE.json'):
 p=r/name
 if not os.path.lexists(p):print(json.dumps({{'record':name,'present':False}}));continue
 s=p.lstat();assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o600 and s.st_size<=1048576
 print(json.dumps({{'record':name,'receipt':json.loads(p.read_text())}},separators=(',',':')))
print('MIGRATION_REHEARSAL_SAVED_EVIDENCE_READ_ONLY')
ORO_MIGRATION_READBACK
then oro_migration_exit=0; else oro_migration_exit=$?; fi
printf 'MIGRATION_REHEARSAL_READBACK_EXIT_CODE=%s\\n' "$oro_migration_exit"
exit "$oro_migration_exit"
)
'''
for name,body in outputs.items():
    with (root/name).open('w',encoding='utf-8',newline='\n')as f:f.write(body)
print(json.dumps({'status':'MIGRATION_COMMANDS_PREPARED_NOT_EXECUTED','worker_sha256':pin,'packet_sha256':packet_pin,'commands':len(outputs),'vps_requests':0}))
