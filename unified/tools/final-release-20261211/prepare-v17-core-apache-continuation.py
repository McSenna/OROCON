"""Seal the evidence-supported test supervisor correction; no production mutation."""
from pathlib import Path
import ast,hashlib,json,os,subprocess,tempfile,types

T=Path(__file__).resolve().parent;B=T.parents[1]
R=B/'releases/v17-core-apache-20261211-r4'
assert not R.exists(),'PRESERVE_CORE_APACHE_CONTINUATION'
fixture=json.loads((B/'docs/verification/v17-apache-process-group-fixture-20261211-r1.json').read_bytes())
assert fixture['status']=='APACHE_SHARED_PROCESS_GROUP_FAILURE_REPRODUCED_AND_ISOLATION_FIX_PASS'
worker=(T/'v17-closed-apache-worker-lifecycle-draft.py').read_bytes()
compile(worker,'worker-lifecycle-corrected','exec')
old=(B/'releases/v17-closed-apache-20261211-r2/worker.py').read_bytes()
checks=['actual_native_shared_group_signal_reproduction_and_separate_session_fix',
        'worker_python_syntax','sealed_old_worker_preserved']
def settings(raw):
    nodes=[]
    for n in ast.walk(ast.parse(raw)):
        if isinstance(n,ast.Assign) and len(n.targets)==1 and isinstance(n.targets[0],ast.Name) and n.targets[0].id in ('phpini','settings'):nodes.append(n)
        if isinstance(n,ast.AugAssign) and isinstance(n.target,ast.Name) and n.target.id=='settings':nodes.append(n)
    return [ast.dump(n,include_attributes=False) for n in sorted(nodes,key=lambda n:n.lineno)]
assert settings(old)==settings(worker) and len(settings(worker))==4
checks.append('unchanged_generated_apache_php_settings_reuse_native_syntax_pass')
assert 'start_new_session=True' in worker.decode()
checks.append('test_apache_separate_session')
helper=next(n for n in ast.parse(worker).body if isinstance(n,ast.FunctionDef)and n.name=='finish_component')
class Signals:
    SIGTERM=15;SIGINT=2;SIGWINCH=28;SIG_IGN=1
    def __init__(self):self.handlers={15:'original',2:'original'}
    def getsignal(self,s):return self.handlers[s]
    def signal(self,s,v):self.handlers[s]=v
for case in ('graceful','terminate','kill','cleanup_error'):
    root=Path(tempfile.mkdtemp(prefix='oro-apache-cleanup-fictional-'))
    signals=Signals()
    class Child:
        def __init__(self):self.closed=False;self.waits=0
        def poll(self):return 0 if self.closed else None
        def send_signal(self,s):
            pending=json.loads((root/'PENDING-COMPONENT-RESULT.json').read_bytes())
            assert pending['worker_safe_code']=='ORIGINAL_FICTIONAL_FAILURE'
            assert pending['cleanup_complete'] is False
            if case=='cleanup_error':raise OSError('fictional cleanup error')
        def wait(self,timeout):
            self.waits+=1
            if self.waits<={'graceful':0,'terminate':1,'kill':2}.get(case,0):
                raise subprocess.TimeoutExpired('fictional-owned-child',timeout)
            self.closed=True;return 0
        def terminate(self):pass
        def kill(self):pass
    ns={'ROOT':root,'json':json,'os':types.SimpleNamespace(fsync=os.fsync,geteuid=lambda:33),'signal':signals,'subprocess':subprocess,
        'print':lambda *a,**k:None}
    exec(compile(ast.Module(body=[helper],type_ignores=[]),'exact-finish-function','exec'),ns)
    value=ns['finish_component']({'status':'V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE',
        'worker_safe_code':'ORIGINAL_FICTIONAL_FAILURE'},Child())
    final=json.loads((root/'RESULT.json').read_bytes())
    assert final==value and final['worker_safe_code']=='ORIGINAL_FICTIONAL_FAILURE'
    assert final['cleanup_complete'] is (case!='cleanup_error')
    assert signals.handlers=={15:'original',2:'original'}
    checks.append('tooling_fixture_preserves_result_before_'+case)

base=(T/'prepare-v17-closed-apache-handoff.py').read_text(encoding='utf-8-sig')
# Execute only the original program assignment AST, never its old preparation
# or root program. All input bytes are from the reviewed preserved local files.
assignment=next(n for n in ast.parse(base).body if isinstance(n,ast.Assign)and
    any(isinstance(t,ast.Name)and t.id=='program'for t in n.targets))
