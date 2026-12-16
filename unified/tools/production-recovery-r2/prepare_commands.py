"""Local-only command preparation. No network, credential input or subprocesses."""
from pathlib import Path
import hashlib,json

r=Path(__file__).resolve().parent
raw=(r/'worker.py').read_bytes()
assert b'\r'not in raw and raw.endswith(b'\n')and not raw.endswith(b'\n\n')
source=raw.decode('utf-8');pin=hashlib.sha256(raw).hexdigest()
assert 'OROCONNECT_REVIEWED_RECOVERY_SOURCE_END'not in source
root='/root/oroconnect-backups/official-upgrade-20261208-r2'
stage="""(
set +x
set +v
set -euo pipefail
umask 077
oro_recovery_source=$(/usr/bin/cat <<'OROCONNECT_REVIEWED_RECOVERY_SOURCE_END'
"""+source+"""OROCONNECT_REVIEWED_RECOVERY_SOURCE_END
)
test "$(printf '%s\\n' "$oro_recovery_source" | /usr/bin/sha256sum | /usr/bin/cut -d ' ' -f 1)" = '"""+pin+"""'
printf '%s\\n' 'OFFICIAL_RECOVERY_SOURCE_SHA256_VERIFIED_BEFORE_STAGING'
printf '%s\\n' "$oro_recovery_source" | /usr/bin/timeout 30s /usr/bin/python3 -I -S -B -c '
from pathlib import Path
import hashlib,json,os,sys
raw=sys.stdin.buffer.read(65537)
if len(raw)>65536 or hashlib.sha256(raw).hexdigest()!="""+json.dumps(pin)+""":raise SystemExit("STOP: SOURCE_PIN_MISMATCH_NO_CHANGES")
ns={"__name__":"reviewed_recovery_staging","__file__":"PINNED_STDIN_SOURCE"}
exec(compile(raw,"PINNED_STDIN_SOURCE","exec"),ns)
ns["preflight"]()
os.umask(0o077);root=ns["ROOT"]
root.mkdir(mode=0o700)
with (root/"worker.py").open("xb")as f:f.write(raw);f.flush();os.fsync(f.fileno())
os.chmod(root/"worker.py",0o400)
(root/"gnupg").mkdir(mode=0o700);(root/"restore-runtime").mkdir(mode=0o700)
ns["saved"]("STAGED.json",{"status":"STAGED_NOT_BACKED_UP","source_sha256":hashlib.sha256(raw).hexdigest(),"database":"oro_live_v2","services_started":False,"database_connections":0})
print("OFFICIAL_RECOVERY_STAGED_NO_BACKUP_NO_DATABASE")
'
printf '%s\\n' 'OFFICIAL_RECOVERY_STAGE_EXIT_CODE=0'
)
"""

def operation(flag,label,deadline):
    timeout_flags="--foreground " if flag in ("--launch-backup","--launch-restore") else ""
    return f"""(
set +x
set +v
set -eu
test "$(/usr/bin/id -u):$(/usr/bin/hostname -s)" = '0:srv2145834'
test "$(/usr/bin/sha256sum {root}/worker.py | /usr/bin/cut -d ' ' -f 1)" = '{pin}'
if /usr/bin/timeout {timeout_flags}{deadline}s /usr/bin/python3 -I -S -B {root}/worker.py {flag}
then oro_recovery_exit=0; else oro_recovery_exit=$?; fi
printf '{label}_EXIT_CODE=%s\\n' "$oro_recovery_exit"
exit "$oro_recovery_exit"
)
"""

outputs={'00-STAGE.READABLE.COMMAND.txt':stage,
    '01-CHECK-ONLY.COMMAND.txt':operation('--check-only','OFFICIAL_RECOVERY_PREFLIGHT',30),
    '02-BACKUP.COMMAND.txt':operation('--launch-backup','OFFICIAL_BACKUP',1150),
    '03-RESTORE-VERIFY.COMMAND.txt':operation('--launch-restore','OFFICIAL_RESTORE_VERIFY',1150)}
readback=f"""(
if /usr/bin/timeout 10s /usr/bin/python3 -I -S -B - <<'OROCONNECT_RECOVERY_READBACK'
from pathlib import Path
import hashlib,json,os,stat
try:
    if os.geteuid()!=0 or os.uname().nodename.split('.')[0]!='srv2145834':raise RuntimeError('EXPECTED_ADMINISTRATOR_HOST_REQUIRED')
    root=Path('{root}');s=root.lstat()
    if root.resolve()!=root or not stat.S_ISDIR(s.st_mode)or s.st_uid!=0 or stat.S_IMODE(s.st_mode)!=0o700:raise RuntimeError('PRIVATE_ROOT_CUSTODY_STOP')
    if hashlib.sha256((root/'worker.py').read_bytes()).hexdigest()!='{pin}':raise RuntimeError('SOURCE_PIN_STOP')
    for name in('STAGED.json','BACKUP-LAUNCH.json','BACKUP-ATTEMPT.json','CRYPTO-PREFLIGHT.json','BACKUP-RESULT.json','BACKUP-CLOSURE.json','RESTORE-LAUNCH.json','RESTORE-ATTEMPT.json','RESTORE-RESULT.json','RESTORE-CLOSURE.json'):
        p=root/name
        if not os.path.lexists(p):print(json.dumps({{'record':name,'present':False}}));continue
        s=p.lstat()
        if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o600 or s.st_size>1048576:raise RuntimeError('PRIVATE_RECEIPT_CUSTODY_STOP')
        print(json.dumps({{'record':name,'present':True,'receipt':json.loads(p.read_text())}},separators=(',',':')))
    print('OFFICIAL_RECOVERY_SAVED_RECEIPTS_READ_ONLY_NO_DECRYPTION')
except Exception as e:
    print(json.dumps({{'status':'READBACK_STOP','safe_reason':str(e)if type(e)is RuntimeError else type(e).__name__}}));raise SystemExit(1)
OROCONNECT_RECOVERY_READBACK
then oro_recovery_exit=0; else oro_recovery_exit=$?; fi
printf 'OFFICIAL_RECOVERY_READBACK_EXIT_CODE=%s\\n' "$oro_recovery_exit"
exit "$oro_recovery_exit"
)
"""
outputs['04-READBACK.COMMAND.txt']=readback
for name,text in outputs.items():
    (r/name).open('x',encoding='utf-8',newline='\n').write(text)
(r/'SOURCE.json').open('x',encoding='utf-8').write(json.dumps({'status':'PREPARED_NOT_EXECUTED','source_sha256':pin,'source_bytes':len(raw),
    'database':'oro_live_v2','root':root,'new_permanent_database':False,'deployment_authorized':False,'production_restore_authorized':False},indent=2)+'\n')
print(json.dumps({'status':'RECOVERY_COMMANDS_PREPARED_LOCALLY_NOT_EXECUTED','source_sha256':pin,'command_files':len(outputs),'vps_requests':0}))
