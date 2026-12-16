"""Correct only the immutable public-directory rewrite prerequisite, then smoke.

No migration, model restart, credential rewrite, account change or external reopening.
The original sealed operator and all previous attempt receipts remain untouched.
"""
from pathlib import Path
import ast,hashlib,json,os,re,stat,subprocess,sys

ROOT=Path('/root/oroconnect-backups/official-cutover-20261209-r1')
REVIEW='3dd3b687e9a3d6c9f4d80051f3bd9ab992fe76a2fcdef771b59cab49f669054e'
CONTROL_PIN='2c3c10cf051bd8f2a4d5a8b81c063a6eca9ff61a0a15f41f317cafe05ed58722'
OBSERVED={'oroconnect.conf':'0bf3ff1fb3a13a6ebb851d5489a226eb204ca4118b4bea677b1707757da8e197',
          'oroconnect-ssl.conf':'feaf87c4063ada49637777721f513a56bc685fa5fdefc9ee560bbc15403531e4'}

def public_options(raw,public):
    old=('<Directory "'+public+'">\nOptions -Indexes -FollowSymLinks\nAllowOverride None\nRequire all granted\nRewriteEngine On\n').encode()
    new=old.replace(b'Options -Indexes -FollowSymLinks\n',b'Options -Indexes -FollowSymLinks +SymLinksIfOwnerMatch\n')
    if raw.count(old)!=1:raise RuntimeError('EXACT_IMMUTABLE_PUBLIC_DIRECTORY_BLOCK_REQUIRED')
    return raw.replace(old,new)

def approved_smoke_tail(tree):
    functions=[n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='switch']
    if len(functions)!=1:raise RuntimeError('ONE_PINNED_SWITCH_FUNCTION_REQUIRED')
    body=functions[0].body
    positions=[i for i,n in enumerate(body) if isinstance(n,ast.Assign) and any(isinstance(t,ast.Name) and t.id=='body' for t in n.targets)
        and isinstance(n.value,ast.Call) and isinstance(n.value.func,ast.Attribute) and isinstance(n.value.func.value,ast.Name)
        and n.value.func.value.id=='json' and n.value.func.attr=='loads' and n.value.args
        and isinstance(n.value.args[0],ast.Call) and n.value.args[0].args
        and isinstance(n.value.args[0].args[0],ast.Constant) and n.value.args[0].args[0].value=='/api/index.php/release/capabilities']
    if len(positions)!=1:raise RuntimeError('EXACT_UNFINISHED_SMOKE_CONTINUATION_REQUIRED')
    return ast.Module(body=body[positions[0]:],type_ignores=[])

def public_tree(o):
    public=o['SOURCE']/'public';inventory=json.loads(o['trusted'](ROOT/'SOURCE-INVENTORY.json',262144,mode=0o400))
    expected={v['path'] for v in inventory if v['path'].startswith('public/')}
    actual=set()
    for p in [public]+list(public.rglob('*')):
        s=p.lstat()
        o['require'](p.resolve()==p and s.st_uid==0 and s.st_gid==33 and not s.st_mode&0o222,'IMMUTABLE_PUBLIC_TREE_REQUIRED')
        if stat.S_ISREG(s.st_mode):
            o['require'](s.st_nlink==1,'SINGLE_PUBLIC_FILE_REQUIRED');actual.add(p.relative_to(o['SOURCE']).as_posix())
        else:o['require'](stat.S_ISDIR(s.st_mode),'PUBLIC_SYMLINK_OR_SPECIAL_FILE_REJECTED')
    o['require'](actual==expected,'EXACT_PUBLIC_INVENTORY_REQUIRED')

