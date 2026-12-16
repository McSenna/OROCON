"""Synthetic reporting tests. No systemd, SQL, HTTP, models or VPS access."""
from contextlib import ExitStack,redirect_stdout
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch
import ast,hashlib,importlib.util,io,json,os,subprocess,sys,unittest

HERE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('startup_guard',HERE/'guard.py')
g=importlib.util.module_from_spec(spec);spec.loader.exec_module(g)
STARTUP_CODES={
    'ENTRY':('ISOLATED_LINUX_REQUIRED',),
    'ARGUMENTS':('EXACT_ARGUMENTS_REQUIRED',),
    'SOURCE_INTEGRITY':('SOURCE_LOCATION_PIN_REQUIRED','SOURCE_MANIFEST_PIN_REQUIRED',
        'SOURCE_FORMAT_STOP','SOURCE_PATH_STOP','SOURCE_CUSTODY_STOP'),
    'PLATFORM_INPUT':('PLATFORM_METADATA_BOUND',),
    'NAMESPACE_AND_CUSTODY':('PRIVATE_DYNAMIC_NAMESPACE_REQUIRED','OWN_CGROUP_REQUIRED',
        'OWN_INVOCATION_REQUIRED','PRIVATE_RUNTIME_CUSTODY_REQUIRED','PRODUCTION_PATH_NOT_ISOLATED'),
    'RESOURCE_ADMISSION':('CPU_CAP_STOP','MEMORY_CAP_STOP','RESOURCE_RESERVE_STOP'),
}


