"""Continue the admitted window after its confirmed public-marker traversal defect.

Never rewrites the sealed operator, retries its entry point, or runs a migration.
Only the root-owned public marker directory changes from 0700 to reviewed 0755.
"""
from pathlib import Path
import ast,hashlib,json,os,re,stat,subprocess,sys

ROOT=Path('/root/oroconnect-backups/official-cutover-20261209-r1')
REVIEW='3dd3b687e9a3d6c9f4d80051f3bd9ab992fe76a2fcdef771b59cab49f669054e'
CONTROL_PIN='2c3c10cf051bd8f2a4d5a8b81c063a6eca9ff61a0a15f41f317cafe05ed58722'
EXPECTED_VHOSTS={'oroconnect.conf':'00b60c9f2bbf8289ad6d19f01b3812de48ea46c61fd21f7d8b2f86d6928e0e11',
                 'oroconnect-ssl.conf':'f6e8fe7ef0e2665a0d0e7e3e6c6f500d55f8b3025e2df7fd3d1187024a01ab3b'}

def gate_shape(directory,marker,children,canonical=True):
    return (canonical and stat.S_ISDIR(directory.st_mode) and directory.st_uid==0 and directory.st_gid==0
            and stat.S_IMODE(directory.st_mode)==0o700 and children=={'active'}
            and stat.S_ISREG(marker.st_mode) and marker.st_uid==0 and marker.st_gid==0
            and marker.st_nlink==1 and stat.S_IMODE(marker.st_mode)==0o444)

def approved_tail(tree):
    functions=[n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='final_backup']
    if len(functions)!=1:raise RuntimeError('ONE_PINNED_FINAL_BACKUP_FUNCTION_REQUIRED')
    body=functions[0].body
    positions=[i for i,n in enumerate(body) if isinstance(n,ast.Expr) and isinstance(n.value,ast.Call)
        and isinstance(n.value.func,ast.Subscript) and isinstance(n.value.func.value,ast.Name)
        and n.value.func.value.id=='o' and isinstance(n.value.func.slice,ast.Constant)
        and n.value.func.slice.value=='record' and n.value.args and isinstance(n.value.args[0],ast.Constant)
        and n.value.args[0].value=='WRITE-WINDOW.json']
    if len(positions)!=1:raise RuntimeError('EXACT_APPROVED_CONTINUATION_POINT_REQUIRED')
    return ast.Module(body=body[positions[0]:],type_ignores=[])