def bootstrap():
    if sys.platform!='linux' or os.geteuid()!=0 or os.uname().nodename.split('.')[0]!='srv2145834':raise RuntimeError('EXPECTED_ROOT_HOST_REQUIRED')
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise RuntimeError('EXACT_ISOLATED_FLAGS_REQUIRED')
    s=ROOT.lstat()
    if ROOT.resolve()!=ROOT or not stat.S_ISDIR(s.st_mode) or s.st_uid!=0 or stat.S_IMODE(s.st_mode)!=0o700:raise RuntimeError('PRIVATE_OPERATOR_ROOT_REQUIRED')
    p=ROOT/'control.py';s=p.lstat()
    if p.resolve()!=p or not stat.S_ISREG(s.st_mode) or s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o400:raise RuntimeError('CONTROL_CUSTODY_REQUIRED')
    raw=p.read_bytes()
    if hashlib.sha256(raw).hexdigest()!=CONTROL_PIN:raise RuntimeError('CONTROL_PIN_REQUIRED')
    c={'__name__':'verified_cutover_definitions','__file__':str(p)};exec(compile(raw,str(p),'exec'),c)
    c['bootstrap'](REVIEW);o=c['library']();c['verify_review'](o,REVIEW)
    return c,o,raw

def qwen_identity(o):
    current=o['command'](['/usr/bin/systemctl','show','oroconnect-orobot.service','--property=ActiveState,InvocationID,MainPID','--no-pager']).decode()
    identity=dict(x.split('=',1) for x in current.splitlines() if '=' in x)
    o['require'](identity==o['read']('OROBOT-UNIT.json') and identity.get('ActiveState')=='active','EXISTING_QWEN_GENERATION_REQUIRED_NO_RESTART')

def rollback(c,o):
    o['require'](not os.path.lexists(ROOT/'OPEN-ATTEMPT.json'),'POST_OPEN_ROLLBACK_REQUIRES_NEW_RECORD_RECONCILIATION')
    correction=o['read']('WEBSITE-REWRITE-CONFIGURATION.json')['new_vhost_hashes']
    original_read=o['read'];window=original_read('WRITE-WINDOW.json');planned=original_read('SWITCH-CONFIGURATION.json')['new_vhost_hashes'];current={}
    for name,pin in o['VHOSTS'].items():
        actual=o['digest'](o['trusted'](o['vhost_path'](name)))
        o['require'](actual in (pin,window['maintenance_vhost_hashes'][name],planned[name],correction[name]),'UNKNOWN_VHOST_EDIT_PRESERVE_NO_ROLLBACK')
        current[name]=actual
    # Preserve the original plan. Present only independently checked known current
    # hashes to the original guarded pre-open rollback, including partial edits.
    def read(name):
        if name=='SWITCH-CONFIGURATION.json':return {'new_vhost_hashes':current}
        return original_read(name)
    o['read']=read;c['rollback'](o)
    print('GUARDED_PRE_OPEN_ROUTING_ROLLBACK_COMPLETE_MAINTENANCE_RETAINED_NO_DATABASE_RESTORE',flush=True)
    return 0

