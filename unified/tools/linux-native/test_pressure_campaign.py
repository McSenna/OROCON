"""R7 derived-source and safe HTTP failure regressions. No services or SQL."""
from pathlib import Path
import ast,hashlib,importlib.util,json,subprocess,sys,tarfile,unittest
import io,stat,types
from unittest.mock import Mock

ROOT=Path(__file__).resolve().parents[2]
REVIEW=ROOT/'docs/verification/linux-native-pressure-evidence-20261208-r7'
SOURCE=REVIEW/'source'
def module(name,path):
    spec=importlib.util.spec_from_file_location(name,path);value=importlib.util.module_from_spec(spec);spec.loader.exec_module(value);return value
plan=module('r5_plan',SOURCE/'tools/native_linux_plan.py')
old=module('r4_plan',ROOT/'docs/verification/linux-native-cli-context-fix-20261207-r6/source/tools/native_linux_plan.py')
scenario=module('r5_scenario',SOURCE/'tools/registration_http_scenario.py')

class CampaignTests(unittest.TestCase):
    def test_all_source_bytes_and_backend_preservation(self):
        before={name:pin for pin,name in(row.split('  ',1)for row in(REVIEW/'BASE-LINUX-SHA256SUMS.txt').read_text().splitlines())}
        rows=[row.split('  ',1)for row in(REVIEW/'LINUX-SHA256SUMS.txt').read_text().splitlines()]
        changes=[]
        for pin,name in rows:
            self.assertEqual(hashlib.sha256((SOURCE/name).read_bytes()).hexdigest(),pin)
            if before.get(name)!=pin:changes.append(name)
        self.assertEqual(len(rows),1181);self.assertEqual(len(changes),4)
        self.assertFalse(any(name.startswith('backend/')for name in changes))

    def test_hard_resource_security_and_runtime_custody_guards_preserved(self):
        keep=lambda props:[v for v in props if not v.startswith(('WorkingDirectory=','RuntimeDirectory='))]
        self.assertEqual(keep(old.properties('a'*16)),keep(plan.properties('a'*16)))
        for key in ('MIN_AVAILABLE','RESERVE','MEMORY_MAX','TESTING_SECONDS','CLEANUP_SECONDS','RUNTIME_SECONDS'):
            self.assertEqual(getattr(old,key),getattr(plan,key))
        self.assertIn('/run/private/',plan.runtime('a'*16));self.assertLessEqual(len(plan.UNIT.removesuffix('.service')),31)
        self.assertIn('RuntimeDirectoryPreserve=yes',plan.properties('a'*16))

    def test_shared_php_contract_is_packaged_and_explicit_ctype_loaded(self):
        self.assertTrue((SOURCE/'tools/php_runtime_requirements.py').is_file())
        flags=plan.php_flags('/usr/lib/php/20230831',['mysqlnd','pdo','pdo_mysql','ctype','xmlwriter'],'a'*16)
        self.assertIn('extension=/usr/lib/php/20230831/ctype.so',flags)
        self.assertIn('extension=/usr/lib/php/20230831/xmlwriter.so',flags)
        self.assertIn('allow_url_fopen=0',flags)
        self.assertIn('disable_functions=mail,fsockopen,pfsockopen,stream_socket_client',flags)

    def test_archive_has_only_reviewed_patch_and_manifest(self):
        inventory=json.loads((REVIEW/'INVENTORY.json').read_text())
        with tarfile.open(REVIEW/'PRESSURE-EVIDENCE.tar')as tar:
            self.assertEqual(set(tar.getnames()),set(inventory['changed_files'])|{'LINUX-SHA256SUMS.txt'})
            self.assertTrue(all(m.isfile()for m in tar.getmembers()))

    def failure(self,body,status=503):
        scenario.CHECKS=[];scenario.LAST_HTTP_FAILURE.clear()
        client=object.__new__(scenario.Client);client.call=lambda *args:(status,body,{})
        with self.assertRaises(RuntimeError):client.post('register/intake',{'password':'DO_NOT_LOG'},201)
        return scenario.LAST_HTTP_FAILURE.copy()

    def test_actual_http_status_and_known_safe_code_retained(self):
        value=self.failure({'data':{'code':'INTAKE_WRITE_CONFLICT','password':'DO_NOT_LOG','email':'PRIVATE'}},409)
        self.assertEqual(value['actual_status'],409);self.assertEqual(value['expected_status'],201)
        self.assertEqual(value['safe_code'],'INTAKE_WRITE_CONFLICT')
        self.assertNotIn('DO_NOT_LOG',json.dumps(value));self.assertNotIn('PRIVATE',json.dumps(value))

    def test_otp_or_arbitrary_text_not_reflected_as_error_code(self):
        for code in ('123456','PRIVATE_EMAIL','../../path','resident@example.invalid'):
            self.assertIsNone(self.failure({'data':{'code':code}})['safe_code'])

    def test_non_json_body_is_never_copied_into_receipt(self):
        value=self.failure(b'PRIVATE BODY')
        self.assertEqual(value['response_kind'],'non_json');self.assertNotIn('PRIVATE',json.dumps(value))

    def test_successful_http_return_unchanged(self):
        client=object.__new__(scenario.Client);body={'success':True,'data':{'intake_id':'a'*32}}
        client.call=lambda *args:(201,body,{})
        self.assertIs(client.post('register/intake',{},201),body)

    def test_driver_retains_primary_failure_and_only_checks_closed_children(self):
        text=(SOURCE/'tools/linux-native/driver.py').read_text()
        self.assertIn("report.update(failure_status=report['status'],failed_step=report.get('last_started_step'))",text)
        self.assertIn("report['http_failure']=scenario.LAST_HTTP_FAILURE",text)
        self.assertLess(text.index('if absent:\n'),text.index('closed_port_check(port,bind_private)'))
        self.assertIn("if not proof['closed']:report['status']='STOP_LISTENER_UNCONFIRMED'",text)

    def test_changed_python_syntax(self):
        inventory=json.loads((REVIEW/'INVENTORY.json').read_text())
        for name in inventory['changed_files']:
            if name.endswith('.py'):ast.parse((SOURCE/name).read_text(),filename=name)

    def test_exact_isolated_entrypoints_deny_windows_before_any_service(self):
        if sys.platform=='linux':self.skipTest('Windows negative admission only')
        for name in ('owner','guard','driver'):
            run=subprocess.run([sys.executable,'-I','-S','-B',str(SOURCE/('tools/linux-native/'+name+'.py'))],capture_output=True,text=True,timeout=15)
            self.assertEqual(run.returncode,1,run.stdout+run.stderr)
            self.assertNotIn('PASS',run.stdout)