def main():
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise RuntimeError('EXACT_ISOLATED_FLAGS_REQUIRED')
    if os.geteuid()!=0 or os.uname().nodename.split('.')[0]!='srv2145834':raise RuntimeError('EXPECTED_ROOT_HOST_REQUIRED')
    s=ROOT.lstat()
    if ROOT.resolve()!=ROOT or not stat.S_ISDIR(s.st_mode) or s.st_uid!=0 or stat.S_IMODE(s.st_mode)!=0o700:raise RuntimeError('PRIVATE_ROOT_REQUIRED')
    source=ROOT/'control.py';s=source.lstat()
    if source.resolve()!=source or not stat.S_ISREG(s.st_mode) or s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o400:raise RuntimeError('PINNED_CONTROL_CUSTODY_REQUIRED')
    raw=source.read_bytes()
    if hashlib.sha256(raw).hexdigest()!=CONTROL_PIN:raise RuntimeError('PINNED_CONTROL_HASH_REQUIRED')
    # Original bootstrap verifies the approved manifest and all twelve members.
    control={'__name__':'verified_cutover_definitions','__file__':str(source)}
    exec(compile(raw,str(source),'exec'),control)
    control['bootstrap'](REVIEW);o=control['library']();control['verify_review'](o,REVIEW)
    before=o['admission']();control['passed_receipts'](o)
    absent=('GATE-CONTINUATION-ATTEMPT.json','GATE-CONTINUATION-RESULT.json','WRITE-WINDOW.json','WINDOW-RESULT.json',
        'MIGRATION-LAUNCH.json','MIGRATION-RESULT.json','MIGRATION-CLOSURE.json','SWITCH-ATTEMPT.json','OPEN-ATTEMPT.json','ROLLBACK-ATTEMPT.json')
    o['require'](all(not os.path.lexists(ROOT/n) for n in absent) and not os.path.lexists(o['FINAL']),'PRESERVE_CONSUMED_OR_ADVANCED_STATE_NO_RETRY')
    attempt=o['read']('WINDOW-ATTEMPT.json')
    o['require'](attempt=={'operation':'ONE_EXCLUSIVE_FINAL_WRITE_WINDOW_AND_BACKUP','automatic_retry':False},'EXACT_ORIGINAL_WINDOW_ATTEMPT_REQUIRED')
    changed={}
    for name,pin in o['VHOSTS'].items():
        original=o['trusted'](ROOT/(name+'.before'),131072,pin,0o600)
        expected=o['maintenance_text'](original.decode()).encode()
        current=o['trusted'](o['vhost_path'](name),131072,EXPECTED_VHOSTS[name])
        o['require'](current==expected,'EXACT_REVIEWED_MAINTENANCE_CONFIG_REQUIRED')
        changed[name]=o['digest'](current)
    gate=o['GATE'];o['directory'](gate.parent)
    d=gate.lstat();m=(gate/'active').lstat()
    o['require'](gate_shape(d,m,{p.name for p in gate.iterdir()},gate.resolve()==gate),'EXACT_OBSERVED_PUBLIC_GATE_SHAPE_REQUIRED')
    o['require'](o['trusted'](gate/'active',1024,mode=0o444)==b'closed\n','EXACT_PUBLIC_MARKER_REQUIRED')
    tail=approved_tail(ast.parse(raw))
    main_pid=int(before['apache2.service']['MainPID']);old=o['apache_workers'](main_pid)
    o['record']('GATE-CONTINUATION-ATTEMPT.json',{'operation':'CORRECT_PUBLIC_MARKER_TRAVERSAL_THEN_CONTINUE_UNSTARTED_FINAL_BACKUP',
        'original_review_sha256':REVIEW,'before_mode':'0700','reviewed_required_mode':'0755',
        'root_ownership_retained':True,'private_directory_permissions_changed':False,'original_window_entrypoint_retried':False,'automatic_retry':False})
    fd=os.open(gate,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
    try:
        opened=os.fstat(fd)
        o['require']((opened.st_dev,opened.st_ino,opened.st_mode,opened.st_uid,opened.st_gid)==(d.st_dev,d.st_ino,d.st_mode,d.st_uid,d.st_gid),'GATE_CHANGED_BEFORE_EXACT_CORRECTION')
        os.fchmod(fd,0o755)  # Exact reviewed public-marker mode, independent of umask.
        actual=gate.lstat()
        o['require']((actual.st_dev,actual.st_ino,actual.st_uid,actual.st_gid)==(d.st_dev,d.st_ino,0,0) and stat.S_IMODE(actual.st_mode)==0o755,'EXACT_GATE_CORRECTION_UNCONFIRMED')
    finally:os.close(fd)
    probe="import os,stat; s=os.stat('/var/lib/oroconnect-release-window-20261209-r1/active'); assert stat.S_ISREG(s.st_mode) and stat.S_IMODE(s.st_mode)==0o444; print('PUBLIC_GATE_VISIBLE')"
    access=o['command'](['/usr/sbin/runuser','-u','www-data','--','/usr/bin/python3','-I','-S','-B','-c',probe],5)
    o['require'](access==b'PUBLIC_GATE_VISIBLE\n','ACTUAL_APACHE_UID_VISIBILITY_REQUIRED')
    o['gate_closed']();o['reload_apache']();o['drain'](old,main_pid);o['gate_closed']();control['no_writers'](o)
    o['record']('GATE-CONTINUATION-RESULT.json',{'status':'PUBLIC_GATE_MODE_CORRECTED_HTTP_503_WRITERS_CLOSED_AND_DRAINED',
        'gate_mode':'0755','apache_uid_marker_visible':True,'private_permissions_changed':False,'final_backup_previously_started':False,
        'original_operator_files_changed':False,'production_migration_executed':False,'release_switched':False,'automatic_retry':False})
    print('MAINTENANCE_GATE_CORRECTED_503_CONFIRMED_FINAL_BACKUP_STARTING',flush=True)
    # Execute the exact, unmodified approved final-backup tail, including its
    # exclusive proof/artifact creation, verified R5 supervisor and result guards.
    scope=dict(control);scope.update(o=o,changed=changed)
    exec(compile(tail,'PINNED_APPROVED_FINAL_BACKUP_TAIL','exec'),scope)
    print('FINAL_ENCRYPTED_BACKUP_PASS_WRITES_REMAIN_CLOSED_NO_MIGRATION',flush=True)
    return 0

if __name__=='__main__':
    try:raise SystemExit(main())
    except Exception as error:
        code=str(error) if re.fullmatch('[A-Z0-9_]{1,180}',str(error)) else type(error).__name__
        print(json.dumps({'status':'GATE_CONTINUATION_STOP_PRESERVE_STATE_NO_RETRY','code':code,'automatic_retry':False,'production_migration_executed':False,'release_switched':False}),flush=True)
        raise SystemExit(1)