def main():
    if sys.argv[1:]not in ([],['--rollback-before-open']):raise RuntimeError('FIXED_CORRECTION_OR_PREOPEN_ROLLBACK_MODE_REQUIRED')
    c,o,raw=bootstrap()
    if sys.argv[1:]:return rollback(c,o)
    o['admission']();public_tree(o);qwen_identity(o)
    o['require'](o['read']('MIGRATION-CLOSURE.json').get('status')=='PASS' and o['read']('RUNTIME-RESULT.json').get('status')=='PRIVATE_RUNTIME_INSTALLED_OROBOT_NATIVE_ADMISSION_PASS','COMPLETED_MIGRATION_AND_RUNTIME_REQUIRED')
    absent=('WEBSITE-REWRITE-ATTEMPT.json','WEBSITE-REWRITE-CONFIGURATION.json','WEBSITE-REWRITE-RESULT.json','SWITCH-RESULT.json','OPEN-ATTEMPT.json','ROLLBACK-ATTEMPT.json')
    o['require'](all(not os.path.lexists(ROOT/n) for n in absent),'PRESERVE_COMPLETED_OR_CONSUMED_CORRECTION_STATE_NO_RETRY')
    o['trusted'](o['GATE']/'active',1024,mode=0o444);o['trusted'](o['GATE']/'loopback-tests',1024,mode=0o444)
    planned=o['read']('SWITCH-CONFIGURATION.json')['new_vhost_hashes'];new={};old={}
    for name,pin in OBSERVED.items():
        o['require'](planned.get(name)==pin,'EXACT_OBSERVED_SWITCH_PLAN_REQUIRED')
        old[name]=o['trusted'](o['vhost_path'](name),131072,pin)
        new[name]=public_options(old[name],(o['SOURCE']/'public').as_posix())
    tail=approved_smoke_tail(ast.parse(raw))
    o['record']('WEBSITE-REWRITE-ATTEMPT.json',{'operation':'CORRECT_IMMUTABLE_PUBLIC_REWRITE_PREREQUISITE_THEN_RECONCILE_UNFINISHED_SMOKE',
        'observed_apache_error':'AH00670','old_vhost_hashes':OBSERVED,'change':'Only public Directory Options adds SymLinksIfOwnerMatch; FollowSymLinks and Indexes remain disabled',
        'public_tree_immutable_and_symlink_free':True,'private_permissions_changed':False,'models_restarted':False,'migration_repeated':False,'automatic_retry':False})
    for name,body in old.items():o['exclusive'](ROOT/(name+'.website-before'),body)
    o['record']('WEBSITE-REWRITE-CONFIGURATION.json',{'new_vhost_hashes':{n:o['digest'](v) for n,v in new.items()},'supersedes_hashes':OBSERVED,'original_switch_plan_preserved':True})
    changed={}
    try:
        for name,body in new.items():o['atomic_vhost'](name,body,OBSERVED[name]);changed[name]=o['digest'](body)
        o['configtest']()
    except Exception:
        for name,pin in changed.items():o['atomic_vhost'](name,old[name],pin)
        raise
    o['reload_apache']();o['generations']();qwen_identity(o)
    native_https=o['https']
    route_labels={'/':'ROOT','/login':'SPA_LOGIN','/api/index.php/release/capabilities':'CAPABILITIES',
        '/api/index.php/me':'UNAUTHENTICATED_ME','/api/index.php/ocr':'KYC_DENIAL','/api/index.php/csrf-token':'CSRF_BOOTSTRAP'}
    def checked_https(route,expected):
        try:return native_https(route,expected)
        except o['Stop'] as error:
            if str(error).startswith('HTTPS_STATUS_UNCONFIRMED_'):
                raise o['Stop']('HTTP_SMOKE_'+route_labels.get(route,'FIXED_ROUTE')+'_'+str(error)) from None
            raise
    o['https']=checked_https
    # Verify the SPA deep link before committing the approved switch result.
    o['https']('/login',200)
    scope=dict(c);scope.update(o=o,new=new)
    # Only the exact incomplete anonymous HTTP smoke+SWITCH-RESULT tail runs.
    # It never calls runtime installation, migration, or the consumed switch mode.
    exec(compile(tail,'PINNED_APPROVED_HTTP_SMOKE_AND_RESULT_TAIL','exec'),scope)
    o['trusted'](o['GATE']/'active',1024,mode=0o444)
    o['record']('WEBSITE-REWRITE-RESULT.json',{'status':'OFFICIAL_WEBSITE_AND_CORE_API_SMOKE_PASS_EXTERNAL_MAINTENANCE_RETAINED',
        'website_root_http':200,'spa_login_http':200,'capabilities_http':200,'unauthenticated_me_http':401,'kyc_ocr_http':503,'csrf_bootstrap_http':200,
        'new_vhost_hashes':{n:o['digest'](v) for n,v in new.items()},'existing_qwen_generation_unchanged':True,'authenticated_genuine_generation':'NOT_YET_TESTED',
        'real_biometrics_enabled':False,'document_policy_restrictions_retained':True,'external_access_reopened':False,'automatic_retry':False})
    print('OFFICIAL_WEBSITE_API_SMOKE_PASS_MAINTENANCE_RETAINED_READY_FOR_REVIEWED_OPEN',flush=True)
    return 0

if __name__=='__main__':
    try:raise SystemExit(main())
    except Exception as e:
        code=str(e) if re.fullmatch('[A-Z0-9_]{1,180}',str(e)) else type(e).__name__
        print(json.dumps({'status':'WEBSITE_REWRITE_STOP_PRESERVE_STATE_NO_RETRY','code':code,'automatic_retry':False,'production_migration_repeated':False}),flush=True)
        raise SystemExit(1)