class MarkerTests(unittest.TestCase):
    """POSIX calls are mocked on Windows. Actual Linux custody remains native acceptance."""
    def setUp(self):
        self.ns={};exec((ROOT/'tools/linux-native/storage_marker.py').read_text(),self.ns)
        self.protection=self.ns['PROTECTION'];self.events=[];self.data=b''
        def snapshot(mode,ino=1,size=0,uid=64858,gid=64858,links=1):
            return types.SimpleNamespace(st_dev=9,st_ino=ino,st_uid=uid,st_gid=gid,st_mode=mode,st_size=size,st_nlink=links)
        self.snapshot=snapshot
        self.directory=Mock();self.directory.resolve.return_value=self.directory
        self.before=snapshot(stat.S_IFDIR|0o700);self.created=snapshot(stat.S_IFREG|0o600,ino=2)
        self.after=snapshot(stat.S_IFREG|0o600,ino=2,size=len(self.protection))
        self.directory.lstat.return_value=self.before
        self.lab=Mock();self.lab.__truediv__=Mock(return_value=self.directory)
        self.ns['Path']=lambda _:self.lab
        self.os=types.SimpleNamespace(O_RDONLY=0,O_DIRECTORY=65536,O_NOFOLLOW=131072,O_CLOEXEC=524288,O_WRONLY=1,O_CREAT=64,O_EXCL=128)
        self.os.getuid=lambda:64858;self.os.getgid=lambda:64858
        self.os.open=Mock(side_effect=[71,72]);self.os.close=Mock()
        self.os.fstat=Mock(side_effect=[self.before,self.created,self.after])
        self.os.stat=Mock(return_value=self.after)
        self.os.fsync=Mock(side_effect=lambda fd:self.events.append(('fsync',fd)))
        owner=self
        class Stream(io.BytesIO):
            def fileno(self):return 72
            def write(self,body):owner.events.append(('write',body));return super().write(body)
            def flush(self):owner.events.append(('flush',72));return super().flush()
            def close(self):
                if not self.closed:owner.data=self.getvalue()
                super().close()
        self.stream=Stream();self.os.fdopen=Mock(return_value=self.stream)
        self.ns['os']=self.os

    def run_marker(self):return self.ns['initialize_storage_marker']('unused')

    def test_fixed_deny_content_and_durable_mode_0600_exclusive_creation(self):
        result=self.run_marker()
        self.assertEqual(self.data,b'Require all denied\nOptions -Indexes -ExecCGI\n')
        self.assertEqual(self.os.open.call_args_list[1].args,('.htaccess',1|64|128|131072|524288,0o600))
        self.assertEqual(self.os.open.call_args_list[1].kwargs,{'dir_fd':71})
        self.os.stat.assert_called_once_with('.htaccess',dir_fd=71,follow_symlinks=False)
        self.assertLess(self.events.index(('flush',72)),self.events.index(('fsync',72)))
        self.assertLess(self.events.index(('fsync',72)),self.events.index(('fsync',71)))
        self.assertEqual(result['sha256'],hashlib.sha256(self.protection).hexdigest())
        self.assertFalse(result['existing_state_rewritten']);self.os.close.assert_called_once_with(71)

    def test_existing_file_and_symlink_are_not_overwritten(self):
        self.os.open.side_effect=[71,FileExistsError('not logged')]
        with self.assertRaises(FileExistsError):self.run_marker()
        self.os.fdopen.assert_not_called();self.os.close.assert_called_once_with(71)
        self.assertFalse(hasattr(self.os,'unlink'));self.assertFalse(hasattr(self.os,'chmod'))

    def test_wrong_directory_owner_mode_and_alias_are_denied_before_creation(self):
        for mode,uid,gid in [(stat.S_IFDIR|0o755,64858,64858),(stat.S_IFDIR|0o700,0,64858),(stat.S_IFDIR|0o700,64858,0),(stat.S_IFLNK|0o777,64858,64858)]:
            self.directory.lstat.return_value=self.snapshot(mode,uid=uid,gid=gid)
            with self.assertRaisesRegex(RuntimeError,'STORAGE_DIRECTORY_CUSTODY_STOP'):self.run_marker()
        self.directory.lstat.return_value=self.before;self.directory.resolve.return_value=object()
        with self.assertRaisesRegex(RuntimeError,'STORAGE_DIRECTORY_CUSTODY_STOP'):self.run_marker()
        self.os.open.assert_not_called()

    def test_directory_replacement_after_open_is_denied(self):
        self.os.fstat.side_effect=[self.snapshot(stat.S_IFDIR|0o700,ino=999)]
        with self.assertRaisesRegex(RuntimeError,'STORAGE_DIRECTORY_CHANGED_STOP'):self.run_marker()
        self.assertEqual(self.os.open.call_count,1);self.os.fdopen.assert_not_called()

    def test_marker_owner_mode_type_links_and_nonempty_file_are_denied(self):
        for item in [self.snapshot(stat.S_IFREG|0o644),self.snapshot(stat.S_IFREG|0o600,uid=0),self.snapshot(stat.S_IFREG|0o600,gid=0),self.snapshot(stat.S_IFLNK|0o600),self.snapshot(stat.S_IFREG|0o600,links=2),self.snapshot(stat.S_IFREG|0o600,size=1)]:
            self.setUp();self.os.fstat.side_effect=[self.before,item]
            with self.assertRaisesRegex(RuntimeError,'STORAGE_MARKER_CUSTODY_STOP'):self.run_marker()
            self.assertEqual(self.data,b'')

    def test_marker_replacement_after_write_is_denied(self):
        self.os.stat.return_value=self.snapshot(stat.S_IFREG|0o600,ino=999,size=len(self.protection))
        with self.assertRaisesRegex(RuntimeError,'STORAGE_MARKER_CHANGED_STOP'):self.run_marker()

    def test_short_write_and_fsync_failure_preserve_partial_state(self):
        self.stream.write=Mock(return_value=1)
        with self.assertRaisesRegex(RuntimeError,'STORAGE_MARKER_WRITE_STOP'):self.run_marker()
        self.os.fsync.assert_not_called()
        self.setUp();self.os.fsync.side_effect=OSError('synthetic sync error')
        with self.assertRaises(OSError):self.run_marker()
        self.assertEqual(self.data,self.protection);self.os.close.assert_called_once_with(71)

    def test_exact_helper_is_embedded_before_any_database_or_service(self):
        text=(SOURCE/'tools/linux-native/driver.py').read_text()
        self.assertIn((ROOT/'tools/linux-native/storage_marker.py').read_text(),text)
        self.assertLess(text.index('storage_setup=initialize_storage_marker(lab)'),text.index("command(plan.initialize("))
        self.assertLess(text.index('storage_setup=initialize_storage_marker(lab)'),text.index("c.exclusive(lab/'ATTEMPT.json'"))

