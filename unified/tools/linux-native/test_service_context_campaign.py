"""Offline R9 review: actual service fixture, safe diagnostics, preserved guards."""
from pathlib import Path
import ast,hashlib,importlib.util,json,subprocess,sys,tarfile,unittest
ROOT=Path(__file__).resolve().parents[2]
BASE=ROOT/'docs/verification/linux-native-constraint-assertions-20261208-r8'
OUT=ROOT/'docs/verification/linux-native-service-context-20261208-r9'
class ServiceContextTests(unittest.TestCase):
    def test_sealed_source_and_exact_scope(self):
        manifest=BASE/'APPROVAL-SHA256SUMS.txt'
        self.assertEqual(hashlib.sha256(manifest.read_bytes()).hexdigest(),'0e8d47961b63a7ed285432675dc605cdfdfd734beb240b391535e880c60fe013')
        for pin,name in (r.split('  ',1)for r in manifest.read_text().splitlines()):self.assertEqual(hashlib.sha256((BASE/name).read_bytes()).hexdigest(),pin)
        changed=[]
        for pin,name in (r.split('  ',1)for r in (OUT/'LINUX-SHA256SUMS.txt').read_text().splitlines()):
            body=(OUT/'source'/name).read_bytes();self.assertEqual(hashlib.sha256(body).hexdigest(),pin)
            if body!=(BASE/'source'/name).read_bytes():changed.append(name)
        self.assertEqual(changed,json.loads((OUT/'INVENTORY.json').read_text())['changed_files']);self.assertEqual(len(changed),7)
        self.assertEqual([n for n in changed if n.startswith('backend/')],['backend/services/DocumentFinanceService.php'])
    def test_application_diff_is_complete_request_read_only(self):
        name='backend/services/DocumentFinanceService.php';a=(BASE/'source'/name).read_text();b=(OUT/'source'/name).read_text()
        old="        $r=$this->q('SELECT id,user_id,resident_id,document_type,status FROM document_requests WHERE id=?'.$this->lock(),[$id])->fetch(PDO::FETCH_ASSOC);"
        new="        // Compliance hashes the authoritative request context, including purpose.\n        // Receipt/summary responses below still use their explicit field lists.\n        $r=$this->q('SELECT * FROM document_requests WHERE id=?'.$this->lock(),[$id])->fetch(PDO::FETCH_ASSOC);"
        self.assertEqual(a.count(old),1);self.assertEqual(a.replace(old,new),b)
        self.assertEqual((ROOT/name).read_bytes(),(OUT/'source'/name).read_bytes())
    def test_resources_guard_custody_and_scenario_preserved(self):
        for name in ('tools/linux-native/common.py','tools/linux-native/owner.py','tools/native_linux_plan.py'):
            a=(OUT/'source'/name).read_text().replace('oroconnect-unified-native-r9','oroconnect-unified-native-r8').replace('oroconnect-unified-acceptance-r9-','oroconnect-unified-acceptance-r8-').replace('oroconnect-unified-acceptance-20261208-r9','oroconnect-unified-acceptance-20261208-r8')
            self.assertEqual(a,(BASE/'source'/name).read_text())
        for name in ('tools/linux-native/guard.py','tools/linux-native/campaign.py','tools/registration_http_scenario.py'):
            self.assertEqual((BASE/'source'/name).read_bytes(),(OUT/'source'/name).read_bytes())
    def test_driver_changes_only_bounded_diagnostics(self):
        a=(BASE/'source/tools/linux-native/driver.py').read_text();b=(OUT/'source/tools/linux-native/driver.py').read_text()
        start='"""Bounded safe CLI failure fields only; never copies native log content."""';end='class Cancelled(BaseException):pass'
        self.assertEqual(a[:a.index(start)],b[:b.index(start)]);self.assertEqual(a[a.index(end):],b[b.index(end):])
    def test_safe_domain_diagnostics_never_copy_sensitive_contents(self):
        path=ROOT/'tools/linux-native/cli_diagnostic.py';spec=importlib.util.spec_from_file_location('safe_r9',path);m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
        body={'status':'STOP_PRESERVE_STATE','safe_error':'NATIVE_OPERATION_UNCONFIRMED','safe_phase':'SERVICES_DOCUMENTS','error_class':'DocumentWorkflowException','http_status':409,'password':'PRIVATE','message':'PRIVATE','sql':'PRIVATE','otp':'PRIVATE'}
        out=m.safe_cli_failure(json.dumps(body).encode(),'php-'+'a'*12,1)
        self.assertEqual(out['safe_phase'],'SERVICES_DOCUMENTS');self.assertEqual(out['error_class'],'DocumentWorkflowException');self.assertEqual(out['http_status'],409);self.assertNotIn('PRIVATE',json.dumps(out))
        for field,bad in [('safe_phase','PRIVATE'),('error_class','PRIVATE'),('http_status',True),('http_status',200),('http_status','409')]:
            result=m.safe_cli_failure(json.dumps(body|{field:bad}).encode(),'php-'+'a'*12,1);self.assertNotIn(field,result)
        self.assertEqual(m.safe_cli_failure(b'PRIVATE','php-'+'a'*12,1)['response_kind'],'unrecognized')
        self.assertEqual(m.safe_cli_failure(b'x'*8193,'php-'+'a'*12,1)['response_kind'],'unrecognized')
    def test_all_commands_and_exact_isolated_negative_admission(self):
        for p in OUT.glob('*.COMMAND.txt'):
            r=subprocess.run(['C:/Program Files/Git/bin/bash.exe','-n',str(p)],capture_output=True,text=True,timeout=15);self.assertEqual(r.returncode,0,r.stderr)
        body=(OUT/'00-STAGE.READABLE.COMMAND.txt').read_text().split("<<'ORO_NATIVE_R9_STAGE'\n",1)[1].split('\nORO_NATIVE_R9_STAGE',1)[0];ast.parse(body)
        code='import os;os.getuid=lambda:1000;exec(compile('+repr(body)+',"stage","exec"))'
        r=subprocess.run([sys.executable,'-I','-S','-B','-c',code],capture_output=True,text=True,timeout=15)
        self.assertEqual(r.returncode,1);self.assertIn('AUTHORIZED_ROOT_HOST_REQUIRED',r.stderr)
    def test_archive_contains_only_reviewed_correction(self):
        inventory=json.loads((OUT/'INVENTORY.json').read_text());p=OUT/'SERVICE-CONTEXT.tar';self.assertEqual(p.stat().st_size,266240)
        self.assertEqual(hashlib.sha256(p.read_bytes()).hexdigest(),inventory['archive_sha256'])
        with tarfile.open(p)as tar:
            self.assertEqual(set(tar.getnames()),set(inventory['changed_files'])|{'LINUX-SHA256SUMS.txt'})
            for m in tar:
                self.assertTrue(m.isfile());self.assertEqual((m.uid,m.gid,m.mode),(0,0,0o444))
                path=OUT/'LINUX-SHA256SUMS.txt'if m.name=='LINUX-SHA256SUMS.txt'else OUT/'source'/m.name
                self.assertEqual(tar.extractfile(m).read(),path.read_bytes())
    def test_actual_memory_service_fixture_and_legacy_projection(self):
        args=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=php_pdo_sqlite.dll','-d','extension=php_mbstring.dll','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client',str(ROOT/'backend/tests/NativeServicesFixtureTest.php')]
        for extra,status in [([], 'PASS'),(['--baseline-projection'],'EXPECTED_BASELINE_PROJECTION_DEFECT_REPRODUCED')]:
            r=subprocess.run(args+extra,capture_output=True,text=True,timeout=30);self.assertEqual(r.returncode,0,r.stdout+r.stderr);value=json.loads(r.stdout);self.assertEqual(value['status'],status);self.assertTrue(value['fixture_removed']);self.assertEqual(value['production_connections'],0)
            if not extra:self.assertEqual(len(value['services']['checks']),32);self.assertEqual(value['focused_context_checks'],14)
if __name__=='__main__':unittest.main(verbosity=2)