class ReportingTests(unittest.TestCase):
    def failure(self,phase,code):
        stream=io.StringIO()
        argv=['guard.py','--lab-id','a'*16,'--source-pin','b'*64]
        raw=b'x'*16385 if phase=='PLATFORM_INPUT' else b'{}'
        with ExitStack()as stack:
            stack.enter_context(patch.object(g.sys,'platform','win32'if phase=='ENTRY'else'linux'))
            stack.enter_context(patch.object(g.sys,'flags',SimpleNamespace(isolated=1,no_site=1,dont_write_bytecode=1)))
            stack.enter_context(patch.object(g.sys,'argv',[]if phase=='ARGUMENTS'else argv))
            stack.enter_context(patch.object(g.sys,'stdin',SimpleNamespace(buffer=io.BytesIO(raw))))
            stack.enter_context(patch.object(g.c,'load',return_value=SimpleNamespace(runtime=lambda value:'/run/fictional-lab')))
            source=stack.enter_context(patch.object(g.c,'source_verified',side_effect=RuntimeError(code)if phase=='SOURCE_INTEGRITY'else None))
            namespace=stack.enter_context(patch.object(g.c,'guarded_own_namespace',side_effect=RuntimeError(code)if phase=='NAMESPACE_AND_CUSTODY'else None))
            resources=stack.enter_context(patch.object(g.c,'resources',side_effect=RuntimeError(code)if phase=='RESOURCE_ADMISSION'else None))
            launch=stack.enter_context(patch.object(g.subprocess,'Popen',side_effect=AssertionError('must not start a child')))
            stack.enter_context(patch.dict(os.environ,{'INVOCATION_ID':'c'*32}))
            with redirect_stdout(stream):self.assertEqual(g.entrypoint(),1)
            launch.assert_not_called()
            if phase in ('ENTRY','ARGUMENTS'):source.assert_not_called()
            if phase not in ('NAMESPACE_AND_CUSTODY','RESOURCE_ADMISSION'):namespace.assert_not_called()
            if phase!='RESOURCE_ADMISSION':resources.assert_not_called()
        line=stream.getvalue().strip()
        self.assertTrue(line.startswith('NATIVE_LINUX_GUARD_STOP '))
        record=json.loads(line.split(' ',1)[1])
        self.assertEqual(record['phase'],phase)
        self.assertEqual(record['safe_reason'],code)
        self.assertEqual(record['unit_invocation_id'],'c'*32)
        self.assertFalse(record['automatic_retry'])
        self.assertEqual(record['models_executed'],0)
        return record

    def test_all_sixteen_explicit_startup_stops_preserve_reason_without_launch(self):
        self.assertEqual(sum(map(len,STARTUP_CODES.values())),16)
        for phase,codes in STARTUP_CODES.items():
            for code in codes:
                with self.subTest(phase=phase,code=code):self.failure(phase,code)

    def test_reachable_common_startup_runtime_codes_are_all_allowlisted(self):
        tree=ast.parse((HERE/'common.py').read_text())
        found=set()
        for fn in tree.body:
            if isinstance(fn,ast.FunctionDef)and fn.name in ('source_verified','guarded_own_namespace','resources'):
                for node in ast.walk(fn):
                    if isinstance(node,ast.Raise)and isinstance(node.exc,ast.Call)and isinstance(node.exc.func,ast.Name)and node.exc.func.id=='RuntimeError':
                        found.add(ast.literal_eval(node.exc.args[0]))
        self.assertEqual(found,set().union(*(set(v)for k,v in STARTUP_CODES.items()if k in ('SOURCE_INTEGRITY','NAMESPACE_AND_CUSTODY','RESOURCE_ADMISSION'))))
        self.assertTrue(found<=g.SAFE_CODES)

    def test_runtime_monitor_codes_are_allowlisted_too(self):
        for code in ('OWNED_UNIT_STOP_REQUESTED','NATIVE_JOB_DEADLINE','HOST_SWAP_INCREASED',
            'SUSTAINED_HOST_PRESSURE','NATIVE_DRIVER_FAILED','CPU_COUNTER_STOP'):
            self.assertEqual(g.safe_reason(RuntimeError(code)),code)

    def test_unknown_uppercase_messages_are_not_accepted_as_safe_codes(self):
        secret='FICTIONAL_PASSWORD_123456'
        for error in (RuntimeError(secret),ValueError(secret),OSError(secret),RuntimeError('CPU_CAP_STOP',secret)):
            record=g.stop_record(error)
            self.assertEqual(record['safe_reason'],'UNRECOGNIZED_FAILURE_REDACTED')
            self.assertNotIn(secret,json.dumps(record))

    def test_runtime_subclass_cannot_smuggle_exception_contents(self):
        class Custom(RuntimeError):pass
        self.assertEqual(g.safe_reason(Custom('CPU_CAP_STOP')),'UNRECOGNIZED_FAILURE_REDACTED')

    def test_nonstring_exception_arguments_are_never_stringified(self):
        class Sensitive:
            def __str__(self):raise AssertionError('private content must not be read')
        self.assertEqual(g.safe_reason(RuntimeError(Sensitive())),'UNRECOGNIZED_FAILURE_REDACTED')

    def test_unrecognized_exception_class_name_is_redacted(self):
        error=type('FICTIONAL_SECRET_CLASS',(Exception,),{})('private')
        self.assertEqual(g.stop_record(error)['error_class'],'OtherError')
        self.assertNotIn('private',json.dumps(g.stop_record(error)))

    def test_valid_invocation_survives_even_when_owner_poll_misses_unit(self):
        with patch.dict(os.environ,{'INVOCATION_ID':'d'*32}):
            self.assertEqual(g.stop_record(RuntimeError('CPU_CAP_STOP'))['unit_invocation_id'],'d'*32)

    def test_missing_or_malformed_invocation_is_not_echoed(self):
        for identity in ('','c'*31,'FICTIONAL_SECRET','c'*32+'\n'):
            with patch.dict(os.environ,{'INVOCATION_ID':identity}):
                self.assertIsNone(g.stop_record(RuntimeError('OWN_INVOCATION_REQUIRED'))['unit_invocation_id'])

    def test_unknown_phase_is_not_echoed(self):
        with patch.object(g,'STARTUP_PHASE','FICTIONAL_PRIVATE_PATH'):
            self.assertEqual(g.stop_record(RuntimeError('CPU_CAP_STOP'))['phase'],'UNKNOWN_PHASE')

    def test_exact_isolated_flags_reject_wrong_platform_with_sanitized_reason(self):
        if sys.platform=='linux':self.skipTest('Windows negative platform admission')
        p=subprocess.run([sys.executable,'-I','-S','-B',str(HERE/'guard.py')],capture_output=True,text=True,timeout=15)
        self.assertEqual(p.returncode,1,p.stdout+p.stderr)
        self.assertEqual(p.stderr,'')
        record=json.loads(p.stdout.strip().split(' ',1)[1])
        self.assertEqual(record['safe_reason'],'ISOLATED_LINUX_REQUIRED')
        self.assertEqual(record['phase'],'ENTRY')

    def test_exact_flags_unsupported_exception_redacted_in_entrypoint(self):
        # Synthetic injected failure only; this does not emulate Linux isolation.
        program="""import importlib.util,json
spec=importlib.util.spec_from_file_location('reporting_guard',__import__('pathlib').Path(INPUT_PATH))
g=importlib.util.module_from_spec(spec);spec.loader.exec_module(g)
def fail():raise RuntimeError('FICTIONAL_PRIVATE_CONTENT')
g.main=fail
raise SystemExit(g.entrypoint())
""".replace('INPUT_PATH',repr(str(HERE/'guard.py')))
        p=subprocess.run([sys.executable,'-I','-S','-B','-c',program],capture_output=True,text=True,timeout=15)
        self.assertEqual(p.returncode,1,p.stdout+p.stderr)
        self.assertNotIn('FICTIONAL_PRIVATE_CONTENT',p.stdout+p.stderr)
        self.assertEqual(json.loads(p.stdout.split(' ',1)[1])['safe_reason'],'UNRECOGNIZED_FAILURE_REDACTED')

    def test_security_helpers_and_driver_are_unchanged_from_approved_bundle(self):
        root=HERE.parents[1]
        review=root/'docs/verification/vps-native-campaign-20261207-r1/ready-for-review'
        for name in ('common.py','driver.py','owner.py','campaign.py'):
            self.assertEqual((HERE/name).read_bytes(),(review/'reviewed-harness'/f'{name}.txt').read_bytes(),name)

    def test_sealed_guard_stays_at_original_hash(self):
        p=HERE.parents[1]/'docs/verification/vps-native-campaign-20261207-r1/ready-for-review/reviewed-harness/guard.py.txt'
        self.assertEqual(hashlib.sha256(p.read_bytes()).hexdigest(),'9e9a567c5f7d348bcd6e4ff91a03d9816aabd3514c3ad702bb920982bea82095')


class ProbeTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        spec=importlib.util.spec_from_file_location('startup_probe',HERE/'startup_probe.py')
        cls.p=importlib.util.module_from_spec(spec);spec.loader.exec_module(cls.p)

    def worker(self,error=None):
        c=SimpleNamespace(load=lambda name:SimpleNamespace(runtime=lambda lab:'/run/fictional-'+lab),
            source_verified=lambda pin:1180,guarded_own_namespace=lambda meta,lab:None,
            resources=lambda admission:{'admission':admission})
        if error:c.guarded_own_namespace=lambda *args:(_ for _ in ()).throw(error)
        output=io.StringIO()
        with patch.object(self.p,'common',return_value=c),patch.object(self.p.sys,'platform','linux'),\
            patch.object(self.p.sys,'flags',SimpleNamespace(isolated=1,no_site=1,dont_write_bytecode=1)),\
            patch.object(self.p.sys,'argv',['-c','--worker','--lab-id','a'*16,self.p.SOURCE_PIN]),\
            patch.object(self.p.sys,'stdin',SimpleNamespace(buffer=io.BytesIO(b'{}'))),\
            patch.object(self.p.os,'access',return_value=False),\
            patch.object(self.p.subprocess,'Popen',side_effect=AssertionError('worker must not start processes'))as launch,\
            redirect_stdout(output):
            code=self.p.worker();launch.assert_not_called()
        return code,json.loads(output.getvalue())

    def test_probe_uses_same_sixteen_startup_reason_codes(self):
        self.assertEqual(self.p.STARTUP_CODES,set().union(*map(set,STARTUP_CODES.values())))

    def test_probe_success_stops_before_database_http_or_models(self):
        code,result=self.worker()
        self.assertEqual(code,0)
        self.assertEqual(result['status'],'STARTUP_ADMISSION_PASS_NO_DATABASE_NO_HTTP')
        self.assertFalse(result['database_started']);self.assertFalse(result['http_started'])
        self.assertEqual(result['models_executed'],0)

    def test_probe_failed_namespace_reports_exact_condition_and_no_child(self):
        code,result=self.worker(RuntimeError('PRODUCTION_PATH_NOT_ISOLATED'))
        self.assertEqual(code,1)
        self.assertEqual(result['phase'],'NAMESPACE_AND_CUSTODY')
        self.assertEqual(result['safe_reason'],'PRODUCTION_PATH_NOT_ISOLATED')

    def test_probe_unknown_messages_are_redacted(self):
        code,result=self.worker(RuntimeError('FICTIONAL_PRIVATE_MESSAGE'))
        self.assertEqual(code,1)
        self.assertNotIn('FICTIONAL_PRIVATE_MESSAGE',json.dumps(result))

    def test_probe_preserves_all_resource_and_security_properties(self):
        plan=g.c.load('plan');original=plan.properties('a'*16);new=self.p.properties(plan,'a'*16)
        self.assertEqual(set(original)-set(new),{'RuntimeDirectoryPreserve=yes','RuntimeMaxSec=1800','TimeoutStopSec=120'})
        self.assertEqual(set(new)-set(original),{'RuntimeDirectoryPreserve=no','RuntimeMaxSec=30','TimeoutStopSec=10'})
        self.assertTrue({'CPUQuota=100%','CPUAffinity=0','MemoryMax=2G','MemorySwapMax=0','SendSIGKILL=no',
            'PrivateNetwork=yes','ProtectSystem=strict','ProtectHome=yes','DynamicUser=yes'}<=set(new))

    def test_probe_low_ram_creates_no_receipt_or_unit(self):
        c=SimpleNamespace(source_verified=lambda pin:1180,load=lambda name:None,memory=lambda:(3*1024**3,0),GIB=1024**3)
        with patch.object(self.p,'common',return_value=c),patch.object(self.p.sys,'platform','linux'),\
            patch.object(self.p.os,'getuid',return_value=0,create=True),\
            patch.object(self.p.socket,'gethostname',return_value='srv2145834'),\
            patch.object(self.p.sys,'flags',SimpleNamespace(isolated=1,no_site=1,dont_write_bytecode=1)),\
            patch.object(self.p.sys,'argv',['-c','--execute-startup-only']),\
            patch.object(self.p.subprocess,'Popen')as launch,patch.object(Path,'mkdir')as mkdir:
            with self.assertRaisesRegex(RuntimeError,'FOUR_GIB_REQUIRED'):self.p.controller()
            launch.assert_not_called();mkdir.assert_not_called()

    def test_probe_exact_flags_wrong_host_starts_nothing(self):
        if sys.platform=='linux':self.skipTest('Windows negative platform admission')
        p=subprocess.run([sys.executable,'-I','-S','-B',str(HERE/'startup_probe.py'),'--execute-startup-only'],capture_output=True,text=True,timeout=15)
        self.assertEqual(p.returncode,1,p.stdout+p.stderr)
        self.assertEqual(json.loads(p.stdout)['safe_reason'],'AUTHORIZED_ROOT_HOST_REQUIRED')

    def test_probe_pins_original_common_and_never_starts_application_commands(self):
        self.assertEqual(self.p.COMMON_PIN,hashlib.sha256((HERE/'common.py').read_bytes()).hexdigest())
        source=(HERE/'startup_probe.py').read_text()
        self.assertNotIn('mariadb-admin',source)
        self.assertNotIn('mariadb-install-db',source)
        self.assertNotIn('driver.py',source)
        self.assertNotIn("'--execute'",source)
        self.assertNotIn('.kill(',source)
        self.assertNotIn('shell=True',source)


if __name__=='__main__':unittest.main(verbosity=2)
