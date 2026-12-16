"""Continue unstarted runtime installation with credentials under a root-owned parent.

Preserves the failed switch receipt, sealed operator, immutable application source,
existing application storage ownership and completed production migration.
"""
from pathlib import Path
import ast,hashlib,json,os,re,stat,sys

ROOT=Path('/root/oroconnect-backups/official-cutover-20261209-r1')
REVIEW='3dd3b687e9a3d6c9f4d80051f3bd9ab992fe76a2fcdef771b59cab49f669054e'
CONTROL_PIN='2c3c10cf051bd8f2a4d5a8b81c063a6eca9ff61a0a15f41f317cafe05ed58722'
OLD_PRIVATE=Path('/var/lib/oroconnect/release-20261208-r1')
NEW_PRIVATE=Path('/etc/oroconnect/release-20261209-r1')
RENDERER_PIN='016f0d37a04ea98f9ae5727371ac939b03f9b9f288bc2e4f3e13209138d20846'
RELOCATED_PIN='98bb8cb72b0dbeb19e3498b03808f5d2125437b98c59c1fd3d35b78bbe5b88bd'
MAIL_PARSER_PIN='92a995832a981f953712b6bb46636189f67c40140ee6366ce99c44001438e16d'

def renderer_bytes(raw):
    if hashlib.sha256(raw).hexdigest()!=RENDERER_PIN:raise RuntimeError('ORIGINAL_RENDERER_PIN_REQUIRED')
    replacements=[(b"public const PRIVATE_ROOT='/var/lib/oroconnect/release-20261208-r1';",
                   b"public const PRIVATE_ROOT='/etc/oroconnect/release-20261209-r1';"),
                  (b"'lock_directory'=>self::PRIVATE_ROOT.'/ai-lock'",
                   b"'lock_directory'=>'/var/lib/oroconnect/release-20261208-r1/ai-lock'")]
    for old,new in replacements:
        if raw.count(old)!=1:raise RuntimeError('EXACT_RUNTIME_LOCATION_REPLACEMENT_REQUIRED')
        raw=raw.replace(old,new)
    if hashlib.sha256(raw).hexdigest()!=RELOCATED_PIN:raise RuntimeError('RELOCATED_RENDERER_PIN_REQUIRED')
    return raw

def approved_switch_tail(tree):
    functions=[n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='switch']
    if len(functions)!=1:raise RuntimeError('EXACT_SWITCH_FUNCTION_REQUIRED')
    body=functions[0].body
    positions=[i for i,n in enumerate(body) if isinstance(n,ast.Expr) and isinstance(n.value,ast.Call)
        and isinstance(n.value.func,ast.Name) and n.value.func.id=='install_runtime']
    if len(positions)!=1:raise RuntimeError('EXACT_UNSTARTED_RUNTIME_CONTINUATION_REQUIRED')
    return ast.Module(body=body[positions[0]:],type_ignores=[])

def exact_application_parent(path):
    s=path.lstat()
    return path.resolve()==path and stat.S_ISDIR(s.st_mode) and s.st_uid==33 and s.st_gid==33 and stat.S_IMODE(s.st_mode)==0o750