class HttpCallTests(unittest.TestCase):
    def setUp(self):
        scenario.CHECKS=[];scenario.LAST_HTTP_FAILURE.clear();scenario.LAST_HTTP_RESPONSE.clear();scenario.DEADLINE=None
        self.client=object.__new__(scenario.Client);self.client.token='SYNTHETIC-CSRF'

    def response(self,body,status=201,kind='application/json',error=False):
        class Response(io.BytesIO):
            headers={'Content-Type':kind,'Set-Cookie':'PRIVATE_COOKIE_NOT_LOGGED'}
        value=Response(body);value.status=status
        self.open=Mock()
        if error:self.open.open.side_effect=scenario.urllib.error.HTTPError('http://127.0.0.1',status,'synthetic',value.headers,value)
        else:self.open.open.return_value=value
        self.client.open=self.open
        return value

    def test_actual_multipart_failure_is_recorded_without_post_wrapper(self):
        self.response(b'{"success":false,"data":{"code":"INTAKE_STORAGE_UNAVAILABLE","email":"DO_NOT_LOG"}}',503,error=True)
        result=self.client.call('register/intake/evidence',raw=b'SYNTHETIC_IMAGE',content_type='multipart/form-data; boundary=x')
        self.assertEqual(result[0],503);meta=scenario.LAST_HTTP_FAILURE
        self.assertEqual(meta['actual_status'],503);self.assertEqual(meta['safe_code'],'INTAKE_STORAGE_UNAVAILABLE')
        self.assertEqual(meta['route'],'register/intake/evidence');self.assertNotIn('DO_NOT_LOG',json.dumps(meta))
        request=self.open.open.call_args.args[0]
        self.assertEqual(request.data,b'SYNTHETIC_IMAGE');self.assertEqual(request.get_header('X-csrf-token'),'SYNTHETIC-CSRF')
        self.assertEqual(request.get_header('Content-type'),'multipart/form-data; boundary=x')
        self.assertEqual(request.get_header('Origin'),'http://127.0.0.1:33939');self.assertEqual(request.get_method(),'POST')

    def test_non_json_and_invalid_json_are_saved_without_sensitive_body(self):
        self.response(b'PRIVATE_BODY',500,'text/html')
        self.client.call('register/intake/evidence',raw=b'PRIVATE_IMAGE')
        self.assertEqual(scenario.LAST_HTTP_FAILURE['response_kind'],'non_json')
        self.assertNotIn('PRIVATE',json.dumps(scenario.LAST_HTTP_FAILURE))
        self.response(b'PRIVATE_BAD_JSON',500)
        with self.assertRaisesRegex(RuntimeError,'HTTP_RESPONSE_JSON_STOP'):self.client.call('register/intake/evidence',raw=b'x')
        self.assertEqual(scenario.LAST_HTTP_FAILURE['response_kind'],'invalid_json')

    def test_oversized_response_remains_bounded_and_safe(self):
        self.response(b'x'*131073)
        with self.assertRaisesRegex(RuntimeError,'HTTP_RESPONSE_BOUND_STOP'):self.client.call('register/intake/evidence',raw=b'x')
        self.assertEqual(scenario.LAST_HTTP_FAILURE['response_kind'],'oversized')

    def test_success_false_with_http_201_has_safe_evidence(self):
        self.response(b'{"success":false,"data":{}}')
        self.client.call('register/intake/evidence',raw=b'x')
        self.assertFalse(scenario.LAST_HTTP_FAILURE['success']);self.assertEqual(scenario.LAST_HTTP_FAILURE['actual_status'],201)

    def test_success_keeps_value_and_last_response_and_hides_queries(self):
        self.response(b'{"success":true,"data":{"example":"synthetic"}}')
        status,value,headers=self.client.call('register/intake/review?intake_id=PRIVATE')
        self.assertEqual(status,201);self.assertEqual(value['data']['example'],'synthetic')
        self.assertEqual(scenario.LAST_HTTP_RESPONSE['route'],'register/intake/review')
        self.assertEqual(scenario.LAST_HTTP_FAILURE,{})
        self.assertNotIn('PRIVATE',json.dumps(scenario.LAST_HTTP_RESPONSE))

    def test_driver_always_saves_last_response_even_after_assertion(self):
        text=(SOURCE/'tools/linux-native/driver.py').read_text()
        self.assertIn("report['last_http_response']=scenario.LAST_HTTP_RESPONSE",text)
        self.assertIn("response_metadata(path,r.status,parsed,'json')",(SOURCE/'tools/registration_http_scenario.py').read_text())