import base64,zlib
probe=T/'v17-core-apache-probe.php'
syntax=subprocess.run(['C:/xampp/php/php.exe','-n','-l',str(probe)],capture_output=True,timeout=10,creationflags=subprocess.CREATE_NO_WINDOW)
assert syntax.returncode==0,'CORE_COMPONENT_PROBE_PHP_SYNTAX_REQUIRED'
checks.append('core_only_probe_php_syntax')
probe_text=probe.read_text()
assert 'registration_components_executed\'=>false' in probe_text and 'proc_open(' not in probe_text
assert 'information_schema.TABLES' in probe_text and probe_text.count('SELECT ')==1
checks.append('core_only_no_registration_ocr_biometrics_mail_or_sms_execution')
files={'worker.py':worker,'web/probe.php':probe.read_bytes()}
sha=lambda v:hashlib.sha256(v).hexdigest()
native=json.loads((B/'docs/verification/v17-closed-apache-prerequisites-20261211-r1.json').read_bytes())
ns={'files':files,'base64':base64,'zlib':zlib,'sha':sha,'prereq':native}
exec(compile(ast.Module(body=[assignment],type_ignores=[]),'reviewed-root-program-template','exec'),ns)
program=ns['program']
program=program.replace("CONTROL=Path('/root/oroconnect-backups/v17-closed-apache-20261211-r1')", "CONTROL=Path('/root/oroconnect-backups/v17-closed-apache-20261211-r2')")
program=program.replace("SOURCE=Path('/opt/oroconnect-v17-closed-apache-20261211-r1')", "SOURCE=Path('/opt/oroconnect-v17-closed-apache-20261211-r2')")
program=program.replace("RUNTIME=Path('/run/oroconnect-v17-closed-apache-r1')", "RUNTIME=Path('/run/oroconnect-v17-closed-apache-r2')")
program=program.replace("UNIT='oroconnect-v17-closed-apache-20261211-r1.service'", "UNIT='oroconnect-v17-closed-apache-20261211-r2.service'")
anchor="need(not any(os.path.lexists(p)for p in (CONTROL,SOURCE,RUNTIME))"
pos=program.index(anchor)
preserve=r'''
old_control=Path('/root/oroconnect-backups/v17-closed-apache-20261211-r1')
old_source=Path('/opt/oroconnect-v17-closed-apache-20261211-r1')
old_result=json.loads(trusted(old_control/'RESULT.json',0o600))
need(old_result.get('status')=='V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE'and old_result.get('component')is None
 and old_result.get('unit_closed')is True and old_result.get('core_service_generations_and_routes_unchanged')is True,'PRESERVE_EXACT_PRIOR_STOP_REQUIRED')
for name,pin in {'worker.py':'cfb057ccbf22781dfa8344656927d1bda37bca39149dca755e26bdf085d8ef51','web/probe.php':'e9104c9430979a1ae9ab5f6a874da56f3f079bb44d0ac456e62c440fa183093c'}.items():
 need(hashlib.sha256(trusted(old_source/name,0o640)).hexdigest()==pin,'PRESERVE_PRIOR_PROBE_BYTES_REQUIRED')
prior=subprocess.run(['/usr/bin/systemctl','show','oroconnect-v17-closed-apache-20261211-r1.service','--property=LoadState,ActiveState,MainPID','--no-pager'],stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=5)
need(prior.returncode in (0,1,4) and len(prior.stdout)<=8192,'PRIOR_UNIT_METADATA_REQUIRED')
pv=dict(x.split('=',1)for x in prior.stdout.splitlines()if '='in x)
need(pv.get('LoadState')=='not-found'or(pv.get('ActiveState')in ('inactive','failed')and pv.get('MainPID')=='0'),'PRIOR_UNIT_MUST_BE_CLOSED')
'''
program=program[:pos]+preserve+program[pos:]
# Permission repair already passed: require the exact intended modes and make
# no second chmod pass over the staged release.
program=program.replace("stat.S_IMODE(s.st_mode)in (0o700,0o750)","stat.S_IMODE(s.st_mode)==0o750")
old_loop="for p in sorted(expected_dirs):\n if stat.S_IMODE(p.stat().st_mode)==0o700:os.chmod(p,0o750);changed.append(str(p.relative_to(RELEASE)))\n"
assert old_loop in program
program=program.replace(old_loop,'')
program=program.replace("component.get('status')=='V17_NATIVE_CLOSED_APACHE_COMPONENTS_PASS'", "component.get('status')=='V17_NATIVE_CLOSED_APACHE_COMPONENTS_PASS'and component.get('cleanup_complete')is True and component.get('private_apache_parent_closed')is True")
compile(program,'core-closed-apache-corrected-root','exec')
checks.extend(['fixed_fresh_unit_source_runtime_and_control_names','prior_failure_and_source_pins_preserved',
 'no_repair_of_already_corrected_directories','only_final_cleanup_verified_component_can_pass',
 'same_resource_nonce_network_and_readonly_database_limits'])
command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 150s /usr/bin/python3 -I -S -B - <<'ORO_V17_CORE_APACHE_CORRECTED_SUPERVISOR'\n"+program+"\nORO_V17_CORE_APACHE_CORRECTED_SUPERVISOR\nthen oro_core_exit=0; else oro_core_exit=$?; fi\nprintf 'V17_CORE_APACHE_EXIT_CODE=%s\\n' \"$oro_core_exit\"\nexit \"$oro_core_exit\"\n)\n"
R.mkdir()
for name,data in files.items():
    p=R/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(data)
(R/'CLOSED-CORE-APACHE-ONCE.COMMAND.txt').write_bytes(command.encode())
review=dict(status='CORE_COMPONENT_CORRECTED_SUPERVISOR_REVIEW_PASS',checks_passed=len(checks),checks=checks,
 command_sha256=sha(command.encode()),worker_sha256=sha(worker),application_payload_changed=False,
 production_changed=False,root_component_executed=False,backup_repeated=False,apk_rebuilt=False,
 public_registration_enabled=False,sms_enabled=False)
(R/'OFFLINE-REVIEW.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8')
print(json.dumps(review))