def main():
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise RuntimeError('EXACT_ISOLATED_FLAGS_REQUIRED')
    if os.geteuid()!=0 or os.uname().nodename.split('.')[0]!='srv2145834':raise RuntimeError('EXPECTED_ROOT_HOST_REQUIRED')
    s=ROOT.lstat()
    if ROOT.resolve()!=ROOT or not stat.S_ISDIR(s.st_mode) or s.st_uid!=0 or stat.S_IMODE(s.st_mode)!=0o700:raise RuntimeError('PRIVATE_OPERATOR_ROOT_REQUIRED')
    p=ROOT/'control.py';s=p.lstat()
    if p.resolve()!=p or not stat.S_ISREG(s.st_mode) or s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o400:raise RuntimeError('CONTROL_CUSTODY_REQUIRED')
    raw=p.read_bytes()
    if hashlib.sha256(raw).hexdigest()!=CONTROL_PIN:raise RuntimeError('CONTROL_SOURCE_PIN_REQUIRED')
    control={'__name__':'verified_cutover_definitions','__file__':str(p)}
    exec(compile(raw,str(p),'exec'),control)
    control['bootstrap'](REVIEW);o=control['library']();control['verify_review'](o,REVIEW)
    o['admission']();o['gate_closed']();control['no_writers'](o)
    migration=o['read']('MIGRATION-RESULT.json');closure=o['read']('MIGRATION-CLOSURE.json');d=migration.get('details',{})
    o['require'](migration.get('status')=='PASS' and d.get('production_migration_executed')is True and d.get('ddl_statements')==34
        and d.get('old_tables_preserved')==28 and d.get('old_rows_equal_by_ephemeral_keyed_seal')is True and d.get('table_integrity_checks')==44
        and closure.get('status')=='PASS' and closure.get('unit_closed')is True,'ACTUAL_COMPLETED_PRODUCTION_MIGRATION_REQUIRED')
    o['require'](o['read']('SWITCH-ATTEMPT.json')=={'operation':'OFFICIAL_ROOT_AND_API_SWITCH','automatic_retry':False},'EXACT_PRESERVED_SWITCH_ATTEMPT_REQUIRED')
    supplementary=ROOT/'runtime-placement-r1'
    absent=('RUNTIME-PLACEMENT-ATTEMPT.json','RUNTIME-PLACEMENT-RESULT.json','RUNTIME-ENVIRONMENT.json','OROBOT-UNIT.json',
        'RUNTIME-RESULT.json','SWITCH-CONFIGURATION.json','SWITCH-RESULT.json','OPEN-ATTEMPT.json','ROLLBACK-ATTEMPT.json')
    other=(OLD_PRIVATE,NEW_PRIVATE,supplementary,Path('/opt/oroconnect-release-runtime-20261208-r1'),
        Path('/etc/systemd/system/oroconnect-orobot.service'),Path('/run/oroconnect-orobot-runtime/ADMISSION.json'))
    o['require'](all(not os.path.lexists(ROOT/n) for n in absent) and all(not os.path.lexists(p) for p in other),'PRESERVE_PARTIAL_OR_CONSUMED_RUNTIME_STATE_NO_RETRY')
    o['require'](not os.path.lexists(o['GATE']/'loopback-tests'),'EXTERNAL_WRITE_GATE_MUST_REMAIN_EXCLUSIVE')
    o['require'](exact_application_parent(OLD_PRIVATE.parent),'EXACT_OBSERVED_APPLICATION_STORAGE_REQUIRED')
    storage_before=OLD_PRIVATE.parent.lstat()
    o['directory'](NEW_PRIVATE.parent)
    for name,pin in o['VHOSTS'].items():
        original=o['trusted'](ROOT/(name+'.before'),131072,pin,0o600)
        o['require'](o['trusted'](o['vhost_path'](name))==o['maintenance_text'](original.decode()).encode(),'EXACT_MAINTENANCE_VHOST_REQUIRED')
    original_renderer=o['SOURCE']/'tools/official-release-config/OfficialCoreRuntimeConfiguration.php'
    rendered_source=renderer_bytes(o['trusted'](original_renderer,65536,RENDERER_PIN,0o444))
    mail_source=o['trusted'](o['SOURCE']/'tools/official-release-config/PreservedMailConfiguration.php',65536,MAIL_PARSER_PIN,0o444)
    tail=approved_switch_tail(ast.parse(raw))
    o['record']('RUNTIME-PLACEMENT-ATTEMPT.json',{'operation':'CONTINUE_UNSTARTED_RUNTIME_WITH_ROOT_PROTECTED_CONFIGURATION',
        'original_review_sha256':REVIEW,'private_configuration_root':str(NEW_PRIVATE),'application_lock_root':str(OLD_PRIVATE/'ai-lock'),
        'renderer_sha256':RELOCATED_PIN,'existing_storage_ownership_changed':False,'sealed_operator_changed':False,
        'application_source_changed':False,'production_migration_repeated':False,'original_switch_entrypoint_retried':False,'automatic_retry':False})
    supplementary.mkdir(mode=0o700);os.chmod(supplementary,0o700)
    o['exclusive'](supplementary/'OfficialCoreRuntimeConfiguration.php',rendered_source,0o400)
    o['exclusive'](supplementary/'PreservedMailConfiguration.php',mail_source,0o400)
    # Only the existing fixed AI job-lock path goes in app-owned storage. No
    # approval, database password, Gmail secret or config JSON is stored there.
    OLD_PRIVATE.mkdir(mode=0o750);os.chown(OLD_PRIVATE,0,33);os.chmod(OLD_PRIVATE,0o750)
    lock=OLD_PRIVATE/'ai-lock';lock.mkdir(mode=0o700);os.chown(lock,33,33);os.chmod(lock,0o700)
    original_command=o['command'];calls=0
    def runtime_command(args,*positional,**keywords):
        nonlocal calls
        if args and str(args[-1])==str(original_renderer):
            o['require'](calls==0 and str(args[0])=='/usr/bin/php8.3','EXACT_SINGLE_PRIVATE_RENDER_REQUIRED')
            o['trusted'](supplementary/'OfficialCoreRuntimeConfiguration.php',65536,RELOCATED_PIN,0o400)
            o['trusted'](supplementary/'PreservedMailConfiguration.php',65536,MAIL_PARSER_PIN,0o400)
            args=list(args);args[-1]=str(supplementary/'OfficialCoreRuntimeConfiguration.php');calls+=1
        return original_command(args,*positional,**keywords)
    o['PRIVATE']=NEW_PRIVATE;o['command']=runtime_command
    previous_mask=os.umask(0o022)
    try:
        scope=dict(control);scope.update(o=o,pin=REVIEW)
        # Exact approved runtime/service/routing/smoke sequence. The consumed
        # SWITCH-ATTEMPT write is excluded; every remaining guard is unchanged.
        exec(compile(tail,'PINNED_APPROVED_RUNTIME_AND_SWITCH_TAIL','exec'),scope)
    finally:os.umask(previous_mask)
    o['require'](calls==1,'ONE_RENDERED_CONFIGURATION_REQUIRED')
    storage_after=OLD_PRIVATE.parent.lstat()
    o['require'](all(getattr(storage_before,k)==getattr(storage_after,k) for k in ('st_dev','st_ino','st_uid','st_gid','st_mode')),'EXISTING_STORAGE_IDENTITY_OR_MODE_CHANGED')
    o['directory'](NEW_PRIVATE,0o750)
    o['record']('RUNTIME-PLACEMENT-RESULT.json',{'status':'ROOT_PROTECTED_RUNTIME_AND_OFFICIAL_SWITCH_PASS_MAINTENANCE_RETAINED',
        'private_configuration_root':str(NEW_PRIVATE),'configuration_parent_root_owned':True,'existing_upload_storage_ownership_unchanged':True,
        'sealed_operator_changed':False,'application_source_changed':False,'production_migration_repeated':False,'real_biometrics_enabled':False,'automatic_retry':False})
    print('OFFICIAL_RUNTIME_AND_SOURCE_SWITCH_PASS_EXTERNAL_MAINTENANCE_RETAINED',flush=True)
    return 0

if __name__=='__main__':
    try:raise SystemExit(main())
    except Exception as e:
        code=str(e) if re.fullmatch('[A-Z0-9_]{1,180}',str(e)) else type(e).__name__
        print(json.dumps({'status':'RUNTIME_PLACEMENT_STOP_PRESERVE_STATE_NO_RETRY','code':code,'automatic_retry':False,'production_migration_repeated':False}),flush=True)
        raise SystemExit(1)