class CliDiagnosticTests(unittest.TestCase):
    def setUp(self):
        self.ns={};exec((ROOT/'tools/linux-native/cli_diagnostic.py').read_text(),self.ns)
    def call(self,body):return self.ns['safe_cli_failure'](body,'php-'+('a'*12),1)
    def test_safe_cli_phase_class_and_sqlstate_preserved_without_body(self):
        body=json.dumps({'status':'STOP_PRESERVE_STATE','safe_error':'NATIVE_OPERATION_UNCONFIRMED','safe_phase':'KYC_OWNED_COMPONENTS','error_class':'PDOException','sqlstate':'42S22','password':'DO_NOT_LOG','email':'DO_NOT_LOG','message':'PRIVATE SQL PARAMETERS'}).encode()
        result=self.call(body)
        self.assertEqual(result['safe_phase'],'KYC_OWNED_COMPONENTS');self.assertEqual(result['error_class'],'PDOException');self.assertEqual(result['sqlstate'],'42S22')
        self.assertNotIn('DO_NOT_LOG',json.dumps(result));self.assertNotIn('PRIVATE',json.dumps(result))
    def test_untrusted_codes_phases_classes_and_sqlstate_not_reflected(self):
        result=self.call(json.dumps({'status':'STOP_PRESERVE_STATE','safe_error':'KYC_STORAGE_UNCONFIRMED','safe_phase':'PRIVATE','error_class':'PRIVATE','sqlstate':'PRIVATE'}).encode())
        self.assertEqual(result['safe_error'],'KYC_STORAGE_UNCONFIRMED');self.assertNotIn('PRIVATE',json.dumps(result))
        for code in ('123456','resident@example.invalid','PRIVATE'):
            result=self.call(json.dumps({'status':'STOP_PRESERVE_STATE','safe_error':code}).encode());self.assertIsNone(result['safe_error'])
    def test_invalid_utf8_non_json_and_oversized_cli_logs_stay_redacted(self):
        for body in (b'PRIVATE LOG',b'\xff\xfe',b'x'*8193,b'[]',b'{"status":"PASS"}'):
            result=self.call(body);self.assertEqual(result['response_kind'],'unrecognized');self.assertIsNone(result['safe_error']);self.assertNotIn('PRIVATE',json.dumps(result))
    def test_wrong_step_and_success_exit_cannot_be_recorded_as_failed_worker(self):
        for label,code in [('PRIVATE',1),('php-'+('a'*12),0),('php-'+('a'*12),True)]:
            with self.assertRaises(RuntimeError):self.ns['safe_cli_failure'](b'{}',label,code)
    def test_nonzero_cli_safe_result_retained_before_driver_raises(self):
        source=(SOURCE/'tools/linux-native/driver.py').read_text()
        self.assertIn((ROOT/'tools/linux-native/cli_diagnostic.py').read_text(),source)
        start=source.index('        code=wait(p,seconds)')
        self.assertLess(source.index("report['cli_failure']=",start),source.index("raise RuntimeError('NATIVE_COMMAND_FAILED')",start))
    def test_http_scenario_and_backend_bytes_remain_identical_to_r5(self):
        old=ROOT/'docs/verification/linux-native-storage-fix-20261207-r5/source'
        self.assertEqual((SOURCE/'tools/registration_http_scenario.py').read_bytes(),(old/'tools/registration_http_scenario.py').read_bytes())
        inventory=json.loads((REVIEW/'INVENTORY.json').read_text());self.assertEqual(inventory['backend_files_changed'],0)

