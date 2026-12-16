"""R4 derived-source and safe HTTP failure regressions. No services or SQL."""
from pathlib import Path
import ast,hashlib,importlib.util,json,subprocess,sys,tarfile,unittest

ROOT=Path(__file__).resolve().parents[2]
REVIEW=ROOT/'docs/verification/linux-native-php-runtime-fix-20261207-r4'
SOURCE=REVIEW/'source'
def module(name,path):
    spec=importlib.util.spec_from_file_location(name,path);value=importlib.util.module_from_spec(spec);spec.loader.exec_module(value);return value
plan=module('r4_plan',SOURCE/'tools/native_linux_plan.py')
old=module('r3_plan',ROOT/'docs/verification/linux-native-runtime-custody-fix-20261207-r3/source/tools/native_linux_plan.py')
scenario=module('r4_scenario',SOURCE/'tools/registration_http_scenario.py')

class CampaignTests(unittest.TestCase):
    def test_all_source_bytes_and_backend_preservation(self):
        before={name:pin for pin,name in(row.split('  ',1)for row in(REVIEW/'BASE-LINUX-SHA256SUMS.txt').read_text().splitlines())}
        rows=[row.split('  ',1)for row in(REVIEW/'LINUX-SHA256SUMS.txt').read_text().splitlines()]
        changes=[]
        for pin,name in rows:
            self.assertEqual(hashlib.sha256((SOURCE/name).read_bytes()).hexdigest(),pin)
            if before.get(name)!=pin:changes.append(name)
        self.assertEqual(len(rows),1181);self.assertEqual(len(changes),7)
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
        with tarfile.open(REVIEW/'PHP-RUNTIME-CORRECTION.tar')as tar:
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
        for name in inventory['changed_files']:ast.parse((SOURCE/name).read_text(),filename=name)

    def test_exact_isolated_entrypoints_deny_windows_before_any_service(self):
        if sys.platform=='linux':self.skipTest('Windows negative admission only')
        for name in ('owner','guard','driver'):
            run=subprocess.run([sys.executable,'-I','-S','-B',str(SOURCE/('tools/linux-native/'+name+'.py'))],capture_output=True,text=True,timeout=15)
            self.assertEqual(run.returncode,1,run.stdout+run.stderr)
            self.assertNotIn('PASS',run.stdout)

if __name__=='__main__':unittest.main(verbosity=2)