class PressureEvidenceTests(unittest.TestCase):
    def setUp(self):
        self.g=module('r7_guard_test',SOURCE/'tools/linux-native/guard.py')
        source=ast.parse((SOURCE/'tools/linux-native/common.py').read_text());self.hot_ns={}
        exec(compile(ast.Module(body=[n for n in source.body if isinstance(n,ast.FunctionDef)and n.name=='hot'],type_ignores=[]),'hot','exec'),self.hot_ns)
    def test_observer_embedded_and_resource_decision_function_unchanged(self):
        self.assertIn((ROOT/'tools/linux-native/pressure_evidence.py').read_text(),(SOURCE/'tools/linux-native/guard.py').read_text())
        prior=ROOT/'docs/verification/linux-native-cli-context-fix-20261207-r6/source'
        before=ast.parse((prior/'tools/linux-native/common.py').read_text());after=ast.parse((SOURCE/'tools/linux-native/common.py').read_text())
        for name in ('hot','resources'):
            node=lambda tree:next(n for n in tree.body if isinstance(n,ast.FunctionDef)and n.name==name)
            self.assertEqual(ast.dump(node(before)),ast.dump(node(after)))
        for name in ('tools/registration-native.php','tools/linux-native/driver.py','tools/registration_http_scenario.py'):
            self.assertEqual((SOURCE/name).read_bytes(),(prior/name).read_bytes())
    def test_metrics_boundaries_and_zero_counter_delta(self):
        snapshot=self.g.pressure_snapshot;resources={'available':7*1024**3,'host_swap':0}
        for delta,key,percent in [([80,0,0,20,0,0,0,0],'busy_percent',80),([0,0,0,90,10,0,0,0],'iowait_percent',10),([0,0,0,90,0,0,0,10],'steal_percent',10)]:
            view=snapshot([0]*8,delta,2.1,True,1,resources);self.assertEqual(view[key],percent);self.assertTrue(view['hot'])
        view=snapshot([0]*8,[0]*8,0,False,0,resources);self.assertEqual(view['busy_percent'],0);self.assertFalse(view['hot'])
        self.assertEqual(self.g.PRESSURE_SAMPLE_LIMIT,768)
    def test_invalid_counters_or_elapsed_time_fail_closed(self):
        snapshot=self.g.pressure_snapshot;resources={'available':7*1024**3,'host_swap':0}
        for before,after,elapsed in [([1]*8,[0]*8,1),([0]*7,[0]*8,1),([0]*8,[True]*8,1),([0]*8,[0]*8,float('nan')),([0]*8,[0]*8,-1)]:
            with self.assertRaises(RuntimeError):snapshot(before,after,elapsed,False,0,resources)
    def simulate(self,kinds,success=False):
        g=self.g;clock=types.SimpleNamespace(now=0.0);handlers={};printed=[]
        def sleep(seconds):clock.now+=seconds
        g.time=types.SimpleNamespace(monotonic=lambda:clock.now,sleep=sleep)
        g.signal=types.SimpleNamespace(SIGTERM=15,SIGINT=2,SIGUSR1=10,signal=lambda number,handler:handlers.update({number:handler}))
        g.sys=types.SimpleNamespace(platform='linux',flags=sys.flags,argv=['guard','--lab-id','a'*16,'--source-pin','b'*64],stdin=types.SimpleNamespace(buffer=io.BytesIO(b'{}')))
        g.os=types.SimpleNamespace(environ={'INVOCATION_ID':'c'*32})
        state={'cpu':[0]*8,'samples':0};resources={'available':7*1024**3,'host_swap':0,'memory_peak':100,'events':{},'cpu':[0]*8}
        def read_resources(admission=False):
            if not admission and state['samples']<len(kinds):
                delta={'busy':[80,0,0,20,0,0,0,0],'wait':[0,0,0,90,10,0,0,0],'steal':[0,0,0,90,0,0,0,10],'quiet':[0,0,0,100,0,0,0,0]}[kinds[state['samples']]]
                state['cpu']=[a+b for a,b in zip(state['cpu'],delta)];state['samples']+=1
            return resources|{'cpu':state['cpu'].copy()}
        class Child:
            pid=321;returncode=None;stdin=io.BytesIO();terminated=False
            def poll(self):
                if success and state['samples']>=len(kinds):self.returncode=0
                return self.returncode
            def terminate(self):self.terminated=True;self.returncode=1
            def wait(self,timeout=None):return self.returncode
        child=Child();popen=Mock(return_value=child);g.subprocess=types.SimpleNamespace(Popen=popen,PIPE=-1)
        g.c=types.SimpleNamespace(ROOT=SOURCE,SAFE_ERROR_CODES=frozenset(),load=lambda _:types.SimpleNamespace(runtime=lambda _:'/run/private/test'),source_verified=lambda _:None,
            guarded_own_namespace=lambda *_:None,resources=read_resources,proc_identity=lambda _:{'pid':321},same_process=lambda *_:True,hot=self.hot_ns['hot'])
        def capture(*values,**kwargs):
            text=' '.join(str(v)for v in values);printed.append(text)
            if text=='NATIVE_LINUX_READY_FOR_CUSTODY_HANDOFF':handlers[10](None,None)
        from unittest.mock import patch
        with patch('builtins.print',side_effect=capture):code=g.main()
        result=json.loads(next(row.split(' ',1)[1]for row in printed if row.startswith('NATIVE_LINUX_GUARD_RESULT ')))
        self.assertEqual(popen.call_count,1);self.assertFalse(result['automatic_retry']);self.assertEqual(result['models_executed'],0)
        return code,result,child,state
    def test_three_hot_samples_stop_and_retain_actual_trigger_snapshot(self):
        code,result,child,state=self.simulate(['busy']*3)
        self.assertEqual(code,1);self.assertEqual(result['safe_reason'],'SUSTAINED_HOST_PRESSURE');self.assertTrue(child.terminated)
        self.assertEqual(len(result['pressure_samples']),3);self.assertEqual(result['pressure_samples'][-1]['consecutive_hot_samples'],3)
        self.assertEqual(result['pressure_samples'][-1]['busy_percent'],80);self.assertEqual(result['final_resources']['cpu'],state['cpu'])
    def test_quiet_interval_resets_hot_streak(self):
        code,result,_,_=self.simulate(['busy','busy','quiet','steal','steal','steal'])
        self.assertEqual(code,1);self.assertEqual([v['consecutive_hot_samples']for v in result['pressure_samples']],[1,2,0,1,2,3])
        self.assertEqual(result['pressure_samples'][-1]['steal_percent'],10)
    def test_io_wait_and_steal_each_keep_original_stop_threshold(self):
        for kind,key in [('wait','iowait_percent'),('steal','steal_percent')]:
            self.setUp();code,result,_,_=self.simulate([kind]*3)
            self.assertEqual(code,1);self.assertEqual(result['safe_reason'],'SUSTAINED_HOST_PRESSURE');self.assertEqual(result['pressure_samples'][-1][key],10)
    def test_normal_completion_does_not_invent_pressure_or_restart(self):
        code,result,child,_=self.simulate(['quiet','quiet'],success=True)
        self.assertEqual(code,0);self.assertEqual(result['status'],'PASS');self.assertIsNone(result['safe_reason']);self.assertFalse(child.terminated)
        self.assertTrue(all(not row['hot']for row in result['pressure_samples']))

if __name__=='__main__':unittest.main(verbosity=2)






